<?php

namespace App\Modules\Store\Services;

use App\Modules\Order\Models\Order;

class StoreFeeService
{
    /**
     * 计算某门店在指定订单中的餐盒费、打包费、费用优惠与费用退款。
     *
     * @return array{package:int,packing:int,discount:int,refunded:int,net:int}
     */
    public function forOrder(Order $order, int $storeId): array
    {
        $items = $order->items->where('store_id', $storeId);
        if ($items->isEmpty()) {
            return ['package' => 0, 'packing' => 0, 'discount' => 0, 'refunded' => 0, 'net' => 0];
        }

        $orderGoods = (int) $order->items->sum('paid_cash_amount');
        $storeGoods = (int) $items->sum('paid_cash_amount');
        $ratio = $orderGoods > 0
            ? $storeGoods / $orderGoods
            : ($order->items->count() > 0 ? $items->count() / $order->items->count() : 0);

        $package = (int) $items->sum('package_fee_amount');
        if ($package === 0 && (int) $order->package_fee_amount > 0) {
            // 历史订单没有商品级餐盒费，按商品金额占比从订单级餐盒费回填。
            $package = (int) round((int) $order->package_fee_amount * $ratio);
        }
        $packing = (int) $items->sum('packing_fee_amount');
        $storeFeeBase = $package + $packing;

        $orderFeeBase = (int) $order->package_fee_amount + (int) $order->packing_fee_amount;
        $discount = $orderFeeBase > 0
            ? (int) round((int) $order->fee_discount_amount * $storeFeeBase / $orderFeeBase)
            : (int) round((int) $order->fee_discount_amount * $ratio);
        $discount = min($discount, $storeFeeBase);

        $allRefunded = $order->items->isNotEmpty() && $order->items->every(
            fn ($item): bool => (int) $item->quantity > 0 && (int) $item->refunded_quantity >= (int) $item->quantity
        );
        $net = max(0, $storeFeeBase - $discount);

        return [
            'package' => $package,
            'packing' => $packing,
            'discount' => $discount,
            'refunded' => $allRefunded ? $net : 0,
            'net' => $net,
        ];
    }
}
