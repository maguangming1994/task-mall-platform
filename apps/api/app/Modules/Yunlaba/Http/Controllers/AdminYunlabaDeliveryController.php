<?php

namespace App\Modules\Yunlaba\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Yunlaba\Models\YunlabaCallbackLog;
use App\Modules\Yunlaba\Models\YunlabaDelivery;
use App\Modules\Yunlaba\Models\YunlabaPushRecord;
use App\Modules\Yunlaba\Models\YunlabaStoreMapping;
use App\Modules\Yunlaba\Services\YunlabaAuthorizationService;
use App\Modules\Yunlaba\Services\YunlabaCallbackService;
use App\Modules\Yunlaba\Services\YunlabaDeliveryService;
use App\Modules\Yunlaba\Services\YunlabaPushService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AdminYunlabaDeliveryController extends Controller
{
    public function mappings(Request $request, YunlabaAuthorizationService $service): JsonResponse
    {
        $status = trim((string) $request->query('status', ''));
        $kind = trim((string) $request->query('kind', ''));
        $keyword = trim((string) $request->query('keyword', ''));
        $paginator = YunlabaStoreMapping::query()
            ->with(['store' => fn ($query) => $query->withoutGlobalScope('campus_context'), 'campus', 'authorizedBy'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($kind !== '', fn ($query) => $query->where('kind', $kind))
            ->when($keyword !== '', fn ($query) => $query->where(function ($inner) use ($keyword): void {
                $inner->where('public_id', $keyword)
                    ->orWhere('uuid', 'like', '%'.$keyword.'%')
                    ->orWhere('external_shop_id', 'like', '%'.$keyword.'%')
                    ->orWhereHas('store', fn ($stores) => $stores->withoutGlobalScope('campus_context')->where('name', 'like', '%'.$keyword.'%'));
            }))
            ->when($this->restrictedCampusIds($request) !== null, fn ($query) => $query->whereIn('campus_id', $this->restrictedCampusIds($request)))
            ->latest('id')
            ->paginate(min(50, max(1, (int) $request->query('page_size', 20))));

        return $this->paginated($paginator, fn (YunlabaStoreMapping $mapping): array => $service->presentMapping($mapping));
    }

    public function mapping(Request $request, string $mapping, YunlabaAuthorizationService $service): JsonResponse
    {
        $model = YunlabaStoreMapping::query()
            ->with(['store' => fn ($query) => $query->withoutGlobalScope('campus_context'), 'campus', 'authorizedBy'])
            ->where('public_id', $mapping)
            ->when($this->restrictedCampusIds($request) !== null, fn ($query) => $query->whereIn('campus_id', $this->restrictedCampusIds($request)))
            ->firstOrFail();

        return ApiResponse::success($service->presentMapping($model));
    }

    public function revokeMapping(Request $request, string $mapping, YunlabaAuthorizationService $service, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:4', 'max:500']]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $model = YunlabaStoreMapping::query()
            ->where('public_id', $mapping)
            ->when($this->restrictedCampusIds($request) !== null, fn ($query) => $query->whereIn('campus_id', $this->restrictedCampusIds($request)))
            ->firstOrFail();

        if ($model->status !== YunlabaStoreMapping::STATUS_REVOKED) {
            $relations = ['store' => fn ($query) => $query->withoutGlobalScope('campus_context'), 'campus', 'authorizedBy'];
            $model->load($relations);
            $before = $service->presentMapping($model);
            $payload = $model->payload ?? [];
            $payload['revocation'] = [
                'reason' => $data['reason'],
                'at' => now()->toIso8601String(),
                'admin_id' => $admin->public_id ?? (string) $admin->id,
            ];
            $model->update([
                'status' => YunlabaStoreMapping::STATUS_REVOKED,
                'payload' => $payload,
            ]);
            $after = $service->presentMapping($model->fresh()->load($relations));
            $audit->record($admin, 'yunlaba.mapping.revoke', 'yunlaba_store_mapping', $model->public_id, $before, $after, $data['reason']);
        }

        $model->refresh()->load(['store' => fn ($query) => $query->withoutGlobalScope('campus_context'), 'campus', 'authorizedBy']);

        return ApiResponse::success($service->presentMapping($model), 200, '已解除授权，可重新绑定。');
    }

    public function updateExternalShopId(Request $request, string $mapping, YunlabaAuthorizationService $service, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'external_shop_id' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'reason' => ['required', 'string', 'min:4', 'max:500'],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $model = YunlabaStoreMapping::query()
            ->where('public_id', $mapping)
            ->when($this->restrictedCampusIds($request) !== null, fn ($query) => $query->whereIn('campus_id', $this->restrictedCampusIds($request)))
            ->firstOrFail();
        $relations = ['store' => fn ($query) => $query->withoutGlobalScope('campus_context'), 'campus', 'authorizedBy'];
        $model->load($relations);
        $before = $service->presentMapping($model);
        $payload = $model->payload ?? [];
        $payload['external_shop_id_override'] = [
            'from' => $model->external_shop_id,
            'to' => $data['external_shop_id'],
            'at' => now()->toIso8601String(),
            'admin_id' => $admin->public_id ?? (string) $admin->id,
        ];
        $model->update([
            'external_shop_id' => $data['external_shop_id'],
            'payload' => $payload,
        ]);
        $after = $service->presentMapping($model->fresh()->load($relations));
        $audit->record($admin, 'yunlaba.mapping.external_shop_id', 'yunlaba_store_mapping', $model->public_id, $before, $after, $data['reason']);

        return ApiResponse::success($after, 200, '外部店铺 ID 已更新，可重新推送订单。');
    }

    public function authorizeCampus(Request $request, YunlabaAuthorizationService $service, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'campus_id' => ['required', 'string'],
            'uuid' => ['required', 'string', 'max:128'],
            'reason' => ['required', 'string', 'min:4', 'max:500'],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $source = (string) config('services.yunlaba.source');
        $result = $service->authorizeCampus($admin, $source, $data['uuid'], $data['campus_id']);
        $audit->record($admin, 'yunlaba.campus.authorize', 'yunlaba_store_mapping', $result['id'], null, $result, $data['reason']);

        return ApiResponse::success($result, 200, $result['already_authorized'] ? '该校区已完成授权。' : '校区授权成功。');
    }

    public function index(Request $request, YunlabaDeliveryService $service): JsonResponse
    {
        $status = trim((string) $request->query('status', ''));
        $pushStatus = trim((string) $request->query('push_status', ''));
        $businessType = trim((string) $request->query('business_type', ''));
        $keyword = trim((string) $request->query('keyword', ''));
        $sensitive = in_array('user.view_sensitive', $request->user()->permissionCodes(), true);
        $paginator = YunlabaDelivery::query()
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($pushStatus !== '', fn ($query) => $query->whereHas('pushRecords', fn ($pushes) => $pushes->where('status', $pushStatus)))
            ->when($businessType === 'express_pickup', fn ($query) => $query->whereNotNull('express_pickup_order_id'))
            ->when($businessType === 'store_order', fn ($query) => $query->whereNotNull('order_id'))
            ->when($keyword !== '', fn ($query) => $query->where(function ($inner) use ($keyword): void {
                $inner->where('public_id', $keyword)
                    ->orWhere('external_order_no', 'like', '%'.$keyword.'%')
                    ->orWhereHas('order', fn ($orders) => $orders->withoutGlobalScope('campus_context')->where('order_no', 'like', '%'.$keyword.'%'))
                    ->orWhereHas('expressPickupOrder', fn ($orders) => $orders->withoutGlobalScope('campus_context')->where('order_no', 'like', '%'.$keyword.'%'));
            }))
            ->when($this->restrictedCampusIds($request) !== null, fn ($query) => $this->scopeDeliveries($query, $this->restrictedCampusIds($request)))
            ->latest('id')
            ->paginate(min(50, max(1, (int) $request->query('page_size', 20))));

        return $this->paginated($paginator, fn (YunlabaDelivery $delivery): array => $service->present($delivery, false, $sensitive));
    }

    public function show(Request $request, string $delivery, YunlabaDeliveryService $service): JsonResponse
    {
        $model = $this->findDelivery($request, $delivery);
        $sensitive = in_array('user.view_sensitive', $request->user()->permissionCodes(), true);

        return ApiResponse::success($service->present($model, true, $sensitive));
    }

    public function push(Request $request, string $delivery, YunlabaDeliveryService $service, YunlabaPushService $pushes, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:4', 'max:500']]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $model = $this->findDelivery($request, $delivery);
        $before = $service->present($model, false, false);
        $record = $pushes->pushDelivery($model);
        $after = $service->present($model->fresh(), false, false);
        $audit->record($admin, 'yunlaba.delivery.manual_push', 'yunlaba_delivery', $model->public_id, $before, $after, $data['reason']);

        return ApiResponse::success([
            'delivery' => $after,
            'push_record' => $service->presentPush($record),
        ], 200, '已受理人工推送。');
    }

    public function recreate(Request $request, string $delivery, YunlabaDeliveryService $service, YunlabaPushService $pushes, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:4', 'max:500']]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $model = $this->findDelivery($request, $delivery);
        $before = $service->present($model, false, false);
        $record = $pushes->recreatePush($model);
        $after = $service->present($model->fresh(), false, false);
        $audit->record($admin, 'yunlaba.delivery.recreate_push', 'yunlaba_delivery', $model->public_id, $before, $after, $data['reason']);

        return ApiResponse::success([
            'delivery' => $after,
            'push_record' => $service->presentPush($record),
        ], 200, '已生成新的云喇叭订单号并重新推送。');
    }

    public function batchPush(Request $request, YunlabaDeliveryService $service, YunlabaPushService $pushes, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'delivery_ids' => ['required', 'array', 'min:1', 'max:50'],
            'delivery_ids.*' => ['required', 'string', 'max:64'],
            'reason' => ['required', 'string', 'min:4', 'max:500'],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $items = [];
        $succeeded = 0;
        $failed = 0;

        foreach (array_values(array_unique($data['delivery_ids'])) as $id) {
            try {
                $model = $this->findDelivery($request, $id);
                $before = $service->present($model, false, false);
                $record = $pushes->pushDelivery($model);
                $after = $service->present($model->fresh(), false, false);
                $audit->record($admin, 'yunlaba.delivery.manual_push', 'yunlaba_delivery', $model->public_id, $before, $after, $data['reason']);
                $items[] = [
                    'id' => $id,
                    'ok' => true,
                    'message' => '已受理人工推送。',
                    'push_record' => $service->presentPush($record),
                ];
                $succeeded++;
            } catch (\Throwable $exception) {
                $items[] = [
                    'id' => $id,
                    'ok' => false,
                    'message' => $exception->getMessage(),
                ];
                $failed++;
            }
        }

        return ApiResponse::success([
            'items' => $items,
            'succeeded' => $succeeded,
            'failed' => $failed,
        ], 200, "批量人工推送完成：成功 {$succeeded} 单，失败 {$failed} 单。");
    }

    public function cancel(Request $request, string $delivery, YunlabaDeliveryService $service, YunlabaPushService $pushes, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:4', 'max:500']]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $model = $this->findDelivery($request, $delivery);
        $before = $service->present($model, false, false);
        $record = $pushes->cancelForAdmin($model, $data['reason']);
        $after = $service->present($model->fresh(), false, false);
        $audit->record($admin, 'yunlaba.delivery.manual_cancel', 'yunlaba_delivery', $model->public_id, $before, $after, $data['reason']);

        return ApiResponse::success([
            'delivery' => $after,
            'push_record' => $service->presentPush($record),
        ], 200, '已受理人工撤单。');
    }

    public function complete(Request $request, string $delivery, YunlabaDeliveryService $service, YunlabaCallbackService $callbacks, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:4', 'max:500']]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $model = $this->findDelivery($request, $delivery);
        $before = $service->present($model, false, false);
        $callbacks->markDeliveredByAdmin($model, $admin, $data['reason']);
        $after = $service->present($model->fresh(), true, false);
        $audit->record($admin, 'yunlaba.delivery.manual_complete', 'yunlaba_delivery', $model->public_id, $before, $after, $data['reason']);

        return ApiResponse::success($after, 200, '已标记送达并同步业务订单。');
    }

    public function replayCallback(Request $request, string $delivery, YunlabaDeliveryService $service, YunlabaCallbackService $callbacks, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:4', 'max:500']]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $model = $this->findDelivery($request, $delivery);
        $log = YunlabaCallbackLog::query()
            ->where('delivery_id', $model->id)
            ->whereNotNull('payload')
            ->latest('id')
            ->first();
        if ($log === null) {
            throw ValidationException::withMessages(['delivery' => ['该配送单暂无可重放的回调记录。']]);
        }
        $before = $service->present($model, false, false);
        $result = $callbacks->handle((array) $log->payload, true);
        $after = $service->present($model->fresh(), true, false);
        $audit->record($admin, 'yunlaba.callback.replay', 'yunlaba_delivery', $model->public_id, $before, $after, $data['reason']);

        return ApiResponse::success([
            'delivery' => $after,
            'callback' => $result,
        ], 200, '已重放最近一次回调。');
    }

    public function urge(Request $request, string $delivery, YunlabaDeliveryService $service, YunlabaPushService $pushes, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:4', 'max:500']]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $model = $this->findDelivery($request, $delivery);
        $before = $service->present($model, false, false);
        $record = $pushes->urgeForAdmin($model);
        $after = $service->present($model->fresh(), false, false);
        $audit->record($admin, 'yunlaba.delivery.manual_urge', 'yunlaba_delivery', $model->public_id, $before, $after, $data['reason']);

        return ApiResponse::success([
            'delivery' => $after,
            'push_record' => $service->presentPush($record),
        ], 200, '已受理人工催单。');
    }

    public function retry(Request $request, int $record, YunlabaDeliveryService $service, YunlabaPushService $pushes, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:4', 'max:500']]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $model = YunlabaPushRecord::query()
            ->whereKey($record)
            ->whereHas('delivery', function (Builder $query) use ($request): void {
                if ($this->restrictedCampusIds($request) !== null) {
                    $this->scopeDeliveries($query, $this->restrictedCampusIds($request));
                }
            })
            ->firstOrFail();
        if ($model->status === YunlabaPushRecord::STATUS_SUCCEEDED) {
            throw ValidationException::withMessages(['record' => ['已成功推送的记录不能重复重试。']]);
        }
        $before = $service->presentPush($model, true);
        $pushes->retryNow($model);
        $after = $service->presentPush($model->fresh(), true);
        $audit->record($admin, 'yunlaba.push.retry', 'yunlaba_push_record', (string) $model->id, $before, $after, $data['reason']);

        return ApiResponse::success($after, 200, '已重新加入推送队列。');
    }

    private function findDelivery(Request $request, string $publicId): YunlabaDelivery
    {
        return YunlabaDelivery::query()
            ->where('public_id', $publicId)
            ->when($this->restrictedCampusIds($request) !== null, fn ($query) => $this->scopeDeliveries($query, $this->restrictedCampusIds($request)))
            ->firstOrFail();
    }

    private function scopeDeliveries(Builder $query, array $campusIds): void
    {
        $query->where(function (Builder $inner) use ($campusIds): void {
            $inner->whereHas('mapping', fn ($mapping) => $mapping->whereIn('campus_id', $campusIds))
                ->orWhereHas('order', fn ($orders) => $orders->withoutGlobalScope('campus_context')->whereIn('campus_id', $campusIds))
                ->orWhereHas('expressPickupOrder', fn ($orders) => $orders->withoutGlobalScope('campus_context')->whereIn('campus_id', $campusIds));
        });
    }

    /** @return array<int, int>|null */
    private function restrictedCampusIds(Request $request): ?array
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $roles = $admin->roles()->pluck('code');
        if ($roles->contains('super_admin') || ! $roles->intersect(['campus_agent', 'region_agent'])->isNotEmpty()) {
            return null;
        }

        return $admin->campuses()->pluck('campuses.id')->map(fn ($id): int => (int) $id)->all();
    }

    private function paginated($paginator, callable $presenter): JsonResponse
    {
        return ApiResponse::success([
            'items' => collect($paginator->items())->map($presenter)->values(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }
}
