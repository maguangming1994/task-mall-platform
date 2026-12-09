<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreCampus;
use App\Modules\Store\Models\StoreManagerSession;
use App\Modules\Store\Models\StoreMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminStoreMemberController extends Controller
{
    private const ROLES = 'manager,staff,cashier,finance';

    public function index(Request $request, PhoneVerificationService $phones): JsonResponse
    {
        $filters = $request->validate([
            'keyword' => ['sometimes', 'string', 'max:100'],
            'store_id' => ['sometimes', 'string', 'max:26'],
            'campus_id' => ['sometimes', 'string', 'max:26'],
            'role' => ['sometimes', 'in:'.self::ROLES],
            'page' => ['sometimes', 'integer', 'min:1'],
            'page_size' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        $matchingMembers = $this->visibleMembers()->select('user_id');
        if (! empty($filters['store_id'])) {
            $store = Store::query()->where('public_id', $filters['store_id'])->firstOrFail();
            $matchingMembers->where('store_id', $store->id);
        }
        if (! empty($filters['role'])) {
            $matchingMembers->where('role', $filters['role']);
        }
        if (! empty($filters['campus_id'])) {
            $campusId = Campus::query()->where('public_id', $filters['campus_id'])->value('id');
            if (! $campusId) {
                $matchingMembers->whereRaw('1 = 0');
            } else {
                $matchingMembers->whereHas('store', fn (Builder $inner) => $inner->whereHas('campuses', fn (Builder $campuses) => $campuses
                    ->where('campus_id', (int) $campusId)
                    ->where('status', StoreCampus::STATUS_ACTIVE)));
            }
        }

        $users = User::query()
            ->withoutGlobalScope('admin_campus')
            ->whereIn('id', $matchingMembers)
            ->when($keyword !== '', function (Builder $query) use ($keyword, $phones): void {
                $query->where(function (Builder $nested) use ($keyword, $phones): void {
                    $nested->where('nickname', 'like', "%{$keyword}%")
                        ->orWhere('public_id', 'like', "%{$keyword}%");
                    if (preg_match('/^1[3-9]\d{9}$/', $keyword)) {
                        $nested->orWhere('phone_hash', $phones->phoneHash($keyword));
                    }
                });
            });
        $pageSize = (int) ($filters['page_size'] ?? 20);
        $paginator = $users->orderByDesc('id')->paginate($pageSize, ['*'], 'page', (int) ($filters['page'] ?? 1));
        $userIds = $paginator->getCollection()->pluck('id');
        $memberships = $this->visibleMembers()
            ->whereIn('user_id', $userIds)
            ->with('store')
            ->orderBy('store_id')
            ->get()
            ->groupBy('user_id');

        $items = $paginator->getCollection()->map(function (User $user) use ($memberships): array {
            $bindings = collect($memberships->get($user->id, collect()))->map(fn (StoreMember $member): array => [
                'member_id' => $member->public_id,
                'store_id' => $member->store?->public_id,
                'store_name' => $member->store?->name,
                'role' => $member->role,
                'status' => $member->status,
                'joined_at' => $member->joined_at?->toIso8601String(),
            ])->values();

            return [
                'user_id' => $user->public_id,
                'nickname' => $user->nickname,
                'phone_masked' => $this->maskPhone((string) $user->phone),
                'store_count' => $bindings->count(),
                'roles' => $bindings->pluck('role')->unique()->values(),
                'stores' => $bindings,
            ];
        })->values();

        return ApiResponse::success([
            'items' => $items,
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
            'store_options' => Store::query()->with(['campus', 'activeCampuses.campus'])->orderBy('name')->get()->map(fn (Store $store): array => [
                'id' => $store->public_id,
                'name' => $store->name,
                'status' => $store->status,
                'campus_id' => $store->campus?->public_id,
                'campus_name' => $store->campus?->name,
                'campus_ids' => $store->activeCampuses->map(fn (StoreCampus $link) => $link->campus?->public_id)->filter()->values(),
            ])->values(),
        ]);
    }

    public function store(Request $request, PhoneVerificationService $phones, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'regex:/^1[3-9]\d{9}$/'],
            'store_id' => ['required', 'string', 'max:26'],
            'role' => ['required', 'in:'.self::ROLES],
        ]);
        $user = User::query()
            ->withoutGlobalScope('admin_campus')
            ->where('phone_hash', $phones->phoneHash($data['phone']))
            ->first();
        if ($user === null || $user->status !== 'active') {
            throw ValidationException::withMessages(['phone' => ['未找到可用账号，请先让对方注册并确认账号状态正常。']]);
        }

        return $this->bindUser($request, $user, $data, $audit, 'store.member.create', '店员已新增并绑定门店。', 201);
    }

    public function bind(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'string', 'max:26'],
            'store_id' => ['required', 'string', 'max:26'],
            'role' => ['required', 'in:'.self::ROLES],
        ]);
        $user = User::query()->withoutGlobalScope('admin_campus')->where('public_id', $data['user_id'])->firstOrFail();
        if ($user->status !== 'active') {
            throw ValidationException::withMessages(['user_id' => ['该用户账号状态异常，不能绑定门店。']]);
        }

        return $this->bindUser($request, $user, $data, $audit, 'store.member.bind', '店铺绑定成功。');
    }

    public function unbind(Request $request, string $memberId, AuditLogger $audit): JsonResponse
    {
        $member = StoreMember::query()
            ->with(['store', 'user' => fn ($query) => $query->withoutGlobalScope('admin_campus')])
            ->where('public_id', $memberId)
            ->firstOrFail();
        $this->assertStoreVisible($member);
        if ($member->role === StoreMember::ROLE_OWNER) {
            throw ValidationException::withMessages(['member' => ['不能解绑店主。']]);
        }
        $before = $this->presentBinding($member);
        DB::transaction(function () use ($member): void {
            $member->update(['status' => 'disabled']);
            $this->revokeSessions((int) $member->user_id, [(int) $member->store_id]);
        });
        /** @var AdminUser $admin */
        $admin = $request->user();
        $after = [...$before, 'status' => 'disabled'];
        $audit->record($admin, 'store.member.unbind', 'store_member', $member->public_id, $before, $after, '解除店员与店铺的绑定。');

        return ApiResponse::success($after, 200, '已解绑店铺，该店的工作台会话已失效。');
    }

    public function destroy(Request $request, string $userId, AuditLogger $audit): JsonResponse
    {
        $user = User::query()->withoutGlobalScope('admin_campus')->where('public_id', $userId)->firstOrFail();
        $members = $this->visibleMembers()->where('user_id', $user->id)->with('store')->get();
        if ($members->isEmpty()) {
            return ApiResponse::success(['user_id' => $user->public_id, 'unbound_count' => 0], 200, '该店员没有需要删除的店铺绑定。');
        }
        $before = ['bindings' => $members->map(fn (StoreMember $member): array => $this->presentBinding($member))->values()];
        DB::transaction(function () use ($members, $user): void {
            StoreMember::query()->whereIn('id', $members->pluck('id'))->update(['status' => 'disabled', 'updated_at' => now()]);
            $this->revokeSessions((int) $user->id, $members->pluck('store_id')->map(fn ($id): int => (int) $id)->all());
        });
        /** @var AdminUser $admin */
        $admin = $request->user();
        $after = ['status' => 'disabled', 'unbound_count' => $members->count()];
        $audit->record($admin, 'store.member.delete', 'user', $user->public_id, $before, $after, '删除店员身份并解除全部门店绑定，不删除平台用户。');

        return ApiResponse::success(['user_id' => $user->public_id, 'unbound_count' => $members->count()], 200, '店员已删除，其全部门店绑定已解除。');
    }

    /** @param array{store_id:string,role:string} $data */
    private function bindUser(Request $request, User $user, array $data, AuditLogger $audit, string $action, string $message, int $status = 200): JsonResponse
    {
        $store = Store::query()->where('public_id', $data['store_id'])->firstOrFail();
        if ((int) $store->owner_user_id === (int) $user->id) {
            throw ValidationException::withMessages(['store_id' => ['该用户已经是此门店店主，无需重复绑定为店员。']]);
        }
        $member = DB::transaction(function () use ($user, $store, $data): StoreMember {
            $member = StoreMember::query()
                ->where('store_id', $store->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();
            if ($member?->status === 'active') {
                throw ValidationException::withMessages(['store_id' => ['该用户已绑定此门店，请勿重复操作。']]);
            }
            if ($member !== null) {
                $member->update(['role' => $data['role'], 'status' => 'active', 'joined_at' => now()]);

                return $member;
            }

            return StoreMember::query()->create([
                'store_id' => $store->id,
                'user_id' => $user->id,
                'role' => $data['role'],
                'status' => 'active',
                'joined_at' => now(),
            ]);
        });
        $member->setRelation('store', $store);
        $member->setRelation('user', $user);
        $after = $this->presentBinding($member);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $audit->record($admin, $action, 'store_member', $member->public_id, null, $after, $message);

        return ApiResponse::success($after, $status, $message);
    }

    private function visibleMembers(): Builder
    {
        return StoreMember::query()
            ->where('status', 'active')
            ->where('role', '!=', StoreMember::ROLE_OWNER)
            ->whereHas('store');
    }

    private function assertStoreVisible(StoreMember $member): void
    {
        abort_unless(Store::query()->whereKey($member->store_id)->exists(), 404);
    }

    /** @param array<int,int> $storeIds */
    private function revokeSessions(int $userId, array $storeIds): void
    {
        StoreManagerSession::query()
            ->where('user_id', $userId)
            ->whereIn('store_id', $storeIds)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<string,mixed> */
    private function presentBinding(StoreMember $member): array
    {
        return [
            'member_id' => $member->public_id,
            'user_id' => $member->user?->public_id,
            'nickname' => $member->user?->nickname,
            'store_id' => $member->store?->public_id,
            'store_name' => $member->store?->name,
            'role' => $member->role,
            'status' => $member->status,
            'joined_at' => $member->joined_at?->toIso8601String(),
        ];
    }

    private function maskPhone(string $phone): ?string
    {
        if ($phone === '') {
            return null;
        }

        return strlen($phone) >= 11 ? substr($phone, 0, 3).'****'.substr($phone, -4) : $phone;
    }
}
