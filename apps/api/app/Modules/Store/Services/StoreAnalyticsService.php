<?php

namespace App\Modules\Store\Services;

use App\Modules\Campus\Models\Campus;
use App\Modules\Store\Models\Store;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 校区门店营业统计：按校区聚合门店订单、营业额、配送、会员与待办。
 *
 * 口径：
 * - 营业额 = 已支付订单的门店商品现金实付合计（含包装费等分摊，不含积分抵扣）
 * - 退款单独统计，净营业额 = 营业额 − 退款
 * - 有效订单 = 已支付且未整单取消/退款的订单
 */
class StoreAnalyticsService
{
    private const INVALID_ORDER_STATUSES = ['cancelled', 'refunded'];

    /** @param array<string, mixed> $filters */
    public function overview(Request $request, array $filters): array
    {
        $campusId = $this->resolveCampusId($request, $filters['campus_id'] ?? null);
        [$from, $to] = $this->resolveRange($filters);
        $days = (int) $from->diffInDays($to) + 1;
        $prevTo = $from->subSecond();
        $prevFrom = $prevTo->subDays($days - 1)->startOfDay();

        $storeIds = $this->storeIds($campusId);
        $summary = $this->summary($campusId, $from, $to);
        $previous = $this->summary($campusId, $prevFrom, $prevTo);
        $invalidCount = $this->invalidOrderCount($campusId, $from, $to);

        return [
            'campus' => $this->campus($campusId),
            'range' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'days' => $days,
            ],
            'summary' => [
                'gross_amount' => $summary['gross'],
                'refunded_amount' => $summary['refunded'],
                'net_amount' => max(0, $summary['gross'] - $summary['refunded']),
                'valid_order_count' => $summary['orders'],
                'invalid_order_count' => $invalidCount,
                'avg_order_amount' => $summary['orders'] > 0
                    ? intdiv(max(0, $summary['gross'] - $summary['refunded']), $summary['orders'])
                    : 0,
            ],
            'compare' => [
                'gross_amount' => $this->change($summary['gross'], $previous['gross']),
                'valid_order_count' => $this->change($summary['orders'], $previous['orders']),
                'avg_order_amount' => $this->change(
                    $summary['orders'] > 0 ? intdiv(max(0, $summary['gross'] - $summary['refunded']), $summary['orders']) : 0,
                    $previous['orders'] > 0 ? intdiv(max(0, $previous['gross'] - $previous['refunded']), $previous['orders']) : 0,
                ),
            ],
            'stores' => $this->storeCounts($campusId),
            'orders' => $this->orderCounts($campusId, $from, $to),
            'delivery' => $this->deliveryCounts($storeIds, $from, $to),
            'members' => $this->memberStats($campusId, $storeIds, $from, $to),
            'trend' => $this->trend($campusId, $from, $to),
            'ranking' => $this->ranking($campusId, $from, $to),
            'todos' => $this->todos($campusId, $storeIds),
            'store_rows' => $this->storeRows($campusId, $from, $to, $filters),
        ];
    }

    private function resolveCampusId(Request $request, ?string $publicId): ?int
    {
        $scoped = $request->attributes->get('campus_database_id');
        if (is_int($scoped)) {
            return $scoped;
        }
        $publicId = trim((string) $publicId);
        if ($publicId === '') {
            return null;
        }
        $id = Campus::query()->where('public_id', $publicId)->value('id');
        if ($id === null) {
            throw ValidationException::withMessages(['campus_id' => ['校区不存在。']]);
        }

        return (int) $id;
    }

    /** @param array<string, mixed> $filters @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function resolveRange(array $filters): array
    {
        $now = CarbonImmutable::now();
        $range = (string) ($filters['range'] ?? 'today');

        return match ($range) {
            'yesterday' => [$now->subDay()->startOfDay(), $now->subDay()->endOfDay()],
            '7d' => [$now->subDays(6)->startOfDay(), $now],
            '30d' => [$now->subDays(29)->startOfDay(), $now],
            'custom' => [
                CarbonImmutable::parse((string) ($filters['from'] ?? $now->subDays(6)->toDateString()))->startOfDay(),
                CarbonImmutable::parse((string) ($filters['to'] ?? $now->toDateString()))->endOfDay(),
            ],
            default => [$now->startOfDay(), $now],
        };
    }

    private function campus(?int $campusId): ?array
    {
        if ($campusId === null) {
            return null;
        }
        $campus = Campus::query()->find($campusId, ['id', 'public_id', 'name']);

        return $campus === null ? null : [
            'id' => $campus->public_id,
            'name' => $campus->name,
        ];
    }

    /** @return Collection<int, int> */
    private function storeIds(?int $campusId): Collection
    {
        return Store::query()
            ->withoutGlobalScope('campus_context')
            ->when($campusId !== null, fn ($query) => $query->where('campus_id', $campusId))
            ->pluck('id')
            ->map(fn ($id): int => (int) $id);
    }

    /** @return array{gross: int, refunded: int, orders: int} */
    private function summary(?int $campusId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $row = $this->baseQuery($campusId)
            ->whereNotNull('orders.paid_at')
            ->whereBetween('orders.paid_at', [$from, $to])
            ->whereNotIn('orders.status', self::INVALID_ORDER_STATUSES)
            ->selectRaw('COALESCE(SUM(order_items.paid_cash_amount), 0) AS gross, COALESCE(SUM(order_items.refunded_cash_amount), 0) AS refunded, COUNT(DISTINCT orders.id) AS orders')
            ->first();

        return [
            'gross' => (int) ($row->gross ?? 0),
            'refunded' => (int) ($row->refunded ?? 0),
            'orders' => (int) ($row->orders ?? 0),
        ];
    }

    private function invalidOrderCount(?int $campusId, CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) DB::table('orders')
            ->when($campusId !== null, fn ($query) => $query->where('campus_id', $campusId))
            ->whereIn('status', self::INVALID_ORDER_STATUSES)
            ->whereBetween('created_at', [$from, $to])
            ->whereExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('order_items')
                ->whereColumn('order_items.order_id', 'orders.id')
                ->whereNotNull('order_items.store_id'))
            ->count();
    }

    /** @return array{total: int, active: int, resting: int, pending: int} */
    private function storeCounts(?int $campusId): array
    {
        $row = Store::query()
            ->withoutGlobalScope('campus_context')
            ->when($campusId !== null, fn ($query) => $query->where('campus_id', $campusId))
            ->selectRaw("COUNT(*) AS total, SUM(CASE WHEN status = 'active' AND business_status = 'open' THEN 1 ELSE 0 END) AS active, SUM(CASE WHEN status = 'active' AND business_status = 'resting' THEN 1 ELSE 0 END) AS resting, SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending")
            ->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'active' => (int) ($row->active ?? 0),
            'resting' => (int) ($row->resting ?? 0),
            'pending' => (int) ($row->pending ?? 0),
        ];
    }

    /** @return array{pending_accept: int, pending_delivery: int, completed: int, refunding: int} */
    private function orderCounts(?int $campusId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $base = fn () => DB::table('orders')
            ->when($campusId !== null, fn ($query) => $query->where('campus_id', $campusId))
            ->whereExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('order_items')
                ->whereColumn('order_items.order_id', 'orders.id')
                ->whereNotNull('order_items.store_id'));

        $pendingAccept = (clone $base())->where('status', 'pending_fulfillment')->count();
        $pendingDelivery = (clone $base())->where('status', 'fulfilled')->count();
        $completed = (clone $base())->whereIn('status', ['completed', 'partially_refunded'])
            ->whereBetween('paid_at', [$from, $to])->count();
        $refunding = DB::table('refunds')
            ->join('orders', 'orders.id', '=', 'refunds.order_id')
            ->when($campusId !== null, fn ($query) => $query->where('orders.campus_id', $campusId))
            ->whereIn('refunds.status', ['submitted', 'processing', 'awaiting_return', 'return_in_transit'])
            ->count();

        return [
            'pending_accept' => (int) $pendingAccept,
            'pending_delivery' => (int) $pendingDelivery,
            'completed' => (int) $completed,
            'refunding' => (int) $refunding,
        ];
    }

    /**
     * @param  Collection<int, int>  $storeIds
     * @return array{pending: int, delivering: int, delivered: int, exception: int}
     */
    private function deliveryCounts(Collection $storeIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($storeIds->isEmpty()) {
            return ['pending' => 0, 'delivering' => 0, 'delivered' => 0, 'exception' => 0];
        }
        $base = fn () => DB::table('yunlaba_deliveries')->whereIn('store_id', $storeIds->all());

        return [
            'pending' => (int) (clone $base())->whereIn('status', ['pending', 'awaiting_confirmation'])->count(),
            'delivering' => (int) (clone $base())->whereIn('status', ['accepted', 'delivering', 'arrived', 'picked_up'])->count(),
            'delivered' => (int) (clone $base())->where('status', 'delivered')->whereBetween('updated_at', [$from, $to])->count(),
            'exception' => (int) (clone $base())->whereIn('status', ['exception', 'timeout'])->count(),
        ];
    }

    /**
     * @param  Collection<int, int>  $storeIds
     * @return array{total: int, new_today: int, repurchase_rate: float, consumption_share: float}
     */
    private function memberStats(?int $campusId, Collection $storeIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $total = $storeIds->isEmpty() ? 0 : (int) DB::table('store_members')->whereIn('store_id', $storeIds->all())->count();
        $newToday = $storeIds->isEmpty() ? 0 : (int) DB::table('store_members')
            ->whereIn('store_id', $storeIds->all())
            ->where('joined_at', '>=', CarbonImmutable::now()->startOfDay())
            ->count();

        $perUser = $this->baseQuery($campusId)
            ->whereNotNull('orders.paid_at')
            ->whereBetween('orders.paid_at', [$from, $to])
            ->whereNotIn('orders.status', self::INVALID_ORDER_STATUSES)
            ->groupBy('orders.user_id')
            ->selectRaw('orders.user_id AS user_id, COUNT(DISTINCT orders.id) AS order_count')
            ->get();

        $userCount = $perUser->count();
        $repurchase = $perUser->where('order_count', '>=', 2)->count();

        $memberOrders = $storeIds->isEmpty() ? 0 : (int) $this->baseQuery($campusId)
            ->whereNotNull('orders.paid_at')
            ->whereBetween('orders.paid_at', [$from, $to])
            ->whereNotIn('orders.status', self::INVALID_ORDER_STATUSES)
            ->whereExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('store_members')
                ->whereColumn('store_members.user_id', 'orders.user_id')
                ->whereIn('store_members.store_id', $storeIds->all()))
            ->distinct()
            ->count('orders.id');
        $totalOrders = (int) $this->baseQuery($campusId)
            ->whereNotNull('orders.paid_at')
            ->whereBetween('orders.paid_at', [$from, $to])
            ->whereNotIn('orders.status', self::INVALID_ORDER_STATUSES)
            ->distinct()
            ->count('orders.id');

        return [
            'total' => $total,
            'new_today' => $newToday,
            'repurchase_rate' => $userCount > 0 ? round($repurchase * 100 / $userCount, 1) : 0.0,
            'consumption_share' => $totalOrders > 0 ? round($memberOrders * 100 / $totalOrders, 1) : 0.0,
        ];
    }

    /** @return array<int, array{date: string, gross_amount: int, order_count: int}> */
    private function trend(?int $campusId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->baseQuery($campusId)
            ->whereNotNull('orders.paid_at')
            ->whereBetween('orders.paid_at', [$from, $to])
            ->whereNotIn('orders.status', self::INVALID_ORDER_STATUSES)
            ->groupByRaw('DATE(orders.paid_at)')
            ->selectRaw('DATE(orders.paid_at) AS day, COALESCE(SUM(order_items.paid_cash_amount - order_items.refunded_cash_amount), 0) AS amount, COUNT(DISTINCT orders.id) AS order_count')
            ->get()
            ->keyBy('day');

        $trend = [];
        for ($cursor = $from->startOfDay(); $cursor->lessThanOrEqualTo($to); $cursor = $cursor->addDay()) {
            $key = $cursor->toDateString();
            $row = $rows->get($key);
            $trend[] = [
                'date' => $key,
                'gross_amount' => (int) ($row->amount ?? 0),
                'order_count' => (int) ($row->order_count ?? 0),
            ];
        }

        return $trend;
    }

    /** @return array{revenue: array<int, array<string, mixed>>, orders: array<int, array<string, mixed>>} */
    private function ranking(?int $campusId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->baseQuery($campusId)
            ->whereNotNull('orders.paid_at')
            ->whereBetween('orders.paid_at', [$from, $to])
            ->whereNotIn('orders.status', self::INVALID_ORDER_STATUSES)
            ->groupBy('order_items.store_id', 'order_items.store_name')
            ->selectRaw('order_items.store_id AS store_id, MAX(order_items.store_name) AS store_name, COALESCE(SUM(order_items.paid_cash_amount - order_items.refunded_cash_amount), 0) AS amount, COUNT(DISTINCT orders.id) AS order_count')
            ->get();

        $stores = Store::query()
            ->withoutGlobalScope('campus_context')
            ->whereIn('id', $rows->pluck('store_id')->all())
            ->get(['id', 'public_id', 'name', 'logo_url'])
            ->keyBy('id');

        $present = fn (Collection $items): array => $items->map(function ($row) use ($stores): array {
            $store = $stores->get((int) $row->store_id);

            return [
                'store_id' => $store?->public_id,
                'name' => $store?->name ?? $row->store_name,
                'logo_url' => $store?->logo_url,
                'gross_amount' => (int) $row->amount,
                'order_count' => (int) $row->order_count,
            ];
        })->values()->all();

        return [
            'revenue' => $present($rows->sortByDesc('amount')->take(10)),
            'orders' => $present($rows->sortByDesc('order_count')->take(10)),
        ];
    }

    /** @param Collection<int, int> $storeIds @return array{store_review: int, refunds: int, delivery_exceptions: int, settlements: int} */
    private function todos(?int $campusId, Collection $storeIds): array
    {
        $refunds = (int) DB::table('refunds')
            ->join('orders', 'orders.id', '=', 'refunds.order_id')
            ->when($campusId !== null, fn ($query) => $query->where('orders.campus_id', $campusId))
            ->whereIn('refunds.status', ['submitted', 'processing', 'awaiting_return', 'return_in_transit'])
            ->count();

        return [
            'store_review' => (int) Store::query()
                ->withoutGlobalScope('campus_context')
                ->when($campusId !== null, fn ($query) => $query->where('campus_id', $campusId))
                ->where('status', 'pending')
                ->count(),
            'refunds' => $refunds,
            'delivery_exceptions' => $storeIds->isEmpty() ? 0 : (int) DB::table('yunlaba_deliveries')
                ->whereIn('store_id', $storeIds->all())
                ->whereIn('status', ['exception', 'timeout'])
                ->count(),
            'settlements' => (int) DB::table('store_settlements')
                ->when($campusId !== null, fn ($query) => $query->where('campus_id', $campusId))
                ->where('status', 'pending')
                ->count(),
        ];
    }

    /** @param array<string, mixed> $filters */
    private function storeRows(?int $campusId, CarbonImmutable $from, CarbonImmutable $to, array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $size = min(100, max(1, (int) ($filters['page_size'] ?? 10)));
        $sort = (string) ($filters['sort'] ?? 'revenue');

        $stores = Store::query()
            ->withoutGlobalScope('campus_context')
            ->when($campusId !== null, fn ($query) => $query->where('campus_id', $campusId))
            ->get(['id', 'public_id', 'name', 'logo_url', 'status', 'business_status']);

        $ids = $stores->pluck('id')->map(fn ($id): int => (int) $id);
        $stats = $ids->isEmpty() ? collect() : $this->baseQuery($campusId)
            ->whereIn('order_items.store_id', $ids->all())
            ->whereNotNull('orders.paid_at')
            ->whereBetween('orders.paid_at', [$from, $to])
            ->whereNotIn('orders.status', self::INVALID_ORDER_STATUSES)
            ->groupBy('order_items.store_id')
            ->selectRaw('order_items.store_id AS store_id, COALESCE(SUM(order_items.paid_cash_amount), 0) AS gross, COALESCE(SUM(order_items.refunded_cash_amount), 0) AS refunded, COUNT(DISTINCT orders.id) AS order_count')
            ->get()
            ->keyBy('store_id');

        $memberCounts = $ids->isEmpty() ? collect() : DB::table('store_members')
            ->whereIn('store_id', $ids->all())
            ->groupBy('store_id')
            ->selectRaw('store_id, COUNT(*) AS total')
            ->pluck('total', 'store_id');

        $rows = $stores->map(function (Store $store) use ($stats, $memberCounts): array {
            $stat = $stats->get($store->id);
            $gross = (int) ($stat->gross ?? 0);
            $refunded = (int) ($stat->refunded ?? 0);
            $orders = (int) ($stat->order_count ?? 0);

            return [
                'store_id' => $store->public_id,
                'name' => $store->name,
                'logo_url' => $store->logo_url,
                'status' => $store->status,
                'business_status' => $store->business_status,
                'order_count' => $orders,
                'gross_amount' => $gross,
                'refunded_amount' => $refunded,
                'net_amount' => max(0, $gross - $refunded),
                'avg_order_amount' => $orders > 0 ? intdiv(max(0, $gross - $refunded), $orders) : 0,
                'member_count' => (int) ($memberCounts[$store->id] ?? 0),
            ];
        });

        $rows = $sort === 'orders'
            ? $rows->sortByDesc('order_count')
            : $rows->sortByDesc('gross_amount');
        $rows = $rows->values();
        $total = $rows->count();

        return [
            'items' => $rows->slice(($page - 1) * $size, $size)->values()->all(),
            'pagination' => [
                'page' => $page,
                'page_size' => $size,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $size)),
            ],
        ];
    }

    private function baseQuery(?int $campusId)
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereNotNull('order_items.store_id')
            ->when($campusId !== null, fn ($query) => $query->where('orders.campus_id', $campusId));
    }

    private function change(int $current, int $previous): float
    {
        if ($previous === 0) {
            return $current === 0 ? 0.0 : 100.0;
        }

        return round(($current - $previous) * 100 / $previous, 1);
    }
}
