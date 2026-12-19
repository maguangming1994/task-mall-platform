<?php

namespace App\Modules\Refund\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Payment\Models\Payment;
use App\Modules\Refund\Models\Refund;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * 「支付成功但业务无法交付」的系统自动原路退款。
 *
 * 适用于非订单类支付（课程报名、课程包、二手、代取、社区推广、钱包充值）。
 * 这些业务没有订单可走售后流程，因此由支付回调在事务提交后直接补一笔
 * origin=system 的退款单，并立即提交外部渠道。
 * 管理员主动发起的退款沿用同一套落库与重试机制，仅把来源标记为 origin=admin。
 */
class PaymentAnomalyRefundService
{
    private const OPEN_STATUSES = ['submitted', 'awaiting_return', 'return_in_transit', 'processing', 'succeeded'];

    public function __construct(private readonly RefundService $refunds) {}

    public function refund(Payment $payment, string $reasonCode, string $reason, ?AdminUser $admin = null): ?Refund
    {
        $payment = Payment::query()->find($payment->id);
        if ($payment === null || $payment->status !== 'succeeded' || (int) $payment->cash_amount <= 0) {
            return null;
        }

        $existing = Refund::query()
            ->where('payment_id', $payment->id)
            ->whereIn('status', self::OPEN_STATUSES)
            ->latest('id')
            ->first();
        if ($existing !== null) {
            return $existing;
        }

        $refund = $this->createRefund($payment, $reasonCode, $reason, $admin);

        try {
            return $this->refunds->dispatchProviderRefund($refund);
        } catch (Throwable $exception) {
            // 渠道异常绝不能打断支付回调：退款单与组件已落库，保持可重试状态，
            // 由 refunds:retry-system / refunds:sync-provider 继续推进。
            $this->recordCritical($payment, $refund, $exception);

            return $refund->fresh() ?? $refund;
        }
    }

    private function createRefund(Payment $payment, string $reasonCode, string $reason, ?AdminUser $admin = null): Refund
    {
        $idempotencyHash = hash('sha256', 'system-refund:'.$payment->payment_no);
        $existing = Refund::query()->where('idempotency_key_hash', $idempotencyHash)->first();
        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($payment, $reasonCode, $reason, $idempotencyHash, $admin): Refund {
            $refund = Refund::query()->create([
                'refund_no' => 'RS'.now()->format('YmdHis').strtoupper(Str::random(8)),
                'order_id' => null,
                'payment_id' => $payment->id,
                'user_id' => $payment->user_id,
                'origin' => $admin === null ? 'system' : 'admin',
                'service_type' => $admin === null ? 'system_anomaly' : 'refund_only',
                'reason_code' => $reasonCode,
                'reason_name_snapshot' => mb_substr($reason, 0, 100),
                'description' => mb_substr($reason, 0, 500),
                'status' => 'processing',
                'refund_cash_amount' => 0,
                'refund_wallet_amount' => 0,
                'refund_points' => 0,
                'refund_external_amount' => (int) $payment->cash_amount,
                'reviewed_by_admin_id' => $admin?->id,
                'review_note' => $admin === null ? null : mb_substr($reason, 0, 500),
                'idempotency_key_hash' => $idempotencyHash,
            ]);
            DB::table('refund_components')->insert([
                'refund_id' => $refund->id,
                'component_type' => 'external',
                'amount' => (int) $payment->cash_amount,
                'status' => 'pending_provider',
                'retry_count' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $refund;
        });
    }

    private function recordCritical(Payment $payment, Refund $refund, Throwable $exception): void
    {
        Log::critical('非订单类支付业务未落地，系统自动退款提交渠道失败，等待重试', [
            'payment_no' => $payment->payment_no,
            'refund_no' => $refund->refund_no,
            'channel' => $payment->channel,
            'amount' => (int) $payment->cash_amount,
            'error' => $exception->getMessage(),
        ]);
    }
}
