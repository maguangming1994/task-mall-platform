<?php

namespace App\Modules\Order\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Order\Models\Order;
use App\Modules\Payment\Services\OrderPaymentReleaseService;
use App\Modules\Refund\Models\Refund;
use App\Modules\Refund\Services\RefundService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminOrderCancellationService
{
    public function __construct(
        private readonly OrderPaymentReleaseService $release,
        private readonly RefundService $refunds,
    ) {}

    /**
     * 后台取消订单：待付款订单释放库存/积分/优惠；待发货订单自动发起并审核通过整单退款。
     */
    public function cancel(AdminUser $admin, Order $order, string $reason): Order
    {
        $idempotencyKey = 'admin-cancel:'.$order->public_id;

        [$result, $refund] = DB::transaction(function () use ($order, $reason, $idempotencyKey): array {
            $locked = Order::query()->with('items')->lockForUpdate()->findOrFail($order->id);

            if (Refund::query()->where('idempotency_key_hash', hash('sha256', $idempotencyKey))->exists()) {
                return [$locked->fresh(), null];
            }
            if ($locked->status === 'cancelled') {
                return [$locked, null];
            }
            if ($locked->status === 'pending_payment') {
                return [$this->release->close($locked, 'admin_cancelled', $reason), null];
            }
            if ($locked->status !== 'pending_fulfillment' || $locked->shipped_at !== null) {
                throw ValidationException::withMessages(['order' => '仅待付款或待发货订单可由后台取消。']);
            }
            if ($this->hasActiveAfterSale($locked)) {
                throw ValidationException::withMessages(['order' => '订单存在处理中的售后，请先在售后处理中跟进。']);
            }

            $items = $locked->items
                ->filter(fn ($item): bool => (int) $item->quantity > (int) $item->refunded_quantity)
                ->map(fn ($item): array => ['order_item_id' => $item->public_id, 'quantity' => (int) $item->quantity - (int) $item->refunded_quantity])
                ->values()
                ->all();
            if ($items === []) {
                throw ValidationException::withMessages(['order' => '订单已无可退款商品。']);
            }

            $refund = $this->refunds->create($locked->user, $locked, [
                'service_type' => 'refund_only',
                'reason_code' => 'other_negotiated',
                'description' => $reason,
                'items' => $items,
            ], $idempotencyKey);

            // 退款过程中禁止继续发货，待退款完成后订单会变为已退款。
            $locked->update(['status' => 'refund_processing']);
            DB::table('order_status_changes')->insert([
                'order_id' => $locked->id,
                'from_status' => 'pending_fulfillment',
                'to_status' => 'refund_processing',
                'event' => 'admin_cancelled',
                'reason' => $reason,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [$locked->fresh(), $refund];
        });

        if ($refund !== null) {
            $this->refunds->approve($admin, $refund, '管理员取消订单，系统自动全额退款。');
        }

        return $result->fresh(['items']);
    }

    private function hasActiveAfterSale(Order $order): bool
    {
        $hasActiveRefund = DB::table('refunds')
            ->where('order_id', $order->id)
            ->whereIn('status', ['submitted', 'awaiting_return', 'return_in_transit', 'processing', 'succeeded'])
            ->exists();
        if ($hasActiveRefund) {
            return true;
        }

        return DB::table('exchanges')
            ->whereIn('order_item_id', $order->items->pluck('id'))
            ->whereNotIn('status', ['rejected', 'closed', 'cancelled'])
            ->exists();
    }
}
