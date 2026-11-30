<?php

namespace App\Modules\Saobei\Services;

use App\Modules\Course\Models\CourseEnrollment;
use App\Modules\ExpressPickup\Models\ExpressPickupOrder;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Payment\Models\Payment;
use App\Modules\Saobei\Contracts\SaobeiCbkGateway;
use App\Modules\Saobei\Models\PaymentSplitEvent;
use App\Modules\Saobei\Models\PaymentSplitItem;
use App\Modules\Saobei\Models\PaymentSplitPlan;
use App\Modules\Saobei\Models\SaobeiAccount;
use App\Modules\Saobei\Models\SaobeiSplitRatio;
use App\Modules\Store\Models\Store;
use Illuminate\Support\Facades\DB;
use Throwable;

class SaobeiSplitPlanService
{
    public function __construct(
        private readonly SaobeiPaymentSettingsService $settings,
        private readonly SaobeiCbkGateway $cbk,
    ) {}

    public function onPaymentSucceeded(Payment $payment): void
    {
        if ($payment->channel !== 'saobei' || ! $this->settings->splitEnabled()) {
            return;
        }
        if (PaymentSplitPlan::query()->where('payment_id', $payment->id)->exists()) {
            return;
        }
        try {
            $this->createPlan($payment);
        } catch (Throwable $exception) {
            $this->log($payment, 'create', ['payment_id' => $payment->id], null, 'failed', $exception);
        }
    }

    public function settleForBusiness(string $businessType, int $businessId): void
    {
        $plan = PaymentSplitPlan::query()
            ->where('business_type', $businessType)
            ->where('business_id', $businessId)
            ->latest('id')
            ->first();
        if ($plan === null) {
            return;
        }
        $this->settle($plan);
    }

    public function retry(PaymentSplitPlan $plan): PaymentSplitPlan
    {
        if ($plan->status === PaymentSplitPlan::STATUS_PENDING_FREEZE) {
            $this->freeze($plan);
        } elseif (in_array($plan->status, [PaymentSplitPlan::STATUS_FROZEN, PaymentSplitPlan::STATUS_SETTLING], true)) {
            $this->settle($plan);
        }

        return $plan->fresh();
    }

    public function markManual(PaymentSplitPlan $plan, string $reason): PaymentSplitPlan
    {
        $plan->update([
            'status' => PaymentSplitPlan::STATUS_MANUAL,
            'degrade_reason' => mb_substr($reason, 0, 255),
            'next_retry_at' => null,
        ]);
        $this->event($plan, 'manual', ['reason' => $reason], null, 'ok');

        return $plan->fresh();
    }

    public function scanCompletedBusinesses(): int
    {
        $processed = 0;
        $plans = PaymentSplitPlan::query()
            ->whereIn('status', [PaymentSplitPlan::STATUS_FROZEN, PaymentSplitPlan::STATUS_PENDING_FREEZE])
            ->where('created_at', '<=', now()->subMinutes(10))
            ->limit(50)
            ->get();
        foreach ($plans as $plan) {
            $completed = match ($plan->business_type) {
                'order' => Order::query()->whereKey($plan->business_id)->where('status', 'completed')->exists(),
                'express_pickup' => ExpressPickupOrder::query()->whereKey($plan->business_id)->where('status', 'completed')->exists(),
                'course_enrollment' => CourseEnrollment::query()->whereKey($plan->business_id)->where('status', '!=', 'pending_payment')->exists(),
                default => false,
            };
            if ($completed) {
                $this->settle($plan);
                $processed++;
            }
        }

        return $processed;
    }

    public function retryDue(): int
    {
        $plans = PaymentSplitPlan::query()
            ->whereIn('status', [PaymentSplitPlan::STATUS_PENDING_FREEZE, PaymentSplitPlan::STATUS_FROZEN])
            ->where(function ($query): void {
                $query->whereNull('next_retry_at')->orWhere('next_retry_at', '<=', now());
            })
            ->limit(50)
            ->get();
        $processed = 0;
        foreach ($plans as $plan) {
            if ($plan->status === PaymentSplitPlan::STATUS_PENDING_FREEZE) {
                $this->freeze($plan);
            } else {
                $this->settle($plan);
            }
            $processed++;
        }

        return $processed;
    }

