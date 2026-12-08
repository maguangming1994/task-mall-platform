<?php

namespace App\Modules\Yunlaba\Services;

use App\Modules\Notification\Services\NotificationBusinessEventService;
use App\Modules\Yunlaba\Models\YunlabaDelivery;
use Throwable;

/**
 * 云喇叭配送状态变更通知：只负责生成业务通知事件，渠道分发沿用现有通知中心配置。
 */
class YunlabaDeliveryNotifier
{
    private const STATUS_TEXTS = [
        'accepted' => '骑手已接单',
        'arrived' => '骑手已到店',
        'picked_up' => '骑手已取货',
        'delivering' => '配送中',
        'delivered' => '已送达',
        'cancelled' => '配送已取消',
        'exception' => '配送异常',
        'refunded' => '配送已退款',
        'timeout' => '配送超时',
    ];

    public function __construct(private readonly NotificationBusinessEventService $events) {}

    public function statusChanged(YunlabaDelivery $delivery, string $status): void
    {
        $text = self::STATUS_TEXTS[$status] ?? null;
        if ($text === null) {
            return;
        }

        try {
            if ($delivery->express_pickup_order_id !== null) {
                $order = $delivery->expressPickupOrder;
                if ($order === null || $order->user === null) {
                    return;
                }
                $this->events->record($order->user, 'express_delivery_updated', [
                    'order_no' => (string) $order->order_no,
                    'order_id' => (string) $order->public_id,
                    'status_text' => $text,
                    'tracking_text' => $text,
                    'occurred_at' => now()->toIso8601String(),
                ], 'yunlaba:'.$delivery->public_id.':'.$status);

                return;
            }

            $order = $delivery->order;
            if ($order === null || $order->user === null) {
                return;
            }
            $this->events->record($order->user, 'store_delivery_updated', [
                'order_no' => (string) $order->order_no,
                'order_id' => (string) $order->public_id,
                'status_text' => $text,
                'tracking_text' => $text,
                'occurred_at' => now()->toIso8601String(),
            ], 'yunlaba:'.$delivery->public_id.':'.$status);
        } catch (Throwable $exception) {
            // 通知失败不影响配送主链路。
            report($exception);
        }
    }
}
