<?php

namespace App\Modules\Store\Services;

use App\Models\User;
use App\Modules\Fulfillment\Models\Fulfillment;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreInventory;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StoreOrderService
{
    public function __construct(
        private readonly StoreCampusService $campuses,
        private readonly StoreOrderStatusService $statuses,
    ) {}

    /** @param array<string, mixed> $filters */
    public function paginate(Store $store, array $filters, ?int $campusId = null): LengthAwarePaginator
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $size = min(50, max(1, (int) ($filters['page_size'] ?? 20)));
        $status = trim((string) ($filters['status'] ?? ''));
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        $campusId ??= $store->campus_id === null ? null : (int) $store->campus_id;

        return Order::query()
            // 门店订单按显式校区过滤，不能依赖店主个人校区上下文
            ->withoutGlobalScope('campus_context')
            ->when($campusId !== null, fn ($query) => $this->campuses->applyOrderCampus($query, $store, $campusId))
            ->whereHas('items', fn ($query) => $query->where('store_id', $store->id))
            ->with([
                'items' => fn ($query) => $query->where('store_id', $store->id),
                'yunlabaDeliveries',
            ])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when(! empty($filters['preorder']), fn ($query) => $query->where('is_preorder', true))
            ->when($keyword !== '', fn ($query) => $query->where('order_no', 'like', "%{$keyword}%"))
            ->latest('id')
            ->paginate($size, ['*'], 'page', $page)
            ->through(fn (Order $order): array => $this->present($order));
    }

    /** @return array<string, mixed> */
    public function present(Order $order): array
    {
        $items = $order->items->map(fn (OrderItem $item): array => [
            'id' => $item->public_id,
            'product_name' => $item->product_name,
            'sku_name' => $item->sku_name,
            'sku_description' => $this->itemDescription($item),
            'options' => $item->options_snapshot ?? [],
            'image_file_public_id' => $item->image_file_public_id,
            'image_url' => $item->image_url,
            'quantity' => (int) $item->quantity,
            'unit_cash_amount' => (int) $item->unit_cash_amount,
            'packing_fee_amount' => (int) $item->packing_fee_amount,
            'paid_cash_amount' => (int) $item->paid_cash_amount,
            'refunded_cash_amount' => (int) $item->refunded_cash_amount,
            'refunded_quantity' => (int) $item->refunded_quantity,
            'fulfillment_type' => $item->fulfillment_type,
        ]);

        return [
            'id' => $order->public_id,
            'order_no' => $order->order_no,
            'status' => $order->status,
            'fulfillment_type' => $order->fulfillment_type,
            'store_fulfillment_mode' => $order->store_fulfillment_mode,
            'pickup_code' => $order->store_fulfillment_mode === 'pickup' ? $order->pickup_code : null,
            'pickup_verified_at' => $order->pickup_verified_at?->toIso8601String(),
            'is_preorder' => (bool) $order->is_preorder,
            'preorder_ready_at' => $order->preorder_ready_at?->toIso8601String(),
            'created_at' => $order->created_at?->toIso8601String(),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'shipped_at' => $order->shipped_at?->toIso8601String(),
            'completed_at' => $order->completed_at?->toIso8601String(),
            'store_gross_amount' => (int) $items->sum('paid_cash_amount'),
            'store_refunded_amount' => (int) $items->sum('refunded_cash_amount'),
            'package_fee_amount' => (int) $order->package_fee_amount,
            'packing_fee_amount' => (int) $order->packing_fee_amount,
            'shipping_amount' => (int) $order->shipping_amount,
            'items' => $items->all(),
        ] + $this->statuses->present($order, $order->items->first()?->store_id);
    }

    private function itemDescription(OrderItem $item): string
    {
        $specs = collect($item->specs_snapshot ?? [])
            ->map(fn ($value, $key) => sprintf('%s: %s', $key, $value))
            ->implode(', ');
        $options = collect($item->options_snapshot ?? [])
            ->groupBy('group_name')
            ->map(fn ($rows, $group): string => $group.'：'.collect($rows)->pluck('option')->implode('/'))
            ->implode('；');

        return implode(' · ', array_values(array_filter([$specs, $options], fn (string $value): bool => $value !== '')));
    }

    /**
     * 门店自提核销：买家出示自提码，店长/店员核对后完成本店订单项的履约。
     * 以「订单 + 门店」幂等，便于网络重试或重复点击保持结果一致。
     */
    public function verifyPickup(Store $store, Order $order, string $code, User $operator): Order
    {
        $key = hash('sha256', sprintf('store-pickup:%d:%d', $order->id, $store->id));

        return DB::transaction(function () use ($store, $order, $code, $operator, $key): Order {
            $locked = Order::query()->withoutGlobalScope('campus_context')->lockForUpdate()->findOrFail($order->id);
            if ($locked->store_fulfillment_mode !== 'pickup') {
                throw ValidationException::withMessages(['order' => '该订单不是到店自提订单。']);
            }
            if ($locked->paid_at === null) {
                throw ValidationException::withMessages(['order' => '订单尚未支付，不能核销。']);
            }
            $existing = Fulfillment::query()->where('idempotency_key_hash', $key)->first();
            if ($existing !== null) {
                return $locked->fresh();
            }
            if (! in_array($locked->status, ['pending_fulfillment', 'partially_refunded'], true)) {
                throw ValidationException::withMessages(['order' => '订单当前状态不可核销。']);
            }
            if ($locked->pickup_code === null || ! hash_equals((string) $locked->pickup_code, trim($code))) {
                throw ValidationException::withMessages(['pickup_code' => '自提码不正确，请核对后重试。']);
            }
            $items = $locked->items()->where('store_id', $store->id)->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['order' => '该订单不包含本店商品。']);
            }
            $fulfillment = Fulfillment::query()->create([
                'fulfillment_no' => 'P'.now()->format('YmdHis').strtoupper(substr(hash('sha256', $key), 0, 8)),
                'order_id' => $locked->id,
                'method' => 'no_logistics',
                'status' => 'delivered',
                'no_logistics_reason' => '门店自提核销',
                'idempotency_key_hash' => $key,
                'created_by_admin_id' => null,
                'created_by_user_id' => $operator->id,
                'fulfilled_at' => now(),
            ]);
            foreach ($items as $item) {
                $quantity = (int) $item->quantity - (int) $item->refunded_quantity;
                if ($quantity <= 0) {
                    continue;
                }
                DB::table('fulfillment_items')->insert([
                    'fulfillment_id' => $fulfillment->id,
                    'order_item_id' => $item->id,
                    'quantity' => $quantity,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $totalDone = (int) DB::table('fulfillment_items')
                ->join('fulfillments', 'fulfillments.id', '=', 'fulfillment_items.fulfillment_id')
                ->where('fulfillments.order_id', $locked->id)
                ->sum('fulfillment_items.quantity');
            $total = (int) $locked->items()->sum('quantity');
            $attributes = ['pickup_verified_at' => now()];
            if ($totalDone >= $total) {
                $fromStatus = $locked->status;
                $attributes += ['status' => 'fulfilled', 'shipped_at' => $locked->shipped_at ?? now(), 'auto_complete_at' => now()->addDays(7)];
                DB::table('order_status_changes')->insert([
                    'order_id' => $locked->id,
                    'from_status' => $fromStatus,
                    'to_status' => 'fulfilled',
                    'event' => 'pickup_verified',
                    'reason' => '门店自提核销完成。',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $locked->update($attributes);

            return $locked->fresh();
        });
    }

    /** @return array<string, mixed> */
    public function overview(Store $store, ?int $campusId = null): array
    {
        $today = now()->startOfDay();
        $campusId ??= $store->campus_id === null ? null : (int) $store->campus_id;
        $base = Order::query()
            ->withoutGlobalScope('campus_context')
            ->when($campusId !== null, fn ($query) => $this->campuses->applyOrderCampus($query, $store, $campusId))
            ->whereHas('items', fn ($query) => $query->where('store_id', $store->id));

        $paidToday = (clone $base)->whereNotNull('paid_at')->where('paid_at', '>=', $today)->get(['id', 'paid_at']);
        $todayItemTotals = OrderItem::query()
            ->where('store_id', $store->id)
            ->whereIn('order_id', $paidToday->pluck('id'))
            ->selectRaw('COALESCE(SUM(paid_cash_amount), 0) AS paid, COALESCE(SUM(refunded_cash_amount), 0) AS refunded')
            ->first();

        $pendingFulfillment = (clone $base)->whereIn('status', ['pending_fulfillment', 'partially_refunded'])->count();
        $productCounts = $store->products()
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $lowStockThreshold = max(0, (int) ($store->low_stock_threshold ?? 5));
        $lowStock = StoreInventory::query()
            ->whereHas('sku.product', fn ($query) => $query->where('store_id', $store->id))
            ->when($campusId !== null, fn ($query) => $query->where('campus_id', $campusId))
            ->whereRaw('on_hand_quantity - reserved_quantity <= ?', [$lowStockThreshold])
            ->count();

        $unbilled = app(StoreSettlementService::class)->unbilled($store, $campusId);

        // 近 7 日成交趋势（按支付日期聚合）
        $trendStart = now()->subDays(6)->startOfDay();
        $trendRows = (clone $base)
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->where('order_items.store_id', $store->id)
            ->whereNotNull('orders.paid_at')
            ->where('orders.paid_at', '>=', $trendStart)
            ->selectRaw('DATE(orders.paid_at) AS day, COUNT(DISTINCT orders.id) AS orders_count, COALESCE(SUM(order_items.paid_cash_amount - order_items.refunded_cash_amount), 0) AS revenue')
            ->groupBy('day')
            ->get()
            ->keyBy('day');
        $trend = collect(range(6, 0))->map(function (int $offset) use ($trendRows): array {
            $date = now()->subDays($offset)->toDateString();
            $row = $trendRows->get($date);

            return [
                'date' => $date,
                'paid_order_count' => (int) ($row->orders_count ?? 0),
                'revenue_amount' => max(0, (int) ($row->revenue ?? 0)),
            ];
        })->all();

        // 近 30 天热销商品与待处理售后
        $paidOrderIds = (clone $base)->whereNotNull('paid_at')->where('paid_at', '>=', now()->subDays(30))->pluck('id');
        $topProducts = OrderItem::query()
            ->where('store_id', $store->id)
            ->whereIn('order_id', $paidOrderIds)
            ->selectRaw('product_name, SUM(quantity) AS quantity, SUM(paid_cash_amount) AS cash_amount')
            ->groupBy('product_name')
            ->orderByDesc('quantity')
            ->limit(5)
            ->get()
            ->map(fn ($row): array => [
                'product_name' => (string) $row->product_name,
                'quantity' => (int) $row->quantity,
                'cash_amount' => (int) $row->cash_amount,
            ])->all();
        $pendingRefundCount = DB::table('refunds')
            ->join('refund_items', 'refund_items.refund_id', '=', 'refunds.id')
            ->join('order_items', 'order_items.id', '=', 'refund_items.order_item_id')
            ->where('order_items.store_id', $store->id)
            ->whereIn('refunds.status', ['submitted', 'awaiting_return', 'return_in_transit', 'processing'])
            ->distinct()
            ->count('refunds.id');
        $awaitingPickupCount = (clone $base)
            ->where('store_fulfillment_mode', 'pickup')
            ->whereNull('pickup_verified_at')
            ->whereIn('status', ['pending_fulfillment', 'partially_refunded'])
            ->count();
        $lowStockItems = StoreInventory::query()
            ->with(['sku.product'])
            ->whereHas('sku.product', fn ($query) => $query->where('store_id', $store->id))
            ->when($campusId !== null, fn ($query) => $query->where('campus_id', $campusId))
            ->whereRaw('on_hand_quantity - reserved_quantity <= ?', [$lowStockThreshold])
            ->orderByRaw('on_hand_quantity - reserved_quantity')
            ->limit(5)
            ->get()
            ->map(fn (StoreInventory $inventory): array => [
                'sku_id' => $inventory->sku?->public_id,
                'product_name' => $inventory->sku?->product?->name,
                'available_quantity' => max(0, (int) $inventory->on_hand_quantity - (int) $inventory->reserved_quantity),
            ])->all();

        return [
            'store' => [
                'id' => $store->public_id,
                'name' => $store->name,
                'logo_url' => $store->logo_url,
                'status' => $store->status,
                'commission_rate_bps' => (int) $store->commission_rate_bps,
            ],
            'today' => [
                'paid_order_count' => $paidToday->count(),
                'revenue_amount' => max(0, (int) ($todayItemTotals->paid ?? 0) - (int) ($todayItemTotals->refunded ?? 0)),
            ],
            'pending_fulfillment_count' => $pendingFulfillment,
            'product_counts' => [
                'total' => (int) $productCounts->sum(),
                'on_sale' => (int) ($productCounts['on_sale'] ?? 0),
                'draft' => (int) ($productCounts['draft'] ?? 0),
                'off_shelf' => (int) ($productCounts['off_shelf'] ?? 0),
            ],
            'low_stock_sku_count' => $lowStock,
            'low_stock_items' => $lowStockItems,
            'trend_7d' => $trend,
            'top_products' => $topProducts,
            'pending_refund_count' => (int) $pendingRefundCount,
            'awaiting_pickup_count' => (int) $awaitingPickupCount,
            'unbilled' => $unbilled,
        ];
    }
}