    /**
     * 退款前冲减分账；返回 true 表示可以继续退款（失败时平台兜底）。
     */
    public function reverseForRefund(Payment $payment, int $amountCents): bool
    {
        $plan = PaymentSplitPlan::query()->where('payment_id', $payment->id)->latest('id')->first();
        if ($plan === null || in_array($plan->status, [
            PaymentSplitPlan::STATUS_NOT_APPLICABLE,
            PaymentSplitPlan::STATUS_DEGRADED,
            PaymentSplitPlan::STATUS_REVERSED,
        ], true)) {
            return true;
        }
        $items = $plan->items()->where('wallet_fallback', false)->where('amount_cents', '>', 0)->get();
        if ($items->isEmpty()) {
            return true;
        }
        $amountCents = min($amountCents, (int) $plan->total_cents);
        $payloadItems = [];
        $remaining = $amountCents;
        foreach ($items as $index => $item) {
            $share = $index === $items->count() - 1
                ? $remaining
                : intdiv((int) $item->amount_cents * $amountCents, max(1, (int) $plan->total_cents));
            $share = min($share, $remaining);
            if ($share <= 0) {
                continue;
            }
            $payloadItems[] = [
                'account_no' => (string) SaobeiAccount::query()->whereKey($item->account_id)->value('cbk_account_no'),
                'amount_cents' => $share,
                // 保留冻结时的分账项索引，退回才能命中对应的原分账流水。
                'index' => $index,
            ];
            $remaining -= $share;
        }
        if ($payloadItems === []) {
            return true;
        }
        $plan->update(['status' => PaymentSplitPlan::STATUS_REVERSING]);
        try {
            $result = $this->cbk->reverse([
                'out_order_no' => (string) $plan->public_id,
                'refund_no' => 'RV'.$plan->id.now()->format('YmdHis'),
                'amount_cents' => $amountCents,
                'trade_nos' => $this->tradeNos($plan),
                'items' => $payloadItems,
            ]);
            $plan->update([
                'status' => $amountCents >= (int) $plan->total_cents
                    ? PaymentSplitPlan::STATUS_REVERSED
                    : PaymentSplitPlan::STATUS_FROZEN,
                'degrade_reason' => null,
            ]);
            $this->event($plan, 'refund', ['amount' => $amountCents], $result, 'ok');

            return true;
        } catch (Throwable $exception) {
            $plan->update([
                'status' => PaymentSplitPlan::STATUS_MANUAL,
                'degrade_reason' => mb_substr('分账退回失败：'.$exception->getMessage(), 0, 255),
            ]);
            $this->event($plan, 'refund', ['amount' => $amountCents], null, 'failed', $exception);

            return true;
        }
    }

    private function createPlan(Payment $payment): void
    {
        $business = $this->businessOf($payment);
        if ($business === null) {
            return;
        }
        [$businessType, $businessId] = $business;
        $items = $this->buildItems($payment, $businessType, $businessId);
        if ($items === []) {
            return;
        }
        $total = (int) $payment->cash_amount;
        $splitAmount = array_sum(array_map(fn (array $item) => $item['amount_cents'], $items));
        $platformAmount = max(0, $total - $splitAmount);
        $platformAccount = SaobeiAccount::activeFor(SaobeiAccount::OWNER_PLATFORM, null);
        $degraded = match (true) {
            $splitAmount <= 0 => ['所有收款方未绑定 CBK 账户，分账降级为平台代收。'],
            $platformAccount === null => ['未配置平台 CBK 总户，分账降级为平台代收。'],
            default => [],
        };

        DB::transaction(function () use ($payment, $businessType, $businessId, $items, $total, $platformAmount, $platformAccount, $degraded): void {
            $plan = PaymentSplitPlan::query()->create([
                'payment_id' => $payment->id,
                'business_type' => $businessType,
                'business_id' => $businessId,
                'channel' => 'saobei',
                'total_cents' => $total,
                'platform_cents' => $platformAmount,
                'status' => $degraded === [] ? PaymentSplitPlan::STATUS_PENDING_FREEZE : PaymentSplitPlan::STATUS_DEGRADED,
                'degrade_reason' => $degraded[0] ?? null,
            ]);
            foreach ($items as $item) {
                PaymentSplitItem::query()->create([
                    'plan_id' => $plan->id,
                    'role' => $item['role'],
                    'owner_type' => $item['owner_type'],
                    'owner_id' => $item['owner_id'],
                    'account_id' => $item['account_id'],
                    'business_item_id' => $item['business_item_id'] ?? null,
                    'ratio_bps' => $item['ratio_bps'] ?? 0,
                    'amount_cents' => $item['amount_cents'],
                    'status' => $degraded === [] ? PaymentSplitItem::STATUS_PENDING : PaymentSplitItem::STATUS_FALLBACK,
                    'wallet_fallback' => $degraded !== [],
                    'fallback_reason' => $degraded[0] ?? null,
                ]);
            }
            if ($platformAccount !== null && $platformAmount > 0) {
                PaymentSplitItem::query()->create([
                    'plan_id' => $plan->id,
                    'role' => 'platform',
                    'owner_type' => SaobeiAccount::OWNER_PLATFORM,
                    'owner_id' => null,
                    'account_id' => $platformAccount->id,
                    'amount_cents' => $platformAmount,
                    'status' => $degraded === [] ? PaymentSplitItem::STATUS_PENDING : PaymentSplitItem::STATUS_FALLBACK,
                    'wallet_fallback' => $degraded !== [],
                    'fallback_reason' => $degraded[0] ?? null,
                ]);
            }
            $this->event($plan, 'create', ['payment_id' => $payment->id], ['items' => count($items)], 'ok');
        });

        $plan = PaymentSplitPlan::query()->where('payment_id', $payment->id)->first();
        if ($plan !== null && $plan->status === PaymentSplitPlan::STATUS_PENDING_FREEZE) {
            $this->freeze($plan);
        }
    }

