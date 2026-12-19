<?php

namespace App\Modules\CardKey\Console;

use App\Modules\Order\Models\Order;
use App\Modules\Refund\Services\RefundService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * 卡密无货超时兜底（card-key:expire-stockout-orders）：
 * 超过补货时限仍未发放的订单自动原路退款。
 */
class ExpireStockoutCardKeyOrders
{
    public function __construct(private readonly RefundService $refunds) {}

    public function handle(int $limit = 50, int $hours = 2): int
    {
        $deadline = now()->subHours(max(1, $hours));
        $orders = Order::query()
            ->whereNotNull('card_key_stockout_at')
            ->where('card_key_stockout_at', '<=', $deadline)
            ->where('status', 'pending_fulfillment')
            ->orderBy('id')
            ->limit($limit)
            ->get();
        $count = 0;
        foreach ($orders as $order) {
            try {
                $refund = $this->refunds->createSystemRefund($order, 'card_key_stockout', '卡密库存不足，超过补货时限，系统自动原路退款。');
                if ($refund !== null) {
                    $count++;
                }
            } catch (Throwable $exception) {
                report($exception);
                Log::error('card key stockout refund failed', [
                    'order_no' => $order->order_no,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return $count;
    }
}
