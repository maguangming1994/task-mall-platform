<?php

namespace App\Modules\ExpressPickup\Services;

use App\Modules\ExpressPickup\Models\ExpressPickupOrder;
use App\Modules\Payment\Models\Payment;
use App\Modules\Payment\Services\PaymentGatewayManager;
use App\Modules\Refund\Models\Refund;
use App\Modules\Saobei\Services\SaobeiSplitPlanService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * 快递代取退款：钱包订单沿用钱包入账，微信/扫呗订单走对应渠道退款。
 *
 * 代取单不在 refunds 表中建行（该表 order_id 非空且指向商城订单），
 * 退款单号与状态直接记录在 express_pickup_orders 上。
 */
class ExpressPickupRefundService
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly SaobeiSplitPlanService $saobeiSplits,
    ) {}

    /**
     * 事务内调用：只登记退款单号与待提交状态，不发外部请求。
     */
    public function prepareProviderRefundLocked(ExpressPickupOrder $order): void
    {
        if ($order->refund_no !== null) {
            return;
        }
        $order->forceFill([
            'refund_no' => 'EPR'.$order->order_no,
            'refund_status' => ExpressPickupOrder::REFUND_STATUS_PENDING,
            'refund_requested_at' => now(),
        ])->save();
    }

    /**
     * 事务提交后调用：把待提交的渠道退款提交给渠道。
     */
    public function dispatch(ExpressPickupOrder $order): void
    {
        $order = $order->fresh();
        if ($order === null || ! in_array($order->payment_method, ['wechat', 'saobei'], true) || $order->refunded_at !== null) {
            return;
        }
        if (! in_array($order->refund_status, [ExpressPickupOrder::REFUND_STATUS_PENDING, ExpressPickupOrder::REFUND_STATUS_FAILED], true)) {
            return;
        }
        $payment = $this->succeededPayment($order);
        if ($payment === null) {
            $this->markFailed($order, '没有找到该代取单已成功的渠道支付单。');

            return;
        }

        try {
            $refund = $this->transientRefund($order, $payment);
            $this->saobeiSplits->reverseForRefund($payment, (int) $refund->refund_external_amount);
            $result = $this->gateways->for($payment->channel)->refund($payment, $refund);
            $this->applyResult($order, $result);
        } catch (Throwable $exception) {
            $this->markFailed($order, $exception->getMessage());
        }
    }

    public function sync(ExpressPickupOrder $order): void
    {
        if ($order->refund_no === null || $order->refunded_at !== null) {
            return;
        }
        try {
            $payment = $this->succeededPayment($order);
            $result = $this->gateways->for($payment?->channel ?? $order->payment_method)->queryRefund($this->transientRefund($order, $payment));
            $this->applyResult($order, $result);
        } catch (Throwable $exception) {
            Log::warning('快递代取渠道退款查询失败', [
                'order' => $order->public_id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    public function syncPending(int $limit = 100): int
    {
        $count = 0;
        ExpressPickupOrder::query()
            ->whereIn('payment_method', ['wechat', 'saobei'])
            ->whereNotNull('refund_no')
            ->whereIn('refund_status', [ExpressPickupOrder::REFUND_STATUS_PENDING, ExpressPickupOrder::REFUND_STATUS_PROCESSING])
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->each(function (ExpressPickupOrder $order) use (&$count): void {
                try {
                    $this->sync($order);
                    $count++;
                } catch (Throwable $exception) {
                    report($exception);
                }
            });

        return $count;
    }

    /**
     * 渠道退款通知兜底入口；返回 false 表示该退款单不属于代取业务。
     *
     * @param  array<string, mixed>  $result
     */
    public function handleProviderResult(array $result): bool
    {
        $order = ExpressPickupOrder::query()
            ->where('refund_no', (string) ($result['refund_no'] ?? ''))
            ->first();
        if ($order === null) {
            return false;
        }
        $this->applyResult($order, $result);

        return true;
    }

    /**
     * 取消未支付订单时关闭在途支付，避免取消后仍被扣款。
     */
    public function closePendingPayments(ExpressPickupOrder $order): void
    {
        $payments = Payment::query()
            ->where('express_pickup_order_id', $order->id)
            ->whereIn('status', ['pending', 'processing'])
            ->get();
        foreach ($payments as $payment) {
            try {
                $this->gateways->for($payment->channel)->close($payment);
                $payment->update(['status' => 'closed', 'closed_at' => now()]);
            } catch (Throwable $exception) {
                Log::warning('快递代取关单失败', [
                    'order' => $order->public_id,
                    'payment' => $payment->payment_no,
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function applyResult(ExpressPickupOrder $order, array $result): void
    {
        $state = strtoupper((string) ($result['refund_state'] ?? $result['status'] ?? ''));
        if ($state === 'SUCCESS') {
            $order->forceFill([
                'refund_status' => ExpressPickupOrder::REFUND_STATUS_REFUNDED,
                'refunded_at' => $order->refunded_at ?? now(),
            ])->save();

            return;
        }
        if (in_array($state, ['PENDING', 'PROCESSING', 'ACCEPTED'], true)) {
            $order->forceFill(['refund_status' => ExpressPickupOrder::REFUND_STATUS_PROCESSING])->save();

            return;
        }
        if (in_array($state, ['ABNORMAL', 'CLOSED', 'FAILED'], true)) {
            $this->markFailed($order, '渠道退款返回终态失败：'.$state);

            return;
        }

        Log::warning('快递代取渠道退款返回未知状态', [
            'order' => $order->public_id,
            'state' => $state,
        ]);
    }

    private function markFailed(ExpressPickupOrder $order, string $message): void
    {
        if ($order->refunded_at !== null) {
            return;
        }
        $order->forceFill(['refund_status' => ExpressPickupOrder::REFUND_STATUS_FAILED])->save();
        Log::warning('快递代取渠道退款失败', [
            'order' => $order->public_id,
            'error' => mb_substr($message, 0, 480),
        ]);
    }

    private function transientRefund(ExpressPickupOrder $order, ?Payment $payment): Refund
    {
        $refund = new Refund([
            'refund_no' => (string) $order->refund_no,
            'refund_external_amount' => (int) ($order->paid_amount_cents ?? $payment?->cash_amount ?? $order->total_cents),
        ]);
        // 扫呗退款查询要求与退款申请的 terminal_time 精确一致，这里固定为退款登记时间。
        $refund->created_at = $order->refund_requested_at ?? $order->updated_at ?? now();

        return $refund;
    }

    private function succeededPayment(ExpressPickupOrder $order): ?Payment
    {
        return Payment::query()
            ->where('express_pickup_order_id', $order->id)
            ->where('channel', $order->payment_method)
            ->where('status', 'succeeded')
            ->latest('id')
            ->first();
    }
}