    private function freeze(PaymentSplitPlan $plan): void
    {
        $plan->loadMissing('items');
        $items = $plan->items->where('wallet_fallback', false)->where('amount_cents', '>', 0);
        if ($items->isEmpty()) {
            $plan->update(['status' => PaymentSplitPlan::STATUS_DEGRADED, 'degrade_reason' => '没有可分账的收款方账户。']);

            return;
        }
        $plan->update(['status' => PaymentSplitPlan::STATUS_PENDING_FREEZE]);
        try {
            $result = $this->cbk->split([
                'out_order_no' => (string) $plan->public_id,
                'total_cents' => (int) $plan->total_cents,
                'items' => $items->map(fn (PaymentSplitItem $item): array => [
                    'account_no' => (string) SaobeiAccount::query()->whereKey($item->account_id)->value('cbk_account_no'),
                    'amount_cents' => (int) $item->amount_cents,
                    'ratio_bps' => (int) $item->ratio_bps,
                    'role' => (string) $item->role,
                ])->values()->all(),
            ]);
            $plan->update([
                'status' => PaymentSplitPlan::STATUS_FROZEN,
                'frozen_at' => now(),
                'provider_split_no' => $result['split_no'] ?? null,
                'next_retry_at' => null,
                'degrade_reason' => null,
            ]);
            // 逐笔冻结的流水号写到对应分账项，结算与退回按此对齐，也便于逐笔对账。
            $frozenItems = $items->values();
            foreach (($result['trade_nos'] ?? []) as $index => $tradeNo) {
                $frozenItems->get((int) $index)?->update(['provider_trace_no' => $tradeNo]);
            }
            $plan->items()->where('wallet_fallback', false)->update(['status' => PaymentSplitItem::STATUS_FROZEN]);
            $this->event($plan, 'freeze', ['total' => $plan->total_cents], $result, 'ok');
        } catch (Throwable $exception) {
            $retry = min(24, (int) $plan->retry_count + 1);
            $plan->update([
                'status' => PaymentSplitPlan::STATUS_PENDING_FREEZE,
                'retry_count' => $retry,
                'next_retry_at' => now()->addMinutes(min(360, 5 * (2 ** min(6, $retry - 1)))),
                'degrade_reason' => mb_substr('分账冻结失败：'.$exception->getMessage(), 0, 255),
            ]);
            $this->event($plan, 'freeze', ['total' => $plan->total_cents], null, 'failed', $exception);
        }
    }

