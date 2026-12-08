<?php

namespace App\Modules\Yunlaba\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Campus\Models\Campus;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreMember;
use App\Modules\Yunlaba\DTO\StoreMappingData;
use App\Modules\Yunlaba\Models\YunlabaStoreMapping;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class YunlabaAuthorizationService
{
    public function __construct(
        private readonly YunlabaSettingsService $settings,
        private readonly YunlabaPayloadFactory $payloads,
        private readonly YunlabaClient $client,
        private readonly YunlabaPushService $pushes,
    ) {}

    /** @return array<string, mixed> */
    public function context(User $user, string $source, string $uuid): array
    {
        $this->assertSource($source);
        $this->assertUuid($uuid);
        $stores = $this->manageableStores($user);
        $mappings = YunlabaStoreMapping::query()
            ->where('kind', YunlabaStoreMapping::KIND_STORE)
            ->whereIn('store_id', $stores->pluck('id'))
            ->get()
            ->keyBy('store_id');

        return [
            'source_valid' => true,
            'uuid' => $uuid,
            'stores' => $stores->map(function (Store $store) use ($mappings): array {
                $mapping = $mappings->get($store->id);

                return [
                    'id' => $store->public_id,
                    'name' => $store->name,
                    'campus_name' => $store->campus?->name,
                    'address' => $store->address,
                    'mapping' => $mapping === null ? null : $this->presentMapping($mapping),
                ];
            })->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function authorize(User $user, string $source, string $uuid, string $storePublicId, string $authState = ''): array
    {
        $this->assertSource($source);
        $this->assertUuid($uuid);
        if (! $this->settings->ready()) {
            throw ValidationException::withMessages(['yunlaba' => ['云喇叭尚未启用或凭据不完整，请联系平台管理员。']]);
        }
        $store = $this->manageableStores($user)->firstWhere('public_id', $storePublicId);
        if ($store === null) {
            throw ValidationException::withMessages(['store_id' => ['门店不存在、未启用或当前账号无权授权。']]);
        }

        $attempt = (string) Str::ulid();
        $state = DB::transaction(function () use ($store, $source, $uuid, $user, $attempt): array {
            $mapping = YunlabaStoreMapping::query()
                ->where('kind', YunlabaStoreMapping::KIND_STORE)
                ->where('store_id', $store->id)
                ->where('campus_id', $store->campus_id)
                ->lockForUpdate()
                ->first();
            if ($mapping?->status === YunlabaStoreMapping::STATUS_ACTIVE) {
                if (! hash_equals((string) $mapping->source, $source) || ! hash_equals((string) $mapping->uuid, $uuid)) {
                    throw ValidationException::withMessages(['mapping' => ['该门店已绑定其他云喇叭账号，请联系平台管理员核查后再换绑。']]);
                }

                return ['mapping' => $mapping, 'repeat' => true, 'pending' => false];
            }

            $authorization = $mapping?->payload['authorization'] ?? [];
            $startedAt = isset($authorization['started_at']) ? Carbon::parse($authorization['started_at']) : null;
            if (($authorization['status'] ?? null) === 'processing' && $startedAt?->greaterThan(now()->subMinutes(10))) {
                return ['mapping' => $mapping, 'repeat' => false, 'pending' => true];
            }

            $payload = $mapping?->payload ?? [];
            $payload['authorization'] = [
                'status' => 'processing',
                'attempt' => $attempt,
                'started_at' => now()->toIso8601String(),
                'requested_by_user_id' => $user->id,
            ];
            if ($mapping === null) {
                $mapping = new YunlabaStoreMapping([
                    'kind' => YunlabaStoreMapping::KIND_STORE,
                    'store_id' => $store->id,
                    'campus_id' => $store->campus_id,
                ]);
            }
            $mapping->fill([
                'source' => $source,
                'uuid' => $uuid,
                'status' => YunlabaStoreMapping::STATUS_PENDING,
                'authorized_by_user_id' => null,
                'authorized_at' => null,
                'payload' => $payload,
            ])->save();

            return ['mapping' => $mapping, 'repeat' => false, 'pending' => false, 'attempt' => $attempt];
        });

        /** @var YunlabaStoreMapping $mapping */
        $mapping = $state['mapping'];
        if ($state['repeat'] || $state['pending']) {
            if ($state['repeat']) {
                $this->resumePendingDeliveries($mapping);
            }

            return [
                ...$this->presentMapping($mapping),
                'store_id' => $store->public_id,
                'already_authorized' => $state['repeat'],
            ];
        }

        try {
            $response = $this->client->bindStore($this->payloads->storeMapping(new StoreMappingData(
                $source,
                $uuid,
                $authState !== '' ? $authState : $uuid,
                YunlabaStoreMapping::KIND_STORE,
                $store->public_id,
                $store->name,
                (string) $store->address,
                (string) $store->contact_phone,
            )));
            $externalShopId = $this->client->externalShopId($response, $uuid);
            $mapping = DB::transaction(function () use ($mapping, $attempt, $externalShopId, $user, $response): YunlabaStoreMapping {
                $locked = YunlabaStoreMapping::query()->lockForUpdate()->findOrFail($mapping->id);
                if (($locked->payload['authorization']['attempt'] ?? null) !== $attempt) {
                    return $locked;
                }
                $payload = $locked->payload ?? [];
                $payload['authorization'] = [
                    ...$payload['authorization'],
                    'status' => 'succeeded',
                    'finished_at' => now()->toIso8601String(),
                    'response' => $this->sanitize($response),
                ];
                $locked->update([
                    'external_shop_id' => $externalShopId,
                    'status' => YunlabaStoreMapping::STATUS_ACTIVE,
                    'authorized_by_user_id' => $user->id,
                    'authorized_at' => now(),
                    'payload' => $payload,
                ]);

                return $locked->fresh();
            });
        } catch (Throwable $exception) {
            $this->markFailed($mapping, $attempt, $exception->getMessage());
            throw ValidationException::withMessages(['yunlaba' => ['店铺授权未完成：'.$exception->getMessage()]]);
        }

        $this->resumePendingDeliveries($mapping);

        return [
            ...$this->presentMapping($mapping),
            'store_id' => $store->public_id,
            'already_authorized' => false,
        ];
    }

    /**
     * 校区虚拟店授权（PC 后台，校区管理员/运营管理员操作）。
     *
     * @return array<string, mixed>
     */
    public function authorizeCampus(AdminUser $admin, string $source, string $uuid, string $campusPublicId): array
    {
        $this->assertSource($source);
        $this->assertUuid($uuid);
        if (! $this->settings->ready()) {
            throw ValidationException::withMessages(['yunlaba' => ['云喇叭尚未启用或凭据不完整，请联系平台管理员。']]);
        }
        $campus = Campus::query()->where('public_id', $campusPublicId)->first();
        if ($campus === null) {
            throw ValidationException::withMessages(['campus_id' => ['校区不存在。']]);
        }
        if (! $this->adminCanManageCampus($admin, $campus)) {
            throw ValidationException::withMessages(['campus_id' => ['当前账号无权授权该校区。']]);
        }

        $attempt = (string) Str::ulid();
        $state = DB::transaction(function () use ($campus, $source, $uuid, $attempt, $admin): array {
            $mapping = YunlabaStoreMapping::query()
                ->where('kind', YunlabaStoreMapping::KIND_CAMPUS)
                ->where('campus_id', $campus->id)
                ->lockForUpdate()
                ->first();
            if ($mapping?->status === YunlabaStoreMapping::STATUS_ACTIVE) {
                if (! hash_equals((string) $mapping->source, $source) || ! hash_equals((string) $mapping->uuid, $uuid)) {
                    throw ValidationException::withMessages(['mapping' => ['该校区已绑定其他云喇叭店铺，请联系平台管理员核查后再换绑。']]);
                }

                return ['mapping' => $mapping, 'repeat' => true, 'pending' => false];
            }

            $authorization = $mapping?->payload['authorization'] ?? [];
            $startedAt = isset($authorization['started_at']) ? Carbon::parse($authorization['started_at']) : null;
            if (($authorization['status'] ?? null) === 'processing' && $startedAt?->greaterThan(now()->subMinutes(10))) {
                return ['mapping' => $mapping, 'repeat' => false, 'pending' => true];
            }

            $payload = $mapping?->payload ?? [];
            $payload['authorization'] = [
                'status' => 'processing',
                'attempt' => $attempt,
                'started_at' => now()->toIso8601String(),
                'requested_by_admin_id' => $admin->id,
                'requested_by_admin_account' => $admin->account,
            ];
            if ($mapping === null) {
                $mapping = new YunlabaStoreMapping([
                    'kind' => YunlabaStoreMapping::KIND_CAMPUS,
                    'campus_id' => $campus->id,
                ]);
            }
            $mapping->fill([
                'source' => $source,
                'uuid' => $uuid,
                'status' => YunlabaStoreMapping::STATUS_PENDING,
                'authorized_by_user_id' => null,
                'authorized_at' => null,
                'payload' => $payload,
            ])->save();

            return ['mapping' => $mapping, 'repeat' => false, 'pending' => false, 'attempt' => $attempt];
        });

        /** @var YunlabaStoreMapping $mapping */
        $mapping = $state['mapping'];
        if ($state['repeat'] || $state['pending']) {
            if ($state['repeat']) {
                $this->resumePendingDeliveries($mapping);
            }

            return [
                ...$this->presentMapping($mapping),
                'campus_id' => $campus->public_id,
                'already_authorized' => $state['repeat'],
            ];
        }

        try {
            $response = $this->client->bindStore($this->payloads->storeMapping(new StoreMappingData(
                $source,
                $uuid,
                $uuid,
                YunlabaStoreMapping::KIND_CAMPUS,
                $campus->public_id,
                $campus->name,
                (string) $campus->address,
                '',
            )));
            $externalShopId = $this->client->externalShopId($response, $uuid);
            $mapping = DB::transaction(function () use ($mapping, $attempt, $externalShopId, $response): YunlabaStoreMapping {
                $locked = YunlabaStoreMapping::query()->lockForUpdate()->findOrFail($mapping->id);
                if (($locked->payload['authorization']['attempt'] ?? null) !== $attempt) {
                    return $locked;
                }
                $payload = $locked->payload ?? [];
                $payload['authorization'] = [
                    ...$payload['authorization'],
                    'status' => 'succeeded',
                    'finished_at' => now()->toIso8601String(),
                    'response' => $this->sanitize($response),
                ];
                $locked->update([
                    'external_shop_id' => $externalShopId,
                    'status' => YunlabaStoreMapping::STATUS_ACTIVE,
                    'authorized_by_user_id' => null,
                    'authorized_at' => now(),
                    'payload' => $payload,
                ]);

                return $locked->fresh();
            });
        } catch (Throwable $exception) {
            $this->markFailed($mapping, $attempt, $exception->getMessage());
            throw ValidationException::withMessages(['yunlaba' => ['校区授权未完成：'.$exception->getMessage()]]);
        }

        $this->resumePendingDeliveries($mapping);

        return [
            ...$this->presentMapping($mapping),
            'campus_id' => $campus->public_id,
            'already_authorized' => false,
        ];
    }

    /** @return array<string, mixed> */
    public function presentMapping(YunlabaStoreMapping $mapping): array
    {
        return [
            'id' => $mapping->public_id,
            'kind' => $mapping->kind,
            'store_id' => $mapping->store?->public_id,
            'campus_id' => $mapping->campus?->public_id,
            'store_name' => $mapping->store?->name,
            'campus_name' => $mapping->campus?->name,
            'source' => $mapping->source,
            'uuid' => $mapping->uuid,
            'external_shop_id' => $mapping->external_shop_id,
            'status' => $mapping->status,
            'authorized_by' => $mapping->authorizedBy?->nickname,
            'authorized_at' => $mapping->authorized_at?->toIso8601String(),
            'last_sync' => $mapping->payload['last_sync'] ?? null,
            'authorization' => $mapping->payload['authorization'] ?? null,
            'created_at' => $mapping->created_at?->toIso8601String(),
            'updated_at' => $mapping->updated_at?->toIso8601String(),
        ];
    }

    /** @return Collection<int, Store> */
    private function manageableStores(User $user): Collection
    {
        return Store::query()
            ->withoutGlobalScope('campus_context')
            ->with(['campus', 'campuses.campus'])
            ->where('status', Store::STATUS_ACTIVE)
            ->where(function ($query) use ($user): void {
                $query->where('owner_user_id', $user->id)
                    ->orWhereHas('members', fn ($members) => $members
                        ->where('user_id', $user->id)
                        ->where('status', 'active')
                        ->whereIn('role', [StoreMember::ROLE_OWNER, StoreMember::ROLE_MANAGER]));
            })
            ->orderBy('name')
            ->get();
    }

    private function assertSource(string $source): void
    {
        $expected = (string) $this->settings->effective()['source'];
        if ($expected === '' || ! hash_equals($expected, $source)) {
            throw ValidationException::withMessages(['source' => ['授权链接来源无效，请从云喇叭商家小程序重新进入。']]);
        }
    }

    private function adminCanManageCampus(AdminUser $admin, Campus $campus): bool
    {
        $roles = $admin->roles()->pluck('code');
        if ($roles->contains('super_admin') || $roles->contains('operations_admin')) {
            return true;
        }
        if (! $roles->intersect(['campus_agent', 'region_agent'])->isNotEmpty()) {
            return false;
        }

        return $admin->campuses()->where('campuses.id', $campus->id)->exists();
    }

    private function assertUuid(string $uuid): void
    {
        if ($uuid === '' || mb_strlen($uuid) > 128) {
            throw ValidationException::withMessages(['uuid' => ['授权链接缺少有效的店铺标识。']]);
        }
    }

    private function markFailed(YunlabaStoreMapping $mapping, string $attempt, string $message): void
    {
        DB::transaction(function () use ($mapping, $attempt, $message): void {
            $locked = YunlabaStoreMapping::query()->lockForUpdate()->find($mapping->id);
            if ($locked === null || ($locked->payload['authorization']['attempt'] ?? null) !== $attempt) {
                return;
            }
            $payload = $locked->payload ?? [];
            $payload['authorization'] = [
                ...$payload['authorization'],
                'status' => 'failed',
                'finished_at' => now()->toIso8601String(),
                'error' => mb_substr($message, 0, 500),
            ];
            $locked->update(['status' => YunlabaStoreMapping::STATUS_PENDING, 'payload' => $payload]);
        });
    }

    /**
     * 授权完成后恢复该门店/校区此前暂缓的创建推送，失败不影响授权结果。
     */
    private function resumePendingDeliveries(YunlabaStoreMapping $mapping): void
    {
        try {
            $this->pushes->pushPendingDeliveriesForMapping($mapping);
        } catch (Throwable $exception) {
            Log::warning('yunlaba pending delivery resume failed after authorization', [
                'mapping' => $mapping->public_id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function sanitize(array $value): array
    {
        foreach ($value as $key => $item) {
            if (in_array(strtolower((string) $key), ['sign', 'signature', 'app_secret', 'authorization'], true)) {
                $value[$key] = '[filtered]';
            } elseif (is_array($item)) {
                $value[$key] = $this->sanitize($item);
            }
        }

        return $value;
    }
}
