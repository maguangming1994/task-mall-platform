<?php

namespace App\Modules\Store\Services;

use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Store\Models\Store;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StoreStatsService
{
    public function __construct(
        private readonly StoreCampusService $campuses,
        private readonly StoreFeeService $fees,
    ) {}

    /**
     * 近 30 天门店销量（按已支付订单商品数量聚合）。
     *
     * @param  Collection<int, int>  $storeIds
     * @return array<int, int>
     */
    public function monthlySales(Collection $storeIds): array
    {
        if ($storeIds->isEmpty()) {
            return [];
        }

        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('order_items.store_id', $storeIds->all())
            ->whereNotNull('orders.paid_at')
            ->where('orders.paid_at', '>=', now()->subDays(30))
            ->whereNotIn('orders.status', ['cancelled', 'refunded'])
            ->groupBy('order_items.store_id')
            ->selectRaw('order_items.store_id AS store_id, SUM(order_items.quantity) AS quantity')
            ->pluck('quantity', 'store_id')
            ->map(fn ($quantity) => (int) $quantity)
            ->all();
    }

    /** @return array<string, mixed> */
    public function overview(Store $store, ?int $campusId, string $range): array
    {
        $days = $range === '30' ? 30 : 7;
        $since = now()->subDays($days)->startOfDay();
        $campusId ??= $store->campus_id === null ? null : (int) $store->campus_id;
        $base = Order::query()
            ->withoutGlobalScope('campus_context')
            ->when($campusId !== null, fn ($query) => $this->campuses->applyOrderCampus($query, $store, $campusId))
            ->whereHas('items', fn ($query) => $query->where('store_id', $store->id));

        $validOrders = (clone $base)
            ->whereNotNull('paid_at')
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->where('paid_at', '>=', $since)
            ->with(['items' => fn ($query) => $query->select([
                'id', 'order_id', 'store_id', 'quantity', 'refunded_quantity',
                'paid_cash_amount', 'refunded_cash_amount', 'packing_fee_amount', 'package_fee_amount',
            ])])
            ->get(['id', 'paid_at', 'package_fee_amount', 'packing_fee_amount', 'fee_discount_amount']);
        $orderIds = $validOrders->pluck('id')->all();
        $totals = $orderIds === [] ? null : OrderItem::query()
            ->whereIn('order_id', $orderIds)
            ->where('store_id', $store->id)
            ->selectRaw('COALESCE(SUM(paid_cash_amount), 0) AS paid, COALESCE(SUM(refunded_cash_amount), 0) AS refunded')
            ->first();
        $goodsGross = (int) ($totals->paid ?? 0);
        $goodsRefunded = (int) ($totals->refunded ?? 0);
        $feeByOrder = $validOrders->mapWithKeys(function ($order) use ($store): array {
            return [$order->id => $this->fees->forOrder($order, (int) $store->id)];
        });
        $feeGross = $feeByOrder->sum(fn (array $fee): int => (int) $fee['package'] + (int) $fee['packing']);
        $feeDiscount = $feeByOrder->sum(fn (array $fee): int => (int) $fee['discount']);
        $feeRefunded = $feeByOrder->sum(fn (array $fee): int => (int) $fee['refunded']);
        $feeNet = max(0, $feeGross - $feeDiscount - $feeRefunded);
        $gross = $goodsGross + $feeGross;
        $refunded = $goodsRefunded + $feeRefunded;
        $net = max(0, max(0, $goodsGross - $goodsRefunded) + $feeNet);
        $orderCount = $validOrders->count();
        $avg = $orderCount > 0 ? intdiv($net, $orderCount) : 0;
        $invalidCount = (clone $base)
            ->whereIn('status', ['cancelled', 'refunded'])
            ->where('created_at', '>=', $since)
            ->count();

        $perOrder = $orderIds === [] ? collect() : OrderItem::query()
            ->whereIn('order_id', $orderIds)
            ->where('store_id', $store->id)
            ->selectRaw('order_id, COALESCE(SUM(paid_cash_amount - refunded_cash_amount), 0) AS amount')
            ->groupBy('order_id')
            ->pluck('amount', 'order_id');
        $paidAt = $validOrders->keyBy('id')->map(fn ($order) => $order->paid_at);
        $orderFeeNet = $feeByOrder->map(fn (array $fee): int => max(0, (int) $fee['package'] + (int) $fee['packing'] - (int) $fee['discount'] - (int) $fee['refunded']));
        $trend = [];
        foreach ($perOrder as $orderId => $amount) {
            $paidTime = $paidAt->get($orderId);
            if ($paidTime === null) {
                continue;
            }
            $date = Carbon::parse($paidTime)->toDateString();
            $trend[$date] ??= ['date' => $date, 'gross_amount' => 0, 'order_count' => 0];
            $trend[$date]['gross_amount'] += (int) $amount + (int) $orderFeeNet->get($orderId, 0);
            $trend[$date]['order_count'] += 1;
        }
        ksort($trend);

        $itemRows = $orderIds === [] ? collect() : OrderItem::query()
            ->whereIn('order_id', $orderIds)
            ->where('store_id', $store->id)
            ->selectRaw('product_name, SUM(quantity) AS quantity, COALESCE(SUM(paid_cash_amount - refunded_cash_amount), 0) AS gross_amount')
            ->groupBy('product_name')
            ->orderByDesc('gross_amount')
            ->limit(50)
            ->get();

        return [
            'summary' => [
                'gross_amount' => $gross,
                'refunded_amount' => $refunded,
                'fee_amount' => $feeNet,
                'net_amount' => $net,
                'valid_order_count' => $orderCount,
                'invalid_order_count' => $invalidCount,
                'avg_order_amount' => $avg,
                'merchant_income' => (int) round(max(0, $goodsGross - $goodsRefunded) * (1 - (int) $store->commission_rate_bps / 10000)) + $feeNet,
            ],
            'trend' => array_values($trend),
            'items' => $itemRows->map(fn ($item) => [
                'product_name' => $item->product_name,
                'quantity' => (int) $item->quantity,
                'gross_amount' => (int) $item->gross_amount,
            ])->all(),
            'range' => $days,
        ];
    }

    /** @return array<string, mixed> */
    public function customers(Store $store, array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $size = min(50, max(1, (int) ($filters['page_size'] ?? 20)));
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        $level = trim((string) ($filters['level'] ?? ''));

        $query = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('users', 'users.id', '=', 'orders.user_id')
            ->where('order_items.store_id', $store->id)
            ->whereNotNull('orders.paid_at')
            ->whereNotIn('orders.status', ['cancelled', 'refunded'])
            ->when($keyword !== '', fn ($inner) => $inner->where(function ($where) use ($keyword): void {
                $where->where('users.nickname', 'like', "%{$keyword}%")->orWhere('users.phone', 'like', "%{$keyword}%");
            }))
            ->selectRaw('users.id AS user_id, users.public_id AS user_public_id, users.nickname AS nickname, users.phone AS phone, COUNT(DISTINCT orders.id) AS order_count, COALESCE(SUM(order_items.paid_cash_amount - order_items.refunded_cash_amount), 0) AS total_spent, MAX(orders.paid_at) AS last_order_at')
            ->groupBy('users.id', 'users.public_id', 'users.nickname', 'users.phone')
            ->orderByDesc('total_spent');

        if ($level !== '') {
            $thresholds = ['silver' => 50000, 'gold' => 200000, 'diamond' => 500000];
            if ($level === 'normal') {
                $query->havingRaw('COALESCE(SUM(order_items.paid_cash_amount - order_items.refunded_cash_amount), 0) < ?', [$thresholds['silver']]);
            } elseif (isset($thresholds[$level])) {
                $query->havingRaw('COALESCE(SUM(order_items.paid_cash_amount - order_items.refunded_cash_amount), 0) >= ?', [$thresholds[$level]]);
                if ($level === 'silver') {
                    $query->havingRaw('COALESCE(SUM(order_items.paid_cash_amount - order_items.refunded_cash_amount), 0) < ?', [$thresholds['gold']]);
                }
                if ($level === 'gold') {
                    $query->havingRaw('COALESCE(SUM(order_items.paid_cash_amount - order_items.refunded_cash_amount), 0) < ?', [$thresholds['diamond']]);
                }
            }
        }

        $paginator = $query->paginate($size, ['*'], 'page', $page);

        return [
            'items' => collect($paginator->items())->map(fn ($row) => [
                'user_id' => $row->user_public_id,
                'nickname' => $row->nickname ?? '用户',
                'phone_masked' => $this->maskPhone($row->phone),
                'order_count' => (int) $row->order_count,
                'total_spent' => (int) $row->total_spent,
                'level' => $this->level((int) $row->total_spent),
                'last_order_at' => $row->last_order_at === null ? null : Carbon::parse($row->last_order_at)->toIso8601String(),
            ])->all(),
            'pagination' => ['page' => $paginator->currentPage(), 'page_size' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
        ];
    }

    private function level(int $totalSpent): string
    {
        return match (true) {
            $totalSpent >= 500000 => 'diamond',
            $totalSpent >= 200000 => 'gold',
            $totalSpent >= 50000 => 'silver',
            default => 'normal',
        };
    }

    private function maskPhone(?string $phone): ?string
    {
        if ($phone === null || strlen($phone) < 7) {
            return $phone;
        }

        return substr($phone, 0, 3).'****'.substr($phone, -4);
    }
}