    private function settle(PaymentSplitPlan $plan): void
    {
        if ($plan->status === PaymentSplitPlan::STATUS_PENDING_FREEZE) {
            $plan->refresh();
            if ($plan->status === PaymentSplitPlan::STATUS_PENDING_FREEZE) {
                $this->freeze($plan);
                $plan->refresh();
            }
        }
        if ($plan->status === PaymentSplitPlan::STATUS_DEGRADED) {
            return;
        }
        if (! in_array($plan->status, [PaymentSplitPlan::STATUS_FROZEN, PaymentSplitPlan::STATUS_SETTLING], true)) {
            return;
        }
        $plan->update(['status' => PaymentSplitPlan::STATUS_SETTLING]);
        try {
            $result = $this->cbk->finish((string) $plan->public_id, $this->tradeNos($plan));
            $plan->update([
                'status' => PaymentSplitPlan::STATUS_SETTLED,
                'settled_at' => now(),
                'provider_finish_no' => $result['finish_no'] ?? null,
                'next_retry_at' => null,
            ]);
            $plan->items()->where('wallet_fallback', false)->update([
                'status' => PaymentSplitItem::STATUS_SETTLED,
                'settled_at' => now(),
            ]);
            $this->markBusinessSettled($plan);
            $this->event($plan, 'finish', ['plan' => $plan->public_id], $result, 'ok');
        } catch (Throwable $exception) {
            $plan->update([
                'status' => PaymentSplitPlan::STATUS_FROZEN,
                'retry_count' => min(24, (int) $plan->retry_count + 1),
                'next_retry_at' => now()->addMinutes(10),
                'degrade_reason' => mb_substr('分账结算失败：'.$exception->getMessage(), 0, 255),
            ]);
            $this->event($plan, 'finish', ['plan' => $plan->public_id], null, 'failed', $exception);
        }
    }

    /** @return array<int,array<string,mixed>> */
    private function buildItems(Payment $payment, string $businessType, int $businessId): array
    {
        return match ($businessType) {
            'order' => $this->orderItems($payment, $businessId),
            'express_pickup' => $this->expressItems($payment, $businessId),
            'course_enrollment' => $this->courseItems($payment, $businessId),
            default => [],
        };
    }

    /** @return array<int,array<string,mixed>> */
    private function orderItems(Payment $payment, int $orderId): array
    {
        $order = Order::query()->find($orderId);
        if ($order === null) {
            return [];
        }
        $items = [];
        foreach (OrderItem::query()->where('order_id', $order->id)->get() as $item) {
            $basis = max(0, (int) $item->paid_cash_amount - (int) $item->refunded_cash_amount);
            if ($basis <= 0 || $item->store_id === null) {
                continue;
            }
            $store = Store::query()->find($item->store_id);
            if ($store === null) {
                continue;
            }
            $commission = intdiv($basis * (int) $store->commission_rate_bps, 10000);
            $distribution = 0;
            foreach ([1, 2] as $level) {
                $snapshot = is_array($item->distribution_snapshot) ? $item->distribution_snapshot : [];
                $userId = (int) ($snapshot["l{$level}_user_id"] ?? 0);
                $bps = (int) ($snapshot["l{$level}_rate_bps"] ?? $snapshot["l{$level}_bps"] ?? 0);
                $amount = $userId > 0 && $bps > 0 ? intdiv($basis * $bps, 10000) : 0;
                if ($amount <= 0) {
                    continue;
                }
                $distribution += $amount;
                $items[] = $this->beneficiaryItem('distributor', SaobeiAccount::OWNER_USER, $userId, $amount, $bps, $item->id);
            }
            $storeNet = max(0, $basis - $commission - $distribution);
            if ($storeNet > 0) {
                $account = SaobeiAccount::activeFor(SaobeiAccount::OWNER_STORE, $store->id)
                    ?? SaobeiAccount::activeFor(SaobeiAccount::OWNER_USER, (int) $store->owner_user_id);
                $items[] = $account === null
                    ? $this->fallbackItem('store', SaobeiAccount::OWNER_STORE, $store->id, $storeNet, 0, $item->id, '门店未绑定 CBK 账户。')
                    : ['role' => 'store', 'owner_type' => $account->owner_type, 'owner_id' => $account->owner_id, 'account_id' => $account->id, 'business_item_id' => $item->id, 'ratio_bps' => 10000 - (int) $store->commission_rate_bps, 'amount_cents' => $storeNet, 'wallet_fallback' => false];
            }
        }

        return $this->dropZeroFallback($items);
    }

    /** @return array<int,array<string,mixed>> */
    private function expressItems(Payment $payment, int $orderId): array
    {
        $order = ExpressPickupOrder::query()->find($orderId);
        if ($order === null || $order->runner_user_id === null) {
            return [];
        }
        $amount = min((int) $order->reward_cents, (int) $payment->cash_amount);
        if ($amount <= 0) {
            return [];
        }

        return [$this->beneficiaryItem('runner', SaobeiAccount::OWNER_USER, (int) $order->runner_user_id, $amount, 10000)];
    }

