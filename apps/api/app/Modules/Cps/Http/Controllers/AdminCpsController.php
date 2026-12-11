<?php

namespace App\Modules\Cps\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Cps\Models\CpsBusiness;
use App\Modules\Cps\Models\CpsCallbackLog;
use App\Modules\Cps\Models\CpsLink;
use App\Modules\Cps\Models\CpsOrder;
use App\Modules\Cps\Models\CpsPromotion;
use App\Modules\Cps\Models\CpsSettlement;
use App\Modules\Cps\Services\CpsClient;
use App\Modules\Cps\Services\CpsService;
use App\Modules\Cps\Services\CpsSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class AdminCpsController extends Controller
{
    public function overview(CpsService $service): JsonResponse
    {
        return ApiResponse::success($service->overview());
    }

    public function settings(CpsSettingsService $settings): JsonResponse
    {
        return ApiResponse::success($settings->snapshot());
    }

    public function updateSettings(Request $request, CpsSettingsService $settings, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'mode' => ['sometimes', 'in:live,mock'],
            'app_key' => ['sometimes', 'nullable', 'string', 'max:128'],
            'app_secret' => ['sometimes', 'nullable', 'string', 'max:500'],
            'clear_secret' => ['sometimes', 'boolean'],
            'promotion_id' => ['sometimes', 'nullable', 'string', 'max:128'],
            'base_url' => ['sometimes', 'url', 'max:255'],
            'alliance_base_url' => ['sometimes', 'url', 'max:255'],
            'timeout_seconds' => ['sometimes', 'integer', 'min:1', 'max:120'],
            'reason' => ['required', 'string', 'min:4', 'max:500'],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $reason = $data['reason'];
        unset($data['reason']);
        $before = $settings->snapshot();
        $after = $settings->update($data);
        $audit->record($admin, 'cps.settings.update', 'cps_settings', 'yunzhan', $before, $after, $reason);

        return ApiResponse::success($after, 200, 'CPS 配置已保存。');
    }

    public function testSettings(CpsSettingsService $settings, CpsClient $client): JsonResponse
    {
        try {
            $result = $client->testConnection();
            $settings->markTested(true, '业务数 '.$result['business_count']);

            return ApiResponse::success($result, 200, $result['message']);
        } catch (Throwable $exception) {
            $settings->markTested(false, $exception->getMessage());

            return ApiResponse::error('CPS_CONNECTION_FAILED', $exception->getMessage(), 422);
        }
    }

    public function businesses(Request $request): JsonResponse
    {
        $query = CpsBusiness::query()
            ->when($request->query('keyword'), fn ($q, $keyword) => $q->where(fn ($sub) => $sub
                ->where('name', 'like', '%'.$keyword.'%')
                ->orWhere('platform_code', 'like', '%'.$keyword.'%')))
            ->when($request->query('group'), fn ($q, $group) => $q->where('group', $group))
            ->orderByDesc('id');

        return ApiResponse::success($this->paginate($query, $request));
    }

    public function syncBusinesses(CpsService $service): JsonResponse
    {
        $count = $service->syncBusinesses();

        return ApiResponse::success(['synced' => $count], 200, '业务列表已同步。');
    }

    public function promotions(Request $request): JsonResponse
    {
        $query = CpsPromotion::query()
            ->when($request->query('keyword'), fn ($q, $keyword) => $q->where(fn ($sub) => $sub
                ->where('name', 'like', '%'.$keyword.'%')
                ->orWhere('promotion_id', 'like', '%'.$keyword.'%')))
            ->orderByDesc('id');

        return ApiResponse::success($this->paginate($query, $request));
    }

    public function storePromotion(Request $request): JsonResponse
    {
        $data = $request->validate([
            'promotion_id' => ['required', 'string', 'max:128', 'unique:cps_promotions,promotion_id'],
            'name' => ['required', 'string', 'max:120'],
            'biz' => ['nullable', 'string', 'max:80'],
            'status' => ['sometimes', 'in:active,inactive'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);
        $promotion = CpsPromotion::query()->create($data);

        return ApiResponse::success($promotion, 201, '推广位已创建。');
    }

    public function updatePromotion(Request $request, CpsPromotion $promotion): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'biz' => ['nullable', 'string', 'max:80'],
            'status' => ['sometimes', 'in:active,inactive'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);
        $promotion->update($data);

        return ApiResponse::success($promotion, 200, '推广位已更新。');
    }

    public function destroyPromotion(CpsPromotion $promotion): JsonResponse
    {
        $promotion->delete();

        return ApiResponse::success(null, 200, '推广位已删除。');
    }

    public function links(Request $request): JsonResponse
    {
        $query = CpsLink::query()
            ->when($request->query('biz'), fn ($q, $biz) => $q->where('biz', $biz))
            ->when($request->query('keyword'), fn ($q, $keyword) => $q->where(fn ($sub) => $sub
                ->where('title', 'like', '%'.$keyword.'%')
                ->orWhere('promotion_url', 'like', '%'.$keyword.'%')))
            ->orderByDesc('id');

        return ApiResponse::success($this->paginate($query, $request));
    }

    public function storeLink(Request $request, CpsService $service): JsonResponse
    {
        $data = $request->validate([
            'biz' => ['required', 'string', 'max:80'],
            'origin_url' => ['required', 'url', 'max:2000'],
            'promotion_id' => ['nullable', 'string', 'max:128'],
            'link_type' => ['sometimes', 'in:h5,mini_program,qrcode,deeplink'],
            'title' => ['nullable', 'string', 'max:200'],
            'item_id' => ['nullable', 'string', 'max:128'],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $link = $service->createLink($data, $admin->id);

        return ApiResponse::success($link, 201, '推广链接已生成。');
    }

    public function orders(Request $request): JsonResponse
    {
        // 与列表共用 biz/keyword 过滤，唯独去掉 settle_status 维度，保证各状态页签计数互斥且与列表一致。
        $base = CpsOrder::query()
            ->when($request->query('biz'), fn ($q, $biz) => $q->where('biz', $biz))
            ->when($request->query('keyword'), fn ($q, $keyword) => $q->where(fn ($sub) => $sub
                ->where('platform_order_no', 'like', '%'.$keyword.'%')
                ->orWhere('title', 'like', '%'.$keyword.'%')));

        $settleCounts = (clone $base)
            ->reorder()
            ->selectRaw('settle_status, COUNT(*) AS aggregate')
            ->groupBy('settle_status')
            ->pluck('aggregate', 'settle_status')
            ->map(fn ($value): int => (int) $value);
        $tabCounts = [
            'all' => (int) $settleCounts->sum(),
            'pending' => (int) ($settleCounts->get('pending') ?? 0),
            'settled' => (int) ($settleCounts->get('settled') ?? 0),
        ];
        $pendingCommissionCents = (int) (clone $base)->where('settle_status', 'pending')->sum('commission_cents');

        $query = $base
            ->when($request->query('settle_status'), fn ($q, $status) => $q->where('settle_status', $status))
            ->orderByDesc('ordered_at')
            ->orderByDesc('id');

        $result = $this->paginate($query, $request);
        $result['summary'] = [
            'total' => $tabCounts['all'],
            'tab_counts' => $tabCounts,
            'pending_commission_cents' => $pendingCommissionCents,
        ];

        return ApiResponse::success($result);
    }

    public function syncOrders(Request $request, CpsService $service, CpsSettingsService $settings): JsonResponse
    {
        $data = $request->validate([
            'start_time' => ['nullable', 'date'],
            'end_time' => ['nullable', 'date'],
        ]);
        $effective = $settings->effective();
        $count = $service->syncOrders(array_filter([
            'promotion_id' => $effective['promotion_id'],
            'start_time' => $data['start_time'] ?? now()->subDays(7)->toDateTimeString(),
            'end_time' => $data['end_time'] ?? now()->toDateTimeString(),
        ], static fn ($value) => $value !== null && $value !== ''));

        return ApiResponse::success(['synced' => $count], 200, 'CPS 订单已同步。');
    }

    public function settlements(Request $request): JsonResponse
    {
        $query = CpsSettlement::query()
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->orderByDesc('settled_at')
            ->orderByDesc('id');

        return ApiResponse::success($this->paginate($query, $request));
    }

    public function syncSettlements(Request $request, CpsService $service, CpsSettingsService $settings): JsonResponse
    {
        $data = $request->validate([
            'start_time' => ['nullable', 'date'],
            'end_time' => ['nullable', 'date'],
        ]);
        $effective = $settings->effective();
        $count = $service->syncSettlements(array_filter([
            'promotion_id' => $effective['promotion_id'],
            'start_time' => $data['start_time'] ?? now()->subDays(30)->toDateTimeString(),
            'end_time' => $data['end_time'] ?? now()->toDateTimeString(),
        ], static fn ($value) => $value !== null && $value !== ''));

        return ApiResponse::success(['synced' => $count], 200, '结算单已同步。');
    }

    public function callbacks(Request $request): JsonResponse
    {
        $query = CpsCallbackLog::query()
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->orderByDesc('id');

        return ApiResponse::success($this->paginate($query, $request));
    }

    /** @return array{items: mixed, pagination: array<string, int>} */
    private function paginate($query, Request $request): array
    {
        $page = max(1, (int) $request->query('page', 1));
        $pageSize = min(100, max(1, (int) $request->query('page_size', 20)));
        $total = (clone $query)->count();
        $items = $query->forPage($page, $pageSize)->get()->values();

        return [
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'page_size' => $pageSize,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $pageSize)),
            ],
        ];
    }
}
