<?php

namespace App\Modules\Store\Services;

use App\Modules\Order\Models\Order;
use App\Modules\Yunlaba\Models\YunlabaDelivery;

/**
 * 门店订单履约阶段：面向门店与后台展示「支付即出餐 → 配送中 → 已送达」过程。
 * 订单主状态仍沿用 orders.status，配送过程由云喇叭配送单状态推导。
 */
class StoreOrderStatusService
{
    private const DELIVERY_LABELS = [
        YunlabaDelivery::STATUS_AWAITING_CONFIRMATION => '待确认',
        YunlabaDelivery::STATUS_PENDING => '待推送',
        YunlabaDelivery::STATUS_ACCEPTED => '骑手已接单',
        YunlabaDelivery::STATUS_ARRIVED => '骑手已到店',
        YunlabaDelivery::STATUS_PICKED_UP => '骑手已取货',
        YunlabaDelivery::STATUS_DELIVERING => '配送中',
        YunlabaDelivery::STATUS_DELIVERED => '已送达',
        YunlabaDelivery::STATUS_CANCELLED => '配送已取消',
        YunlabaDelivery::STATUS_EXCEPTION => '配送异常',
        YunlabaDelivery::STATUS_REFUNDED => '配送已退款',
        YunlabaDelivery::STATUS_TIMEOUT => '配送超时',
    ];

    /** @return array<string, mixed> */
    public function present(Order $order, ?int $storeId = null): array
    {
        $delivery = $this->latestDelivery($order, $storeId);
        [$code, $label] = $this->stage($order, $delivery);

        return [
            'status_label' => $label,
            'fulfillment_stage' => ['code' => $code, 'label' => $label],
            'delivery' => $delivery === null ? null : [
                'id' => $delivery->public_id,
                'status' => $delivery->status,
                'status_label' => self::DELIVERY_LABELS[$delivery->status] ?? $delivery->status,
                'rider_name' => $delivery->rider_name,
                'rider_phone' => $delivery->rider_phone,
                'last_event_at' => $delivery->last_event_at?->toIso8601String(),
            ],
        ];
    }

    private function latestDelivery(Order $order, ?int $storeId): ?YunlabaDelivery
    {
        $deliveries = $order->relationLoaded('yunlabaDeliveries')
            ? $order->getRelation('yunlabaDeliveries')
            : $order->yunlabaDeliveries()->get();

        if ($storeId !== null) {
            $deliveries = $deliveries->where('store_id', $storeId);
        }

        return $deliveries
            ->sortByDesc(fn (YunlabaDelivery $delivery): int => $delivery->last_event_at?->getTimestamp()
                ?? $delivery->updated_at?->getTimestamp()
                ?? 0)
            ->first();
    }

    /** @return array{0: string, 1: string} */
    private function stage(Order $order, ?YunlabaDelivery $delivery): array
    {
        // 支付后门店即视为出餐，之后由云喇叭配送进度推进订单展示阶段。
        // fulfilled 表示订单项已交给骑手（发货），配送中仍需按配送单状态展示。
        if ($delivery !== null && in_array($order->status, ['pending_fulfillment', 'partially_refunded', 'fulfilled'], true)) {
            return match ($delivery->status) {
                YunlabaDelivery::STATUS_ACCEPTED => ['accepted', '骑手已接单'],
                YunlabaDelivery::STATUS_ARRIVED => ['arrived', '骑手已到店'],
                YunlabaDelivery::STATUS_PICKED_UP => ['picked_up', '骑手已取货'],
                YunlabaDelivery::STATUS_DELIVERING => ['delivering', '配送中'],
                YunlabaDelivery::STATUS_DELIVERED => ['delivered', '已送达'],
                YunlabaDelivery::STATUS_CANCELLED => ['delivery_cancelled', '配送已取消'],
                YunlabaDelivery::STATUS_EXCEPTION => ['delivery_exception', '配送异常'],
                YunlabaDelivery::STATUS_REFUNDED => ['delivery_refunded', '配送已退款'],
                YunlabaDelivery::STATUS_TIMEOUT => ['delivery_timeout', '配送超时'],
                default => ['ready', '已出餐'],
            };
        }

        return match ($order->status) {
            'pending_payment' => ['pending_payment', '待支付'],
            'cancelled' => ['cancelled', '已取消'],
            'refunded' => ['refunded', '已退款'],
            'partially_refunded' => ['partially_refunded', '部分退款'],
            'completed' => ['completed', '已完成'],
            'fulfilled' => $order->store_fulfillment_mode === 'pickup'
                ? ['picked_up', '已取餐']
                : ['delivered', '已送达'],
            default => $this->paidStage($order),
        };
    }

    /** @return array{0: string, 1: string} */
    private function paidStage(Order $order): array
    {
        if ($order->paid_at === null) {
            return ['pending', '待处理'];
        }
        if ($order->store_fulfillment_mode === null) {
            // 混合订单没有门店配送/自提模式，沿用通用履约话术。
            return ['pending', '待履约'];
        }
        if ($order->store_fulfillment_mode === 'pickup') {
            return $order->pickup_verified_at !== null
                ? ['picked_up', '已取餐']
                : ['ready', '待取餐'];
        }

        return ['ready', '已出餐'];
    }
}