    /** @return array<int,array<string,mixed>> */
    private function courseItems(Payment $payment, int $enrollmentId): array
    {
        $enrollment = CourseEnrollment::query()->with('course')->find($enrollmentId);
        $course = $enrollment?->course;
        if ($enrollment === null || $course === null || $course->tutor_id === null) {
            return [];
        }
        $bps = (int) ($course->tutor_share_bps ?? SaobeiSplitRatio::bpsFor('tutor', 8000));
        $amount = intdiv((int) $enrollment->price_cents * $bps, 10000);
        if ($amount <= 0) {
            return [];
        }

        return [$this->beneficiaryItem('tutor', SaobeiAccount::OWNER_USER, (int) $course->tutor_id, $amount, $bps)];
    }

    /** @return array<string,mixed> */
    private function beneficiaryItem(string $role, string $ownerType, int $ownerId, int $amount, int $bps, ?int $businessItemId = null): array
    {
        $account = SaobeiAccount::activeFor($ownerType, $ownerId);

        return $account === null
            ? $this->fallbackItem($role, $ownerType, $ownerId, $amount, $bps, $businessItemId, '收款方未绑定 CBK 账户。')
            : ['role' => $role, 'owner_type' => $ownerType, 'owner_id' => $ownerId, 'account_id' => $account->id, 'business_item_id' => $businessItemId, 'ratio_bps' => $bps, 'amount_cents' => $amount, 'wallet_fallback' => false];
    }

    /** @return array<string,mixed> */
    private function fallbackItem(string $role, string $ownerType, int $ownerId, int $amount, int $bps, ?int $businessItemId, string $reason): array
    {
        return ['role' => $role, 'owner_type' => $ownerType, 'owner_id' => $ownerId, 'account_id' => null, 'business_item_id' => $businessItemId, 'ratio_bps' => $bps, 'amount_cents' => 0, 'wallet_fallback' => true, 'fallback_reason' => $reason, 'requested_cents' => $amount];
    }

    /** @param array<int,array<string,mixed>> $items
     * @return array<int,array<string,mixed>>
     */
    private function dropZeroFallback(array $items): array
    {
        return array_values(array_filter($items, fn (array $item) => ! $item['wallet_fallback'] || (int) ($item['requested_cents'] ?? 0) > 0));
    }

    /** @return array{0:string,1:int}|null */
    /** @return array<int,string> 冻结时写入分账项的「分账项索引 => CBK 分账流水号」。 */
    private function tradeNos(PaymentSplitPlan $plan): array
    {
        $tradeNos = [];
        $items = $plan->items()->where('wallet_fallback', false)->where('amount_cents', '>', 0)->get()->values();
        foreach ($items as $index => $item) {
            if (! empty($item->provider_trace_no)) {
                $tradeNos[$index] = (string) $item->provider_trace_no;
            }
        }

        return $tradeNos;
    }

    private function businessOf(Payment $payment): ?array
    {
        if ($payment->order_id) {
            return ['order', (int) $payment->order_id];
        }
        if ($payment->express_pickup_order_id) {
            return ['express_pickup', (int) $payment->express_pickup_order_id];
        }
        if ($payment->course_enrollment_id) {
            return ['course_enrollment', (int) $payment->course_enrollment_id];
        }

        return null;
    }

    private function markBusinessSettled(PaymentSplitPlan $plan): void
    {
        match ($plan->business_type) {
            'order' => $plan->items()
                ->whereNotNull('business_item_id')
                ->pluck('business_item_id')
                ->unique()
                ->each(fn (int $itemId) => OrderItem::query()->whereKey($itemId)->update(['cbk_settled_at' => now()])),
            'express_pickup' => ExpressPickupOrder::query()->whereKey($plan->business_id)->update(['cbk_settled_at' => now()]),
            'course_enrollment' => CourseEnrollment::query()->whereKey($plan->business_id)->update(['cbk_settled_at' => now()]),
            default => null,
        };
    }

    private function log(Payment $payment, string $action, array $request, ?array $response, string $status, ?Throwable $error = null): void
    {
        $plan = PaymentSplitPlan::query()->where('payment_id', $payment->id)->first();
        if ($plan === null) {
            return;
        }
        $this->event($plan, $action, $request, $response, $status, $error);
    }

    private function event(PaymentSplitPlan $plan, string $action, array $request, ?array $response, string $status, ?Throwable $error = null): void
    {
        PaymentSplitEvent::query()->create([
            'plan_id' => $plan->id,
            'action' => $action,
            'request_summary' => $request,
            'response_summary' => $response,
            'status' => $status,
            'error_code' => $error ? class_basename($error) : null,
            'error_message' => $error ? mb_substr($error->getMessage(), 0, 255) : null,
        ]);
    }
}
