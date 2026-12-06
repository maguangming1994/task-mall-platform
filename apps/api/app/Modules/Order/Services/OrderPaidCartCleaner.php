<?php

namespace App\Modules\Order\Services;

use App\Modules\Cart\Models\Cart;
use App\Modules\Cart\Models\CartItem;
use App\Modules\Order\Models\Order;

/**
 * 订单支付成功后，从购物车扣减本次购买的数量；数量扣完则移除该购物车项。
 * 仅依赖下单时记录的商品/SKU 与购买方式，用于兼容从购物车和直接下单两种入口。
 */
class OrderPaidCartCleaner
{
    public function clearForOrder(Order $order): void
    {
        $cart = Cart::query()->where('user_id', $order->user_id)->first();
        if ($cart === null) {
            return;
        }

        foreach ($order->items()->get() as $item) {
            $query = CartItem::query()->where('cart_id', $cart->id);
            if ($item->store_sku_id !== null) {
                $query->where('store_sku_id', $item->store_sku_id)->where('purchase_mode', 'cash');
            } elseif ($item->product_sku_id !== null) {
                $query->where('product_sku_id', $item->product_sku_id)
                    ->whereNull('store_sku_id')
                    ->where('purchase_mode', $item->purchase_mode);
            } else {
                continue;
            }

            $cartItem = $query->get()->first(fn (CartItem $candidate): bool => $this->sameOptions(
                $candidate->options_snapshot ?? [],
                $item->options_snapshot ?? [],
            )) ?? $query->first();
            if ($cartItem === null) {
                continue;
            }

            $remaining = (int) $cartItem->quantity - (int) $item->quantity;
            if ($remaining > 0) {
                $cartItem->update(['quantity' => $remaining]);
            } else {
                $cartItem->delete();
            }
        }
    }

    /**
     * 同一门店 SKU 可能保存多个选项组合，扣减时必须匹配本次下单的属性/加料快照。
     *
     * @param  array<int,array<string,mixed>>  $left
     * @param  array<int,array<string,mixed>>  $right
     */
    private function sameOptions(array $left, array $right): bool
    {
        return $this->canonicalOptions($left) === $this->canonicalOptions($right);
    }

    /** @param array<int,array<string,mixed>> $snapshot */
    private function canonicalOptions(array $snapshot): string
    {
        return collect($snapshot)
            ->map(fn (array $row): array => [(string) ($row['type'] ?? ''), (string) ($row['group_name'] ?? ''), (string) ($row['option'] ?? '')])
            ->sortBy(fn (array $row): string => implode('|', $row))
            ->values()
            ->toJson(JSON_UNESCAPED_UNICODE);
    }
}
