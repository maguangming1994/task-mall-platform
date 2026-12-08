<?php

namespace App\Modules\Yunlaba\Jobs;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\ExpressPickup\Services\ExpressPickupOrderService;
use App\Modules\Refund\Models\Refund;
use App\Modules\Refund\Services\RefundService;
use App\Modules\Yunlaba\Models\YunlabaDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

/**
 * 云喇叭逆向终止回调（取消/异常/退款/超时）后的资金补偿。
 * 回调事务只负责更新配送单状态，退款放到队列中执行，避免外部退款调用拖慢或回滚回调。
 */
class RefundYunlabaReverseDeliveryJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** 逆向回调状态：需要触发买家退款补偿。 */
    public const REVERSE_STATUSES = [
        YunlabaDelivery::STATUS_CANCELLED,
        YunlabaDelivery::STATUS_EXCEPTION,
        YunlabaDelivery::STATUS_REFUNDED,
        YunlabaDelivery::STATUS_TIMEOUT,
    ];

    public int $tries = 5;

    /** @var array<int, int> */
    public array $backoff = [60, 300, 900, 1800];

    public function __construct(public readonly int $deliveryId) {}

    public function handle(): void
    {
        $delivery = YunlabaDelivery::query()
            ->with(['order.items', 'order.user', 'expressPickupOrder'])
            ->find($this->deliveryId);
        if ($delivery === null || ! in_array($delivery->status, self::REVERSE_STATUSES, true)) {
            return;
        }

        if ($delivery->express_pickup_order_id !== null) {
            if ($delivery->expressPickupOrder !== null) {
                app(ExpressPickupOrderService::class)->refundForYunlabaCallback(
                    $delivery->expressPickupOrder,
                    '云喇叭配送状态：'.$delivery->status,
                );
            }

            return;
        }

        $this->refundStoreOrder($delivery);
    }

    private function refundStoreOrder(YunlabaDelivery $delivery): void
    {
        $order = $delivery->order;
        if ($order === null || $order->user === null || $delivery->store_id === null) {
            return;
        }
        if (in_array($order->status, ['refunded', 'cancelled', 'refund_processing'], true)) {
            return;
        }
        // 已有处理中的售后时不再重复创建退款，避免超额退款。
        $hasActiveRefund = Refund::query()
            ->where('order_id', $order->id)
            ->whereIn('status', ['submitted', 'awaiting_return', 'return_in_transit', 'processing'])
            ->exists();
        if ($hasActiveRefund) {
            return;
        }

        $items = $order->items
            ->where('store_id', $delivery->store_id)
            ->filter(fn ($item): bool => (int) $item->quantity > (int) $item->refunded_quantity)
            ->map(fn ($item): array => [
                'order_item_id' => $item->public_id,
                'quantity' => (int) $item->quantity - (int) $item->refunded_quantity,
            ])
            ->values()
            ->all();
        if ($items === []) {
            return;
        }

        $admin = AdminUser::query()->where('is_service_account', true)->orderBy('id')->first()
            ?? AdminUser::query()->orderBy('id')->first();
        if ($admin === null) {
            throw new RuntimeException('缺少可用于云喇叭自动退款的系统管理员账号。');
        }

        $description = '云喇叭配送已取消，系统自动退款。';
        $refund = app(RefundService::class)->create($order->user, $order, [
            'service_type' => 'refund_only',
            'reason_code' => 'other_negotiated',
            'description' => $description,
            'items' => $items,
        ], 'yunlaba:reverse:'.$delivery->public_id);
        if ($refund->status === 'submitted') {
            app(RefundService::class)->approve($admin, $refund, $description);
        }
    }
}
