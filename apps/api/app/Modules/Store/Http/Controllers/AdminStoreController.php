<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Campus\Models\Campus;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreCampus;
use App\Modules\Store\Models\StorePrinter;
use App\Modules\Store\Models\StoreProduct;
use App\Modules\Store\Services\StoreCampusService;
use App\Modules\Store\Services\StoreCatalogService;
use App\Modules\Store\Services\StoreOrderStatusService;
use App\Modules\Store\Services\StoreReceiptPrintService;
use App\Modules\Store\Services\StoreSettingsService;
use App\Modules\Store\Services\StoreSettlementService;
use App\Modules\Store\Services\StoreStatsService;
use App\Modules\Yunlaba\Jobs\SyncYunlabaStoreInfoJob;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AdminStoreController extends Controller
{
    /** 门店订单状态页签：与前端 orderStatusLabels 选项保持一致。 */
    private const STORE_ORDER_TAB_STATUSES = [
        'pending_payment', 'pending_fulfillment', 'partially_fulfilled', 'fulfilled',
        'shipped', 'delivered', 'completed', 'cancelled', 'closed',
        'refund_processing', 'refunded', 'partially_refunded',
    ];

    public function index(Request $request, StoreStatsService $stats, StoreSettingsService $settings): JsonResponse
    {
        $status = trim((string) $request->query('status', ''));
        $keyword = trim((string) $request->query('keyword', ''));
        $businessStatus = trim((string) $request->query('business_status', ''));
        $recommended = (bool) $request->query('recommended', false);
        $credential = trim((string) $request->query('credential', ''));
        $sort = trim((string) $request->query('sort', 'default'));
        $campusFilter = trim((string) $request->query('campus_id', ''));
        $page = max(1, (int) $request->query('page', 1));
        $size = min(50, max(1, (int) $request->query('page_size', 20)));

        $paginator = Store::query()
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($campusFilter !== '', function ($query) use ($campusFilter): void {
                $campusId = Campus::query()->where('public_id', $campusFilter)->value('id');
                if (! $campusId) {
                    $query->whereRaw('1 = 0');

                    return;
                }
                $query->whereHas('campuses', fn ($inner) => $inner
                    ->where('campus_id', (int) $campusId)
                    ->where('status', StoreCampus::STATUS_ACTIVE));
            })
            ->when($businessStatus !== '', fn ($query) => $query->where('business_status', $businessStatus))
            ->when($recommended, fn ($query) => $query->where('is_recommended', true))
            ->when($credential === 'missing_business_license', fn ($query) => $query->whereNull('business_license_url'))
            ->when($credential === 'missing_food_license', fn ($query) => $query->whereNull('food_license_url'))
            ->when($credential === 'missing_environment', fn ($query) => $query->where(function ($inner): void {
                $inner->whereNull('environment_images')->orWhereJsonLength('environment_images', 0);
            }))
            ->when($credential === 'expiring', fn ($query) => $query->where(function ($inner): void {
                $deadline = now()->addDays(30)->toDateString();
                $inner->where('license_expire_at', '<=', $deadline)->orWhere('food_license_expire_at', '<=', $deadline);
            }))
            ->when($keyword !== '', fn ($query) => $query->where(function ($inner) use ($keyword): void {
                $inner->where('name', 'like', "%{$keyword}%")->orWhere('contact_phone', 'like', "%{$keyword}%");
            }))
            ->with('owner')
            ->withCount(['products' => fn ($query) => $query->where('status', StoreProduct::STATUS_ON_SALE)])
            ->when($sort === 'heat', fn ($query) => $query->orderByDesc('heat')->orderByDesc('id'))
            ->when($sort === 'rating', fn ($query) => $query->orderByDesc('rating_avg')->orderByDesc('rating_count')->orderByDesc('id'))
            ->when(! in_array($sort, ['heat', 'rating'], true), fn ($query) => $query->orderByDesc('sort_weight')->orderByDesc('id'))
            ->paginate($size, ['*'], 'page', $page);

        $sales = $stats->monthlySales($paginator->getCollection()->pluck('id'));
        $items = $paginator->getCollection()
            ->map(fn (Store $store): array => $this->present($store, (int) ($sales[$store->id] ?? 0)))
            ->when($sort === 'sales', fn ($collection) => $collection->sortByDesc('monthly_sales')->values())
            ->all();

        return ApiResponse::success([
            'items' => $items,
            'pagination' => ['page' => $paginator->currentPage(), 'page_size' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
            'owner_store_limit' => $settings->ownerStoreLimit(),
        ]);
    }

    public function options(Request $request): JsonResponse
    {
        $campusFilter = trim((string) $request->query('campus_id', ''));
        $keyword = trim((string) $request->query('keyword', ''));

        $items = Store::query()
            ->where('status', Store::STATUS_ACTIVE)
            ->when($campusFilter !== '', function ($query) use ($campusFilter): void {
                $campusId = Campus::query()->where('public_id', $campusFilter)->value('id');
                if (! $campusId) {
                    $query->whereRaw('1 = 0');

                    return;
                }
                $query->whereHas('campuses', fn ($inner) => $inner
                    ->where('campus_id', (int) $campusId)
                    ->where('status', StoreCampus::STATUS_ACTIVE));
            })
            ->when($keyword !== '', fn ($query) => $query->where('name', 'like', "%{$keyword}%"))
            ->with(['campus', 'activeCampuses.campus'])
            ->orderBy('name')
            ->get()
            ->map(fn (Store $store): array => [
                'id' => $store->public_id,
                'name' => $store->name,
                'campus_id' => $store->campus?->public_id,
                'campus_name' => $store->campus?->name,
                'campus_ids' => $store->activeCampuses->map(fn (StoreCampus $link) => $link->campus?->public_id)->filter()->values(),
            ])
            ->values();

        return ApiResponse::success(['items' => $items]);
    }

    public function updateSettings(Request $request, StoreSettingsService $settings, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'owner_store_limit' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $before = ['owner_store_limit' => $settings->ownerStoreLimit()];
        $after = ['owner_store_limit' => $settings->updateOwnerStoreLimit($data['owner_store_limit'], $admin)];
        $reason = "调整单人可运营门店上限为 {$after['owner_store_limit']} 家。";
        $audit->record($admin, 'store.settings.update', 'system_setting', StoreSettingsService::SETTING_KEY, $before, $after, $reason);

        return ApiResponse::success($after, 200, '门店运营上限已发布并即时生效。');
    }

    public function show(Store $store, StoreSettlementService $settlements, StoreCampusService $campuses, StoreStatsService $stats): JsonResponse
    {
        $store->load(['owner', 'members.user']);
        $activities = $store->activities()->latest('id')->get();

        return ApiResponse::success([
            ...$this->present($store, (int) ($stats->monthlySales(collect([$store->id]))[$store->id] ?? 0)),
            'stats' => $stats->overview($store, null, '7')['summary'],
            'unbilled' => $settlements->unbilled($store),
            'activities' => $activities->map(fn ($activity): array => [
                'id' => $activity->public_id,
                'type' => $activity->type,
                'title' => $activity->title,
                'threshold_amount' => (int) $activity->threshold_amount,
                'discount_amount' => (int) $activity->discount_amount,
                'enabled' => (bool) $activity->enabled,
                'running' => $activity->isRunning(),
                'starts_at' => $activity->starts_at?->toIso8601String(),
                'ends_at' => $activity->ends_at?->toIso8601String(),
            ])->all(),
            // 开通校区列表含停用记录，便于平台查看与重新启用
            'campuses' => $campuses->links($store)->map(fn ($link): array => [
                ...$campuses->present($link, $store),
                'unbilled' => $link->isActive() ? $settlements->unbilled($store, (int) $link->campus_id) : null,
            ])->values()->all(),
            'members' => $store->members->map(fn ($member): array => [
                'id' => $member->public_id,
                'role' => $member->role,
                'status' => $member->status,
                'nickname' => $member->user?->nickname,
                'phone' => $member->user?->phone,
                'joined_at' => $member->joined_at?->toIso8601String(),
            ])->all(),
        ]);
    }

    public function review(Request $request, Store $store): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:approve,reject'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
            'commission_rate_bps' => ['sometimes', 'integer', 'min:0', 'max:5000'],
        ]);
        if ($data['action'] === 'approve' && trim((string) ($data['reason'] ?? '')) !== '') {
            // 通过时忽略填写的驳回原因，避免歧义
            $data['reason'] = null;
        }
        if ($data['action'] === 'reject' && trim((string) ($data['reason'] ?? '')) === '') {
            throw ValidationException::withMessages(['reason' => ['驳回时必须填写原因。']]);
        }
        if ($store->status !== Store::STATUS_PENDING) {
            throw ValidationException::withMessages(['store' => ['只有待审核的门店可以审核。']]);
        }
        $store->update([
            'status' => $data['action'] === 'approve' ? Store::STATUS_ACTIVE : Store::STATUS_REJECTED,
            'reject_reason' => $data['action'] === 'reject' ? $data['reason'] : null,
            'commission_rate_bps' => $data['commission_rate_bps'] ?? $store->commission_rate_bps,
            'reviewed_at' => now(),
            'reviewed_by_admin_id' => $request->user()->id,
        ]);

        return ApiResponse::success($this->present($store->fresh('owner')), 200, $data['action'] === 'approve' ? '门店已通过审核。' : '门店申请已驳回。');
    }

    public function status(Request $request, Store $store): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:suspend,activate,close'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        $target = match ($data['action']) {
            'suspend' => Store::STATUS_SUSPENDED,
            'activate' => Store::STATUS_ACTIVE,
            'close' => Store::STATUS_CLOSED,
            default => $store->status,
        };
        if ($target === Store::STATUS_ACTIVE && $store->status !== Store::STATUS_SUSPENDED) {
            throw ValidationException::withMessages(['action' => ['只有已暂停的门店可以恢复营业。']]);
        }
        $store->update(['status' => $target, 'reject_reason' => $data['reason'] ?? $store->reject_reason]);

        return ApiResponse::success($this->present($store->fresh('owner')), 200, '门店状态已更新。');
    }

    /** 批量操作：审核通过待审门店，或批量显示/隐藏营业中门店。 */
    public function batch(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:approve,visible,hidden'],
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['string', 'max:64'],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();

        $stores = Store::query()->whereIn('public_id', $data['ids'])->get();
        if ($stores->isEmpty()) {
            throw ValidationException::withMessages(['ids' => ['未找到可操作的门店。']]);
        }

        $succeeded = 0;
        $skipped = 0;
        foreach ($stores as $store) {
            if ($data['action'] === 'approve') {
                if ($store->status !== Store::STATUS_PENDING) {
                    $skipped++;

                    continue;
                }
                $store->update([
                    'status' => Store::STATUS_ACTIVE,
                    'reject_reason' => null,
                    'reviewed_at' => now(),
                    'reviewed_by_admin_id' => $admin->id,
                ]);
                $succeeded++;

                continue;
            }
            if ($store->status !== Store::STATUS_ACTIVE) {
                $skipped++;

                continue;
            }
            $visible = $data['action'] === 'visible';
            if ((bool) $store->is_visible === $visible) {
                $skipped++;

                continue;
            }
            $store->update(['is_visible' => $visible]);
            $succeeded++;
        }

        $label = match ($data['action']) {
            'approve' => '审核通过',
            'visible' => '显示',
            default => '隐藏',
        };

        return ApiResponse::success(
            ['succeeded' => $succeeded, 'skipped' => $skipped],
            200,
            "批量{$label}完成：成功 {$succeeded} 家，跳过 {$skipped} 家。",
        );
    }

    public function update(Request $request, Store $store): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:80'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'regex:/^(1[3-9]\d{9}|0\d{2,3}-?\d{7,8})$/'],
            'logo_url' => ['sometimes', 'nullable', 'url:http,https', 'max:1500'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'business_hours' => ['sometimes', 'nullable', 'string', 'max:60'],
            'commission_rate_bps' => ['sometimes', 'integer', 'min:0', 'max:5000'],
            'shipping_fee_amount' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'free_shipping_threshold' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'],
            'business_status' => ['sometimes', 'in:open,resting'],
            'announcement' => ['sometimes', 'nullable', 'string', 'max:500'],
            'tags' => ['sometimes', 'nullable', 'array', 'max:6'],
            'tags.*' => ['string', 'max:20'],
            'is_recommended' => ['sometimes', 'boolean'],
            'is_visible' => ['sometimes', 'boolean'],
            'is_pinned' => ['sometimes', 'boolean'],
            'is_good_store' => ['sometimes', 'boolean'],
            'heat' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'sort_weight' => ['sometimes', 'integer', 'min:-100000', 'max:100000'],
            'min_order_amount' => ['sometimes', 'integer', 'min:0', 'max:10000000'],
            'package_fee_amount' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'delivery_minutes' => ['sometimes', 'integer', 'min:1', 'max:240'],
            'delivery_radius_meters' => ['sometimes', 'integer', 'min:0', 'max:50000'],
            'low_stock_threshold' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'support_delivery' => ['sometimes', 'boolean'],
            'support_pickup' => ['sometimes', 'boolean'],
            'service_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'license_no' => ['sometimes', 'nullable', 'string', 'max:60'],
            'license_expire_at' => ['sometimes', 'nullable', 'date'],
            'food_license_no' => ['sometimes', 'nullable', 'string', 'max:60'],
            'food_license_expire_at' => ['sometimes', 'nullable', 'date'],
        ]);
        $store->update($data);
        SyncYunlabaStoreInfoJob::dispatch($store->id);

        return ApiResponse::success($this->present($store->fresh('owner')));
    }

    public function campusStatus(Request $request, Store $store, Campus $campus, StoreCampusService $campuses): JsonResponse
    {
        $data = $request->validate(['action' => ['required', 'in:enable,disable']]);
        $link = $campuses->setStatus($store, $campus, $data['action'], $request->user()->id);

        return ApiResponse::success($campuses->present($link, $store), 200, $data['action'] === 'enable' ? '校区已开通。' : '校区已停用。');
    }

    /** 跨门店订单查询：只返回包含门店商品的订单，可按门店、状态、关键词与下单时间筛选。 */
    public function orders(Request $request, StoreOrderStatusService $statuses): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'page_size' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'store_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'status' => ['sometimes', 'nullable', 'string', 'max:32'],
            'keyword' => ['sometimes', 'nullable', 'string', 'max:100'],
            'created_from' => ['sometimes', 'nullable', 'date'],
            'created_to' => ['sometimes', 'nullable', 'date', 'after_or_equal:created_from'],
        ]);

        $storeId = trim((string) ($filters['store_id'] ?? ''));
        $status = trim((string) ($filters['status'] ?? ''));
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $size = min(100, max(1, (int) ($filters['page_size'] ?? 20)));

        // 与列表共用门店/关键词/时间过滤与校区隔离，唯独去掉 status 维度，保证各状态页签计数互斥且与列表一致。
        $storeDbId = null;
        if ($storeId !== '') {
            $storeDbId = Store::query()
                ->withoutGlobalScope('campus_context')
                ->where('public_id', $storeId)
                ->value('id');
        }

        $buildBaseQuery = function (bool $applyStatus) use ($filters, $storeId, $storeDbId, $status, $keyword): Builder {
            return Order::query()
                ->withoutGlobalScope('campus_context')
                ->whereHas('items', fn ($query) => $query->whereNotNull('store_id'))
                ->when($applyStatus && $status !== '', fn ($query) => $query->where('status', $status))
                ->when($filters['created_from'] ?? null, fn ($query, string $date) => $query->where('created_at', '>=', $date))
                ->when($filters['created_to'] ?? null, fn ($query, string $date) => $query->where('created_at', '<=', $date.' 23:59:59'))
                ->when($keyword !== '', fn ($query) => $query->where(function ($inner) use ($keyword): void {
                    $inner->where('order_no', 'like', "%{$keyword}%")
                        ->orWhereHas('user', fn ($userQuery) => $userQuery
                            ->where('nickname', 'like', "%{$keyword}%")
                            ->orWhere('public_id', $keyword));
                }))
                ->when($storeId !== '', function ($query) use ($storeDbId): void {
                    if ($storeDbId === null) {
                        $query->whereRaw('1 = 0');

                        return;
                    }
                    $query->whereHas('items', fn ($inner) => $inner->where('store_id', $storeDbId));
                });
        };

        $summaryQuery = $buildBaseQuery(false);
        $statusCounts = (clone $summaryQuery)
            ->reorder()
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($value): int => (int) $value);
        $tabCounts = ['all' => (int) $statusCounts->sum()];
        foreach (self::STORE_ORDER_TAB_STATUSES as $statusKey) {
            $tabCounts[$statusKey] = (int) ($statusCounts->get($statusKey) ?? 0);
        }

        $paginator = $buildBaseQuery(true)
            ->with(['user', 'items.store', 'latestStorePrintJob.printer', 'yunlabaDeliveries'])
            ->latest('id')
            ->paginate($size, ['*'], 'page', $page);

        $storeIds = $paginator->getCollection()
            ->flatMap(fn (Order $order) => $order->items->pluck('store_id'))
            ->filter()
            ->unique()
            ->values();
        $storesWithPrinters = StorePrinter::query()
            ->whereIn('store_id', $storeIds)
            ->where('status', 'enabled')
            ->pluck('store_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        return ApiResponse::success([
            'items' => $paginator->getCollection()
                ->map(fn (Order $order): array => $this->presentStoreOrder($order, $storesWithPrinters, $statuses))
                ->all(),
            'summary' => [
                'total' => $tabCounts['all'],
                'tab_counts' => $tabCounts,
                'paid_cash_amount_cents' => (int) (clone $summaryQuery)
                    ->reorder()
                    ->selectRaw('COALESCE(SUM(paid_wallet_amount + paid_external_amount), 0) AS aggregate')
                    ->value('aggregate'),
            ],
            'pagination' => ['page' => $paginator->currentPage(), 'page_size' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        $status = trim((string) $request->query('status', ''));
        $keyword = trim((string) $request->query('keyword', ''));
        $storeId = trim((string) $request->query('store_id', ''));
        $campusFilter = trim((string) $request->query('campus_id', ''));
        $page = max(1, (int) $request->query('page', 1));
        $size = min(50, max(1, (int) $request->query('page_size', 20)));

        $paginator = StoreProduct::query()
            ->whereHas('store')
            ->when($storeId !== '', fn ($query) => $query->whereHas('store', fn ($inner) => $inner->where('public_id', $storeId)))
            ->when($campusFilter !== '', function ($query) use ($campusFilter): void {
                $campusId = Campus::query()->where('public_id', $campusFilter)->value('id');
                if (! $campusId) {
                    $query->whereRaw('1 = 0');

                    return;
                }
                $query->whereHas('store', fn ($inner) => $inner->whereHas('campuses', fn ($campuses) => $campuses
                    ->where('campus_id', (int) $campusId)
                    ->where('status', StoreCampus::STATUS_ACTIVE)));
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($keyword !== '', fn ($query) => $query->where('name', 'like', "%{$keyword}%"))
            ->with(['store.campus', 'skus'])
            ->latest('id')
            ->paginate($size, ['*'], 'page', $page);

        return ApiResponse::success([
            'items' => $paginator->getCollection()->map(fn (StoreProduct $product): array => [
                'id' => $product->public_id,
                'name' => $product->name,
                'cover_url' => $product->cover_url,
                'status' => $product->status,
                'admin_off_shelf_reason' => $product->admin_off_shelf_reason,
                'store' => $product->store === null ? null : ['id' => $product->store->public_id, 'name' => $product->store->name],
                'campus' => $product->store?->campus === null ? null : ['id' => $product->store->campus->public_id, 'name' => $product->store->campus->name],
                'sku_count' => $product->skus->count(),
                'price_from' => $product->skus->min('cash_amount'),
                'price_to' => $product->skus->max('cash_amount'),
                'created_at' => $product->created_at?->toIso8601String(),
            ])->all(),
            'pagination' => ['page' => $paginator->currentPage(), 'page_size' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
        ]);
    }

    public function productStatus(Request $request, StoreProduct $storeProduct, StoreCatalogService $catalog): JsonResponse
    {
        abort_unless(Store::query()->whereKey($storeProduct->store_id)->exists(), 404);
        $data = $request->validate([
            'action' => ['required', 'in:off_shelf,clear_block'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        if ($data['action'] === 'off_shelf') {
            $product = $catalog->transition($storeProduct, 'off_shelf', $data['reason'] ?? '平台运营下架', null, $request->user()->id);
        } else {
            $product = $catalog->clearAdminBlock($storeProduct, $request->user()->id);
        }

        return ApiResponse::success([
            'id' => $product->public_id,
            'status' => $product->status,
            'admin_off_shelf_reason' => $product->admin_off_shelf_reason,
        ], 200, '商品状态已更新。');
    }

    public function batchProductStatus(Request $request, StoreCatalogService $catalog): JsonResponse
    {
        $data = $request->validate([
            'product_ids' => ['required', 'array', 'min:1', 'max:200'],
            'product_ids.*' => ['string'],
            'action' => ['required', 'in:off_shelf,clear_block'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        $admin = $request->user();
        $products = StoreProduct::query()
            ->whereHas('store')
            ->whereIn('public_id', $data['product_ids'])
            ->get();
        $found = $products->keyBy('public_id');
        $succeeded = 0;
        $skipped = 0;
        $errors = [];
        foreach ($data['product_ids'] as $publicId) {
            $product = $found->get($publicId);
            if ($product === null) {
                $skipped++;

                continue;
            }
            try {
                if ($data['action'] === 'off_shelf') {
                    if ($product->admin_off_shelf_reason !== null) {
                        $skipped++;

                        continue;
                    }
                    $catalog->transition($product, 'off_shelf', $data['reason'] ?? '平台运营批量下架', null, $admin->id);
                } else {
                    if ($product->admin_off_shelf_reason === null) {
                        $skipped++;

                        continue;
                    }
                    $catalog->clearAdminBlock($product, $admin->id);
                }
                $succeeded++;
            } catch (ValidationException $e) {
                $skipped++;
                $errors[] = $product->name.'：'.implode('；', $e->errors());
            } catch (\Throwable $e) {
                $skipped++;
                $errors[] = $product->name.'：'.$e->getMessage();
            }
        }

        return ApiResponse::success([
            'total' => count($data['product_ids']),
            'succeeded' => $succeeded,
            'skipped' => $skipped,
            'errors' => $errors,
        ], 200, $succeeded > 0 ? '批量操作完成。' : '没有商品被更新。');
    }

    /**
     * @param  array<int, int>  $storesWithPrinters
     * @return array<string, mixed>
     */
    private function presentStoreOrder(Order $order, array $storesWithPrinters = [], ?StoreOrderStatusService $statuses = null): array
    {
        $items = $order->items->filter(fn (OrderItem $item): bool => $item->store_id !== null);
        $itemRows = $items->map(fn (OrderItem $item): array => [
            'id' => $item->public_id,
            'store' => [
                'id' => $item->store?->public_id,
                'name' => $item->store?->name ?? $item->store_name,
            ],
            'product_name' => $item->product_name,
            'sku_name' => $item->sku_name,
            'options_text' => collect($item->options_snapshot ?? [])
                ->groupBy('group_name')
                ->map(fn ($rows, $group): string => $group.'：'.collect($rows)->pluck('option')->implode('/'))
                ->implode('；'),
            'quantity' => (int) $item->quantity,
            'paid_cash_amount' => (int) $item->paid_cash_amount,
            'packing_fee_amount' => (int) $item->packing_fee_amount,
            'refunded_cash_amount' => (int) $item->refunded_cash_amount,
        ]);

        return [
            'id' => $order->public_id,
            'order_no' => $order->order_no,
            'status' => $order->status,
            'fulfillment_type' => $order->fulfillment_type,
            'created_at' => $order->created_at?->toIso8601String(),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'user' => [
                'id' => $order->user?->public_id,
                'nickname' => $order->user?->nickname,
            ],
            'store_names' => $items->pluck('store.name')->filter()->unique()->values()->all(),
            'store_amount' => (int) $items->sum('paid_cash_amount'),
            'store_refunded_amount' => (int) $items->sum('refunded_cash_amount'),
            'package_fee_amount' => (int) $order->package_fee_amount,
            'packing_fee_amount' => (int) $order->packing_fee_amount,
            'item_quantity' => (int) $items->sum('quantity'),
            'items' => $itemRows->all(),
            'print' => $this->storePrintState($order, $storesWithPrinters),
        ] + ($statuses ?? app(StoreOrderStatusService::class))->present($order);
    }

    /**
     * @param  array<int, int>  $storesWithPrinters
     * @return array<string, mixed>
     */
    private function storePrintState(Order $order, array $storesWithPrinters): array
    {
        $storeIds = $order->items->pluck('store_id')->filter()->unique();
        $hasPrinter = $storeIds->count() === 1
            && in_array((int) $storeIds->first(), $storesWithPrinters, true);
        $eligibility = app(StoreReceiptPrintService::class)->eligibility($order, $hasPrinter);
        $job = $order->latestStorePrintJob;

        return [
            'eligible' => $eligibility['eligible'],
            'reason' => $eligibility['reason'],
            'status' => $job?->status ?? 'not_printed',
            'job_id' => $job?->public_id,
            'printed_at' => $job?->printed_at?->toIso8601String(),
            'printer_name' => $job?->printer?->name,
            'error_message' => $job?->error_message,
        ];
    }

    /** @return array<string, mixed> */
    private function present(Store $store, int $monthlySales = 0): array
    {
        return [
            'id' => $store->public_id,
            'name' => $store->name,
            'logo_url' => $store->logo_url,
            'description' => $store->description,
            'tags' => $store->tags ?? [],
            'is_recommended' => (bool) $store->is_recommended,
            'is_visible' => (bool) $store->is_visible,
            'is_pinned' => (bool) $store->is_pinned,
            'is_good_store' => (bool) $store->is_good_store,
            'heat' => (int) $store->heat,
            'sort_weight' => (int) $store->sort_weight,
            'business_status' => $store->business_status,
            'announcement' => $store->announcement,
            'min_order_amount' => (int) $store->min_order_amount,
            'package_fee_amount' => (int) $store->package_fee_amount,
            'delivery_minutes' => (int) $store->delivery_minutes,
            'delivery_radius_meters' => (int) $store->delivery_radius_meters,
            'low_stock_threshold' => (int) $store->low_stock_threshold,
            'latitude' => $store->latitude === null ? null : (float) $store->latitude,
            'longitude' => $store->longitude === null ? null : (float) $store->longitude,
            'support_delivery' => (bool) $store->support_delivery,
            'support_pickup' => (bool) $store->support_pickup,
            'service_phone' => $store->service_phone,
            'license_no' => $store->license_no,
            'license_expire_at' => $store->license_expire_at?->toDateString(),
            'food_license_no' => $store->food_license_no,
            'food_license_expire_at' => $store->food_license_expire_at?->toDateString(),
            'business_license_url' => $store->business_license_url,
            'food_license_url' => $store->food_license_url,
            'environment_images' => array_values(array_filter((array) ($store->environment_images ?? []))),
            'credentials_updated_at' => $store->credentials_updated_at?->toIso8601String(),
            'credential_status' => [
                'has_business_license' => filled($store->business_license_url),
                'has_food_license' => filled($store->food_license_url),
                'has_environment' => count(array_filter((array) ($store->environment_images ?? []))) > 0,
                'expiring_soon' => ($store->food_license_expire_at !== null && $store->food_license_expire_at->lte(now()->addDays(30)))
                    || ($store->license_expire_at !== null && $store->license_expire_at->lte(now()->addDays(30))),
            ],
            'rating_avg' => (float) $store->rating_avg,
            'rating_count' => (int) $store->rating_count,
            'monthly_sales' => $monthlySales,
            'license_expiring' => ($store->food_license_expire_at !== null && $store->food_license_expire_at->lte(now()->addDays(30)))
                || ($store->license_expire_at !== null && $store->license_expire_at->lte(now()->addDays(30))),
            'contact_phone' => $store->contact_phone,
            'address' => $store->address,
            'business_hours' => $store->business_hours,
            'status' => $store->status,
            'reject_reason' => $store->reject_reason,
            'commission_rate_bps' => (int) $store->commission_rate_bps,
            'shipping_fee_amount' => (int) $store->shipping_fee_amount,
            'free_shipping_threshold' => $store->free_shipping_threshold === null ? null : (int) $store->free_shipping_threshold,
            'campus_id' => $store->campus_id,
            'campus_name' => $store->campus_id === null ? null : Campus::query()->whereKey($store->campus_id)->value('name'),
            'owner' => $store->owner === null ? null : [
                'id' => $store->owner->public_id,
                'nickname' => $store->owner->nickname,
                'phone' => $store->owner->phone,
                'status' => $store->owner->status,
            ],
            'product_count' => (int) ($store->products_count ?? 0),
            'applied_at' => $store->applied_at?->toIso8601String(),
            'reviewed_at' => $store->reviewed_at?->toIso8601String(),
            'created_at' => $store->created_at?->toIso8601String(),
        ];
    }
}
