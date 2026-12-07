<?php

namespace App\Modules\Store\Services;

use App\Modules\Campus\Models\Campus;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreSettlement;
use App\Modules\Store\Models\StoreSettlementItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StoreSettlementService
{
    public function __construct(
        private readonly StoreCampusService $campuses,
        private readonly StoreFeeService $fees,
    ) {}

    /** @return array<string, mixed> */
    public function unbilled(Store $store, ?int $campusId = null): array
    {
        $campusId ??= $store->campus_id === null ? null : (int) $store->campus_id;
        $items = $this->pendingItems($store, $campusId, null, null);
        $totals = $this->totals($items, (int) $store->commission_rate_bps, (int) $store->id);

        return [
            'item_count' => $items->count(),
            'goods_amount' => $totals['goods'],
            'package_fee_amount' => $totals['package'],
            'packing_fee_amount' => $totals['packing'],
            'fee_discount_amount' => $totals['discount'],
            'fee_refunded_amount' => $totals['fee_refunded'],
            'gross_amount' => $totals['gross'],
            'refunded_amount' => $totals['refunded'],
            'commission_amount' => $totals['commission'],
            'distribution_amount' => $totals['distribution'],
            'net_amount' => $totals['net'],
        ];
    }

    /** @return array<string, mixed> */
    public function preview(Store $store, string $periodStart, string $periodEnd, ?int $campusId = null): array
    {
        $this->assertPeriod($periodStart, $periodEnd);
        $campusId ??= $store->campus_id === null ? null : (int) $store->campus_id;
        $items = $this->pendingItems($store, $campusId, $periodStart, $periodEnd);
        $totals = $this->totals($items, (int) $store->commission_rate_bps, (int) $store->id);
        $campus = $campusId === null ? null : Campus::query()->find($campusId);

        return [
            'store_id' => $store->public_id,
            'campus_id' => $campus?->public_id,
            'campus_name' => $campus?->name,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'commission_rate_bps' => (int) $store->commission_rate_bps,
            'item_count' => $items->count(),
            'goods_amount' => $totals['goods'],
            'package_fee_amount' => $totals['package'],
            'packing_fee_amount' => $totals['packing'],
            'fee_discount_amount' => $totals['discount'],
            'fee_refunded_amount' => $totals['fee_refunded'],
            'gross_amount' => $totals['gross'],
            'refunded_amount' => $totals['refunded'],
            'commission_amount' => $totals['commission'],
            'distribution_amount' => $totals['distribution'],
            'net_amount' => $totals['net'],
        ];
    }

    public function create(Store $store, string $periodStart, string $periodEnd, int $adminId, ?string $remark = null, ?int $campusId = null): StoreSettlement
    {
        $this->assertPeriod($periodStart, $periodEnd);
        $campusId ??= $store->campus_id === null ? null : (int) $store->campus_id;

        return DB::transaction(function () use ($store, $periodStart, $periodEnd, $adminId, $remark, $campusId): StoreSettlement {
            $overlap = StoreSettlement::query()
                ->where('store_id', $store->id)
                ->where('campus_id', $campusId)
                ->where('status', '!=', 'void')
                ->whereDate('period_start', '<=', $periodEnd)
                ->whereDate('period_end', '>=', $periodStart)
                ->lockForUpdate()
                ->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['period' => ['该门店在此校区的结算周期内已有批次，请调整结算周期或切换校区。']]);
            }
            $items = $this->pendingItems($store, $campusId, $periodStart, $periodEnd, true);
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['period' => ['所选周期内该校区没有待结算的门店订单。']]);
            }
            $totals = $this->totals($items, (int) $store->commission_rate_bps, (int) $store->id);
            $settlement = StoreSettlement::query()->create([
                'store_id' => $store->id,
                'campus_id' => $campusId,
                'batch_no' => 'ST'.now()->format('YmdHis').strtoupper(Str::random(5)),
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'gross_amount' => $totals['gross'],
                'refunded_amount' => $totals['refunded'],
                'package_fee_amount' => $totals['package'],
                'packing_fee_amount' => $totals['packing'],
                'fee_discount_amount' => $totals['discount'],
                'fee_refunded_amount' => $totals['fee_refunded'],
                'commission_amount' => $totals['commission'],
                'distribution_amount' => $totals['distribution'],
                'net_amount' => $totals['net'],
                'item_count' => $items->count(),
                'status' => 'pending',
                'remark' => $remark,
                'created_by_admin_id' => $adminId,
            ]);
            $feeRows = $this->itemFeeRows($items, $store);
            foreach ($items as $item) {
                $fee = $feeRows[$item->id] ?? ['package' => 0, 'packing' => 0, 'discount' => 0, 'refunded' => 0];
                $goodsNet = max(0, (int) $item->paid_cash_amount - (int) $item->refunded_cash_amount);
                $commissionAmount = (int) round($goodsNet * (int) $store->commission_rate_bps / 10000);
                $distributionAmount = $this->distributionAmount($item);
                $feeNet = max(0, $fee['package'] + $fee['packing'] - $fee['discount'] - $fee['refunded']);
                StoreSettlementItem::query()->create([
                    'store_settlement_id' => $settlement->id,
                    'order_item_id' => $item->id,
                    'order_id' => $item->order_id,
                    'gross_amount' => (int) $item->paid_cash_amount + $fee['package'] + $fee['packing'],
                    'refunded_amount' => (int) $item->refunded_cash_amount + $fee['refunded'],
                    'package_fee_amount' => $fee['package'],
                    'packing_fee_amount' => $fee['packing'],
                    'fee_discount_amount' => $fee['discount'],
                    'fee_refunded_amount' => $fee['refunded'],
                    'commission_amount' => $commissionAmount,
                    'distribution_amount' => $distributionAmount,
                    'net_amount' => max(0, $goodsNet - $commissionAmount - $distributionAmount) + $feeNet,
                ]);
            }

            return $settlement->fresh(['store']);
        });
    }

    public function confirm(StoreSettlement $settlement): StoreSettlement
    {
        return DB::transaction(function () use ($settlement): StoreSettlement {
            $locked = StoreSettlement::query()->lockForUpdate()->findOrFail($settlement->id);
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['settlement' => ['只有待确认的结算批次可以确认。']]);
            }
            $locked->update(['status' => 'confirmed', 'confirmed_at' => now()]);

            return $locked->fresh(['store']);
        });
    }

    public function markPaid(StoreSettlement $settlement): StoreSettlement
    {
        return DB::transaction(function () use ($settlement): StoreSettlement {
            $locked = StoreSettlement::query()->lockForUpdate()->findOrFail($settlement->id);
            if ($locked->status !== 'confirmed') {
                throw ValidationException::withMessages(['settlement' => ['请先确认结算批次，再标记打款完成。']]);
            }
            $locked->update(['status' => 'paid', 'paid_at' => now()]);

            return $locked->fresh(['store']);
        });
    }

    /** @return array<string, mixed> */
    public function present(StoreSettlement $settlement, bool $withItems = false): array
    {
        $settlement->loadMissing(['store', 'campus']);
        $data = [
            'id' => $settlement->public_id,
            'batch_no' => $settlement->batch_no,
            'store' => $settlement->store === null ? null : ['id' => $settlement->store->public_id, 'name' => $settlement->store->name],
            'campus_id' => $settlement->campus?->public_id,
            'campus_name' => $settlement->campus?->name,
            'period_start' => $settlement->period_start?->toDateString(),
            'period_end' => $settlement->period_end?->toDateString(),
            'goods_amount' => (int) $settlement->gross_amount - (int) $settlement->package_fee_amount - (int) $settlement->packing_fee_amount,
            'package_fee_amount' => (int) $settlement->package_fee_amount,
            'packing_fee_amount' => (int) $settlement->packing_fee_amount,
            'fee_discount_amount' => (int) $settlement->fee_discount_amount,
            'fee_refunded_amount' => (int) $settlement->fee_refunded_amount,
            'gross_amount' => (int) $settlement->gross_amount,
            'refunded_amount' => (int) $settlement->refunded_amount,
            'commission_amount' => (int) $settlement->commission_amount,
            'distribution_amount' => (int) $settlement->distribution_amount,
            'net_amount' => (int) $settlement->net_amount,
            'item_count' => (int) $settlement->item_count,
            'status' => $settlement->status,
            'remark' => $settlement->remark,
            'confirmed_at' => $settlement->confirmed_at?->toIso8601String(),
            'paid_at' => $settlement->paid_at?->toIso8601String(),
            'payment_reminded_at' => $settlement->payment_reminded_at?->toIso8601String(),
            'created_at' => $settlement->created_at?->toIso8601String(),
        ];
        if ($withItems) {
            $items = $settlement->items()->get();
            $orderItems = OrderItem::query()
                ->whereIn('id', $items->pluck('order_item_id')->all())
                ->get(['id', 'product_name', 'sku_name', 'quantity'])
                ->keyBy('id');
            $orderNumbers = Order::query()
                ->withoutGlobalScope('campus_context')
                ->whereIn('id', $items->pluck('order_id')->unique()->all())
                ->pluck('order_no', 'id');
            $data['items'] = $items->map(fn (StoreSettlementItem $item): array => [
                'id' => $item->id,
                'order_item_id' => $item->order_item_id,
                'order_id' => $item->order_id,
                'order_no' => $orderNumbers->get($item->order_id),
                'product_name' => $orderItems->get($item->order_item_id)?->product_name,
                'sku_name' => $orderItems->get($item->order_item_id)?->sku_name,
                'quantity' => (int) ($orderItems->get($item->order_item_id)?->quantity ?? 0),
                'goods_amount' => (int) $item->gross_amount - (int) $item->package_fee_amount - (int) $item->packing_fee_amount,
                'package_fee_amount' => (int) $item->package_fee_amount,
                'packing_fee_amount' => (int) $item->packing_fee_amount,
                'fee_discount_amount' => (int) $item->fee_discount_amount,
                'fee_refunded_amount' => (int) $item->fee_refunded_amount,
                'gross_amount' => (int) $item->gross_amount,
                'refunded_amount' => (int) $item->refunded_amount,
                'commission_amount' => (int) $item->commission_amount,
                'distribution_amount' => (int) $item->distribution_amount,
                'net_amount' => (int) $item->net_amount,
            ])->all();
        }

        return $data;
    }

    /** @return Collection<int, OrderItem> */
    private function pendingItems(Store $store, ?int $campusId, ?string $start, ?string $end, bool $lock = false): Collection
    {
        $settled = DB::table('store_settlement_items')->select('order_item_id');

        return OrderItem::query()
            ->where('store_id', $store->id)
            ->whereNull('cbk_settled_at')
            ->whereNotIn('id', $settled)
            ->whereHas('order', function ($query) use ($store, $campusId, $start, $end): void {
                $query->withoutGlobalScope('campus_context')
                    ->when($campusId !== null, fn ($inner) => $this->campuses->applyOrderCampus($inner, $store, $campusId))
                    ->whereNotNull('paid_at')
                    ->whereNotNull('completed_at')
                    ->where('status', '!=', 'cancelled')
                    ->when($start !== null && $end !== null, fn ($inner) => $inner->whereBetween('completed_at', [$start.' 00:00:00', $end.' 23:59:59']));
            })
            ->with('distributionCommissions')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get();
    }

    /** @return Collection<int, Order> */
    private function ordersFor(Collection $items): Collection
    {
        $orderIds = $items->pluck('order_id')->unique()->values();
        if ($orderIds->isEmpty()) {
            return collect();
        }

        return Order::query()
            ->withoutGlobalScope('campus_context')
            ->whereIn('id', $orderIds->all())
            ->with(['items' => fn ($query) => $query->select([
                'id', 'order_id', 'store_id', 'quantity', 'refunded_quantity',
                'paid_cash_amount', 'refunded_cash_amount', 'packing_fee_amount', 'package_fee_amount',
            ])])
            ->get(['id', 'package_fee_amount', 'packing_fee_amount', 'fee_discount_amount']);
    }

    /**
     * @return array{goods:int,package:int,packing:int,discount:int,fee_refunded:int,gross:int,refunded:int,commission:int,distribution:int,net:int}
     */
    private function totals(Collection $items, int $rateBps, int $storeId): array
    {
        $goods = (int) $items->sum(fn (OrderItem $item) => (int) $item->paid_cash_amount);
        $goodsRefunded = (int) $items->sum(fn (OrderItem $item) => (int) $item->refunded_cash_amount);
        $package = 0;
        $packing = 0;
        $discount = 0;
        $feeRefunded = 0;
        foreach ($this->ordersFor($items) as $order) {
            $fee = $this->fees->forOrder($order, $storeId);
            $package += $fee['package'];
            $packing += $fee['packing'];
            $discount += $fee['discount'];
            $feeRefunded += $fee['refunded'];
        }

        $goodsNet = max(0, $goods - $goodsRefunded);
        $commission = (int) round($goodsNet * $rateBps / 10000);
        $distribution = (int) $items->sum(fn (OrderItem $item) => $this->distributionAmount($item));
        $feeNet = max(0, $package + $packing - $discount);

        return [
            'goods' => $goods,
            'package' => $package,
            'packing' => $packing,
            'discount' => $discount,
            'fee_refunded' => $feeRefunded,
            'gross' => $goods + $package + $packing,
            'refunded' => $goodsRefunded + $feeRefunded,
            'commission' => $commission,
            'distribution' => $distribution,
            'net' => max(0, $goodsNet - $commission - $distribution) + max(0, $feeNet - $feeRefunded),
        ];
    }

    /**
     * 将订单级餐盒费、费用优惠与费用退款分摊到每个待结算商品。
     *
     * @return array<int, array{package:int,packing:int,discount:int,refunded:int}>
     */
    private function itemFeeRows(Collection $items, Store $store): array
    {
        $rows = [];
        $orders = $this->ordersFor($items)->keyBy('id');
        foreach ($items->groupBy('order_id') as $orderId => $orderItems) {
            $order = $orders->get((int) $orderId);
            if ($order === null) {
                continue;
            }
            $fee = $this->fees->forOrder($order, (int) $store->id);
            $weights = [];
            foreach ($orderItems as $item) {
                $weights[$item->id] = max(1, (int) $item->paid_cash_amount);
            }
            $packageShares = $this->allocate($fee['package'], $weights);
            $discountShares = $this->allocate($fee['discount'], $weights);
            $refundShares = $this->allocate($fee['refunded'], $weights);
            foreach ($orderItems as $item) {
                $rows[$item->id] = [
                    'package' => $packageShares[$item->id] ?? 0,
                    'packing' => (int) $item->packing_fee_amount,
                    'discount' => $discountShares[$item->id] ?? 0,
                    'refunded' => $refundShares[$item->id] ?? 0,
                ];
            }
        }

        return $rows;
    }

    /** @param array<int, int> $weights @return array<int, int> */
    private function allocate(int $amount, array $weights): array
    {
        $amount = max(0, $amount);
        $result = array_fill_keys(array_keys($weights), 0);
        $total = array_sum($weights);
        if ($weights === []) {
            return $result;
        }
        if ($total <= 0) {
            $result[array_key_first($weights)] = $amount;

            return $result;
        }
        $remaining = $amount;
        $keys = array_keys($weights);
        $last = end($keys);
        foreach ($weights as $key => $weight) {
            if ($key === $last) {
                $result[$key] = $remaining;
                break;
            }
            $share = (int) floor($amount * $weight / $total);
            $result[$key] = $share;
            $remaining -= $share;
        }

        return $result;
    }

    private function distributionAmount(OrderItem $item): int
    {
        return (int) $item->distributionCommissions->sum(
            fn ($commission): int => max(0, (int) $commission->commission_amount - (int) $commission->reversal_amount),
        );
    }

    private function assertPeriod(string $start, string $end): void
    {
        if ($start === '' || $end === '' || strtotime($start) === false || strtotime($end) === false) {
            throw ValidationException::withMessages(['period' => ['请选择有效的结算周期。']]);
        }
        if ($start > $end) {
            throw ValidationException::withMessages(['period' => ['结算开始日期不能晚于结束日期。']]);
        }
    }
}
