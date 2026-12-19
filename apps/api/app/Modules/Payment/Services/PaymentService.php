<?php

namespace App\Modules\Payment\Services;

use App\Models\User;
use App\Modules\Assets\Models\WalletRecharge;
use App\Modules\Course\Models\CourseEnrollment;
use App\Modules\Course\Models\CoursePackageEnrollment;
use App\Modules\ExpressPickup\Models\ExpressPickupOrder;
use App\Modules\Order\Models\Order;
use App\Modules\Payment\Models\Payment;
use App\Modules\SecondHand\Models\SecondHandOrder;
use App\Modules\Store\Jobs\PrintStoreReceiptJob;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class PaymentService
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly OrderSettlementService $settlement,
        private readonly PaymentCapabilityService $capabilities,
        private readonly PaymentSceneChannelService $sceneChannels,
    ) {}

    public function create(Order $order, User $user, string $scene, string $idempotencyKey): Payment
    {
        abort_unless($order->user_id === $user->id, 404);
        $hash = hash('sha256', $idempotencyKey);
        $paidStoreOrder = null;

        $payment = DB::transaction(function () use ($order, $user, $scene, $hash, &$paidStoreOrder) {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $existing = Payment::query()->where('idempotency_key_hash', $hash)->first();
            if ($existing) {
                abort_unless($existing->user_id === $user->id && $existing->order_id === $lockedOrder->id, 404);

                return $existing;
            }

            $active = Payment::query()
                ->where('order_id', $lockedOrder->id)
                ->whereIn('status', ['pending', 'processing'])
                ->latest('id')
                ->first();

            // 复用旧支付单前必须确认订单仍可支付：订单已取消或已过期时继续返回旧单，
            // 会让用户为无效订单付款，钱到账后只能走异常退款。
            if ($lockedOrder->status !== 'pending_payment' || $lockedOrder->payable_cash_amount < 1 || $lockedOrder->expires_at?->isPast()) {
                throw ValidationException::withMessages(['order' => '订单当前不可支付。']);
            }
            $channel = $lockedOrder->cash_payment_method;
            if (! in_array($channel, ['wallet', 'wechat', 'saobei'], true)) {
                throw ValidationException::withMessages(['order' => '订单现金资金来源无效。']);
            }
            if ($active) {
                if ($active->scene !== $scene) {
                    throw ValidationException::withMessages(['payment' => '该订单已有其他终端发起的支付，请返回原终端继续支付或等待结果。']);
                }
                // 在途支付单的渠道必须与订单当前支付方式一致，避免按旧渠道重复收款。
                if ($active->channel !== $channel) {
                    throw ValidationException::withMessages(['payment' => '该订单已有其他支付渠道的在途支付单，请等待其关闭后重试。']);
                }
                if (! $this->clientPayloadExpired($active)) {
                    return $active;
                }
                // 调起参数已过期：作废旧单并重新下单。
                $this->closeStale($active);
            }

            $this->sceneChannels->assertAllowed('mall_order', $channel);
            $capability = $this->capabilities->forPlatform($scene)[$channel];
            if (! $capability['enabled']) {
                throw ValidationException::withMessages(['payment' => $capability['reason'] ?? '当前支付方式不可用。']);
            }

            if ($channel === 'wallet') {
                $payment = $this->newPayment($lockedOrder, $user, 'wallet', $scene, $hash);
                $paidStoreOrder = $this->settlement->settleWallet($lockedOrder, $user);
                $payment->update(['status' => 'succeeded', 'succeeded_at' => now(), 'client_payload' => ['kind' => 'wallet', 'completed' => true]]);
                $this->attempt($payment, 'succeeded', ['channel' => 'wallet'], ['completed' => true]);

                return $payment->fresh();
            }

            $payment = $this->newPayment($lockedOrder, $user, $channel, $scene, $hash);
            try {
                $payload = $this->gateways->for($channel)->prepare($payment->load('order'), $user);
                $payment->update(['client_payload' => $this->stampPayload($payload)]);
                $this->attempt($payment, 'prepared', ['scene' => $scene, 'amount' => $payment->cash_amount], ['kind' => $payload['kind'] ?? 'unknown']);
            } catch (Throwable $exception) {
                $payment->update(['status' => 'failed']);
                $this->attempt($payment, 'failed', ['scene' => $scene, 'amount' => $payment->cash_amount], null, $exception);
                throw $exception;
            }

            return $payment->fresh();
        });

        if ($paidStoreOrder !== null && $paidStoreOrder->items->contains(fn ($item): bool => $item->store_id !== null)) {
            try {
                PrintStoreReceiptJob::dispatch($paidStoreOrder->id);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $payment;
    }

    public function createRecharge(WalletRecharge $recharge, User $user, string $scene, string $idempotencyKey, string $channel = 'wechat'): Payment
    {
        abort_unless($recharge->user_id === $user->id, 404);
        if (! in_array($channel, ['wechat', 'saobei'], true)) {
            throw ValidationException::withMessages(['payment_method' => '不支持的支付方式。']);
        }
        $this->sceneChannels->assertAllowed('wallet_recharge', $channel);
        $hash = hash('sha256', 'wallet-recharge-payment:'.$idempotencyKey);

        return DB::transaction(function () use ($recharge, $user, $scene, $hash, $channel): Payment {
            $locked = WalletRecharge::query()->whereKey($recharge->id)->lockForUpdate()->firstOrFail();
            $existing = Payment::query()->where('idempotency_key_hash', $hash)->first();
            if ($existing) {
                abort_unless($existing->user_id === $user->id && $existing->wallet_recharge_id === $locked->id, 404);

                return $existing;
            }
            if ($locked->method !== 'online' || $locked->status !== 'pending_payment' || $locked->expires_at?->isPast()) {
                throw ValidationException::withMessages(['recharge' => '充值单已过期或当前不可支付。']);
            }
            $capability = $this->capabilities->forPlatform($scene)[$channel];
            if (! $capability['enabled']) {
                throw ValidationException::withMessages(['payment' => $capability['reason'] ?? '当前线上支付不可用。']);
            }
            $active = Payment::query()->where('wallet_recharge_id', $locked->id)->whereIn('status', ['pending', 'processing'])->latest('id')->first();
            if ($active) {
                if (! $this->clientPayloadExpired($active)) {
                    return $active;
                }
                $this->closeStale($active);
            }
            $payment = Payment::query()->create(['payment_no' => 'P'.now()->format('YmdHis').strtoupper(Str::random(10)), 'wallet_recharge_id' => $locked->id, 'user_id' => $user->id, 'channel' => $channel, 'scene' => $scene, 'cash_amount' => $locked->amount_cents, 'status' => 'pending', 'idempotency_key_hash' => $hash, 'expires_at' => $locked->expires_at]);
            try {
                $payload = $this->gateways->for($channel)->prepare($payment->load('walletRecharge'), $user);
                $payment->update(['client_payload' => $this->stampPayload($payload)]);
                $this->attempt($payment, 'prepared', ['scene' => $scene, 'recharge_no' => $locked->recharge_no], ['kind' => $payload['kind'] ?? 'unknown']);
            } catch (Throwable $exception) {
                $payment->update(['status' => 'failed']);
                $this->attempt($payment, 'failed', ['scene' => $scene, 'recharge_no' => $locked->recharge_no], null, $exception);
                throw $exception;
            }

            return $payment->fresh();
        });
    }

    /** @return array<string,mixed> */
    public function present(Payment $payment): array
    {
        return ['id' => $payment->public_id, 'payment_no' => $payment->payment_no, 'order_id' => $payment->order?->public_id ?? $payment->order()->value('public_id'), 'wallet_recharge_id' => $payment->walletRecharge?->public_id ?? $payment->walletRecharge()->value('public_id'), 'second_hand_order_id' => $payment->secondHandOrder?->public_id ?? $payment->secondHandOrder()->value('public_id'), 'express_pickup_order_id' => $payment->expressPickupOrder?->public_id ?? $payment->expressPickupOrder()->value('public_id'), 'course_enrollment_id' => $payment->courseEnrollment?->public_id ?? $payment->courseEnrollment()->value('public_id'), 'course_package_enrollment_id' => $payment->coursePackageEnrollment?->public_id ?? $payment->coursePackageEnrollment()->value('public_id'), 'channel' => $payment->channel, 'scene' => $payment->scene, 'cash_amount' => $payment->cash_amount, 'status' => $payment->status, 'client_payload' => $payment->client_payload, 'expires_at' => $payment->expires_at?->toIso8601String(), 'succeeded_at' => $payment->succeeded_at?->toIso8601String(), 'created_at' => $payment->created_at->toIso8601String()];
    }

    public function createSecondHandPayment(SecondHandOrder $order, User $user, string $scene, string $idempotencyKey, string $channel = 'wechat'): Payment
    {
        abort_unless($order->buyer_user_id === $user->id, 404);
        if (! in_array($channel, ['wechat', 'saobei'], true)) {
            throw ValidationException::withMessages(['payment_method' => '不支持的支付方式。']);
        }
        $this->sceneChannels->assertAllowed('second_hand_order', $channel);
        $hash = hash('sha256', 'sh-order-payment:'.$idempotencyKey);

        return DB::transaction(function () use ($order, $user, $scene, $hash, $channel): Payment {
            $lockedOrder = SecondHandOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $existing = Payment::query()->where('idempotency_key_hash', $hash)->first();
            if ($existing) {
                abort_unless($existing->user_id === $user->id && $existing->second_hand_order_id === $lockedOrder->id, 404);

                return $existing;
            }

            $active = Payment::query()
                ->where('second_hand_order_id', $lockedOrder->id)
                ->whereIn('status', ['pending', 'processing'])
                ->latest('id')
                ->first();
            if ($active) {
                if ($active->scene !== $scene) {
                    throw ValidationException::withMessages(['payment' => '该订单已有其他终端发起的支付，请返回原终端继续支付或等待结果。']);
                }
                if (! $this->clientPayloadExpired($active)) {
                    return $active;
                }
                $this->closeStale($active);
            }

            if ($lockedOrder->status !== 'pending_payment') {
                throw ValidationException::withMessages(['order' => '订单当前不可支付。']);
            }

            $capability = $this->capabilities->forPlatform($scene)[$channel];
            if (! $capability['enabled']) {
                throw ValidationException::withMessages(['payment' => $capability['reason'] ?? '当前线上支付不可用。']);
            }

            $payment = Payment::query()->create([
                'payment_no' => 'P'.now()->format('YmdHis').strtoupper(Str::random(10)),
                'second_hand_order_id' => $lockedOrder->id,
                'user_id' => $user->id,
                'channel' => $channel,
                'scene' => $scene,
                'cash_amount' => (int) $lockedOrder->price + (int) $lockedOrder->shipping_fee,
                'status' => 'pending',
                'idempotency_key_hash' => $hash,
            ]);

            try {
                $payload = $this->gateways->for($channel)->prepare($payment->load('secondHandOrder'), $user);
                $payment->update(['client_payload' => $this->stampPayload($payload)]);
                $this->attempt($payment, 'prepared', ['scene' => $scene, 'amount' => $payment->cash_amount], ['kind' => $payload['kind'] ?? 'unknown']);
            } catch (Throwable $exception) {
                $payment->update(['status' => 'failed']);
                $this->attempt($payment, 'failed', ['scene' => $scene, 'amount' => $payment->cash_amount], null, $exception);
                throw $exception;
            }

            return $payment->fresh();
        });
    }

    public function createExpressPickupPayment(ExpressPickupOrder $order, User $user, string $scene, string $idempotencyKey, string $channel = 'wechat'): Payment
    {
        abort_unless($order->user_id === $user->id, 404);
        if (! in_array($channel, ['wechat', 'saobei'], true)) {
            throw ValidationException::withMessages(['payment_method' => '不支持的支付方式。']);
        }
        $this->sceneChannels->assertAllowed('express_pickup', $channel);
        $hash = hash('sha256', 'ep-order-payment:'.$idempotencyKey);

        return DB::transaction(function () use ($order, $user, $scene, $hash, $channel): Payment {
            $lockedOrder = ExpressPickupOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $existing = Payment::query()->where('idempotency_key_hash', $hash)->first();
            if ($existing) {
                abort_unless($existing->user_id === $user->id && $existing->express_pickup_order_id === $lockedOrder->id, 404);

                return $existing;
            }

            $active = Payment::query()
                ->where('express_pickup_order_id', $lockedOrder->id)
                ->whereIn('status', ['pending', 'processing'])
                ->latest('id')
                ->first();
            if ($active) {
                if ($active->scene !== $scene) {
                    throw ValidationException::withMessages(['payment' => '该代取单已有其他终端发起的支付，请返回原终端继续支付或等待结果。']);
                }
                if (! $this->clientPayloadExpired($active)) {
                    return $active;
                }
                $this->closeStale($active);
            }

            if ($lockedOrder->status !== ExpressPickupOrder::STATUS_PENDING_PAYMENT) {
                throw ValidationException::withMessages(['order' => '代取单当前不可支付。']);
            }

            $capability = $this->capabilities->forPlatform($scene)[$channel];
            if (! $capability['enabled']) {
                throw ValidationException::withMessages(['payment' => $capability['reason'] ?? '当前线上支付不可用。']);
            }

            $payment = Payment::query()->create([
                'payment_no' => 'P'.now()->format('YmdHis').strtoupper(Str::random(10)),
                'express_pickup_order_id' => $lockedOrder->id,
                'user_id' => $user->id,
                'channel' => $channel,
                'scene' => $scene,
                'cash_amount' => $lockedOrder->total_cents,
                'status' => 'pending',
                'idempotency_key_hash' => $hash,
                'expires_at' => now()->addMinutes(15),
            ]);

            try {
                $payload = $this->gateways->for($channel)->prepare($payment->load('expressPickupOrder'), $user);
                $payment->update(['client_payload' => $this->stampPayload($payload)]);
                $this->attempt($payment, 'prepared', ['scene' => $scene, 'amount' => $payment->cash_amount], ['kind' => $payload['kind'] ?? 'unknown']);
            } catch (Throwable $exception) {
                $payment->update(['status' => 'failed']);
                $this->attempt($payment, 'failed', ['scene' => $scene, 'amount' => $payment->cash_amount], null, $exception);
                throw $exception;
            }

            return $payment->fresh();
        });
    }

    /**
     * 返回课程报名仍在有效期内、可继续支付的线上单；已过期的调起参数顺带关单。
     * 调用方需持有报名行锁，否则与新建支付的并发判断不可靠。
     */
    public function resolveActiveCoursePayment(CourseEnrollment $enrollment): ?Payment
    {
        return $this->firstFreshCoursePayment('course_enrollment_id', (int) $enrollment->id);
    }

    /**
     * 返回课程包报名仍在有效期内、可继续支付的线上单；调用方需持有报名行锁。
     */
    public function resolveActiveCoursePackagePayment(CoursePackageEnrollment $enrollment): ?Payment
    {
        return $this->firstFreshCoursePayment('course_package_enrollment_id', (int) $enrollment->id);
    }

    private function firstFreshCoursePayment(string $foreignKey, int $enrollmentId): ?Payment
    {
        $payments = Payment::query()
            ->where($foreignKey, $enrollmentId)
            ->whereIn('status', ['pending', 'processing'])
            ->latest('id')
            ->get();

        foreach ($payments as $payment) {
            if ($this->clientPayloadExpired($payment)) {
                $this->closeStale($payment);

                continue;
            }

            return $payment;
        }

        return null;
    }

    public function createCoursePayment(CourseEnrollment $enrollment, User $user, string $scene, string $idempotencyKey, string $channel = 'wechat'): Payment
    {
        abort_unless($enrollment->user_id === $user->id, 404);
        if (! in_array($channel, ['wechat', 'saobei'], true)) {
            throw ValidationException::withMessages(['payment_method' => '不支持的支付方式。']);
        }
        $this->sceneChannels->assertAllowed('course_enrollment', $channel);
        $hash = hash('sha256', 'course-enrollment-payment:'.$idempotencyKey);

        return DB::transaction(function () use ($enrollment, $user, $scene, $hash, $channel): Payment {
            $locked = CourseEnrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            $existing = Payment::query()->where('idempotency_key_hash', $hash)->first();
            if ($existing) {
                abort_unless($existing->user_id === $user->id && $existing->course_enrollment_id === $locked->id, 404);

                return $existing;
            }

            $active = $this->resolveActiveCoursePayment($locked);
            if ($active) {
                // 已有在途单时必须沿用原渠道，否则旧单仍可被支付，造成重复收款。
                if ($active->channel !== $channel) {
                    throw ValidationException::withMessages(['payment' => '该课程已有其他支付渠道的在途订单，请使用原渠道继续支付或等待订单过期后重试。']);
                }
                if ($active->scene !== $scene) {
                    throw ValidationException::withMessages(['payment' => '该课程已有其他终端发起的支付，请返回原终端继续支付或等待结果。']);
                }

                return $active;
            }

            if ($locked->status !== CourseEnrollment::STATUS_PENDING_PAYMENT || $locked->price_cents < 1) {
                throw ValidationException::withMessages(['payment' => '该课程报名当前不可支付。']);
            }

            $capability = $this->capabilities->forPlatform($scene)[$channel];
            if (! $capability['enabled']) {
                throw ValidationException::withMessages(['payment' => $capability['reason'] ?? '当前线上支付不可用。']);
            }

            $payment = Payment::query()->create([
                'payment_no' => 'P'.now()->format('YmdHis').strtoupper(Str::random(10)),
                'course_enrollment_id' => $locked->id,
                'user_id' => $user->id,
                'channel' => $channel,
                'scene' => $scene,
                'cash_amount' => $locked->price_cents,
                'status' => 'pending',
                'idempotency_key_hash' => $hash,
                'expires_at' => now()->addMinutes(15),
            ]);

            try {
                $payload = $this->gateways->for($channel)->prepare($payment->load('courseEnrollment'), $user);
                $payment->update(['client_payload' => $this->stampPayload($payload)]);
                $this->attempt($payment, 'prepared', ['scene' => $scene, 'amount' => $payment->cash_amount], ['kind' => $payload['kind'] ?? 'unknown']);
            } catch (Throwable $exception) {
                $payment->update(['status' => 'failed']);
                $this->attempt($payment, 'failed', ['scene' => $scene, 'amount' => $payment->cash_amount], null, $exception);
                throw $exception;
            }

            return $payment->fresh();
        });
    }

    public function createCoursePackagePayment(CoursePackageEnrollment $enrollment, User $user, string $scene, string $idempotencyKey, string $channel = 'wechat'): Payment
    {
        abort_unless($enrollment->user_id === $user->id, 404);
        if (! in_array($channel, ['wechat', 'saobei'], true)) {
            throw ValidationException::withMessages(['payment_method' => '不支持的支付方式。']);
        }
        $this->sceneChannels->assertAllowed('course_package', $channel);
        $hash = hash('sha256', 'course-package-enrollment-payment:'.$idempotencyKey);

        return DB::transaction(function () use ($enrollment, $user, $scene, $hash, $channel): Payment {
            $locked = CoursePackageEnrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            $existing = Payment::query()->where('idempotency_key_hash', $hash)->first();
            if ($existing) {
                abort_unless($existing->user_id === $user->id && $existing->course_package_enrollment_id === $locked->id, 404);

                return $existing;
            }

            $active = $this->resolveActiveCoursePackagePayment($locked);
            if ($active) {
                // 已有在途单时必须沿用原渠道，否则旧单仍可被支付，造成重复收款。
                if ($active->channel !== $channel) {
                    throw ValidationException::withMessages(['payment' => '该课程包已有其他支付渠道的在途订单，请使用原渠道继续支付或等待订单过期后重试。']);
                }
                if ($active->scene !== $scene) {
                    throw ValidationException::withMessages(['payment' => '该课程包已有其他终端发起的支付，请返回原终端继续支付或等待结果。']);
                }

                return $active;
            }

            if ($locked->status !== CoursePackageEnrollment::STATUS_PENDING_PAYMENT || $locked->price_cents < 1) {
                throw ValidationException::withMessages(['payment' => '该课程包报名当前不可支付。']);
            }

            $capability = $this->capabilities->forPlatform($scene)[$channel];
            if (! $capability['enabled']) {
                throw ValidationException::withMessages(['payment' => $capability['reason'] ?? '当前线上支付不可用。']);
            }

            $payment = Payment::query()->create([
                'payment_no' => 'P'.now()->format('YmdHis').strtoupper(Str::random(10)),
                'course_package_enrollment_id' => $locked->id,
                'user_id' => $user->id,
                'channel' => $channel,
                'scene' => $scene,
                'cash_amount' => $locked->price_cents,
                'status' => 'pending',
                'idempotency_key_hash' => $hash,
                'expires_at' => now()->addMinutes(15),
            ]);

            try {
                $payload = $this->gateways->for($channel)->prepare($payment->load('coursePackageEnrollment'), $user);
                $payment->update(['client_payload' => $this->stampPayload($payload)]);
                $this->attempt($payment, 'prepared', ['scene' => $scene, 'amount' => $payment->cash_amount], ['kind' => $payload['kind'] ?? 'unknown']);
            } catch (Throwable $exception) {
                $payment->update(['status' => 'failed']);
                $this->attempt($payment, 'failed', ['scene' => $scene, 'amount' => $payment->cash_amount], null, $exception);
                throw $exception;
            }

            return $payment->fresh();
        });
    }

    /** 调起参数写入生成时间，用于复用时判断是否过期。 */
    private function stampPayload(array $payload): array
    {
        return array_merge($payload, ['generated_at' => now()->toIso8601String()]);
    }

    /**
     * 微信 prepay_id 有效期 2 小时，这里预留 20 分钟余量。
     * 过期后继续复用会导致小程序调起失败且没有任何提示。
     */
    private function clientPayloadExpired(Payment $payment): bool
    {
        $payload = $payment->client_payload;
        if (! is_array($payload) || $payload === [] || ($payload['sandbox'] ?? false) === true) {
            return false;
        }
        $generatedAt = $payload['generated_at'] ?? null;
        if (! is_string($generatedAt) || $generatedAt === '') {
            // 历史支付单没有生成时间，退化为按下单时间判断。
            return $payment->created_at?->copy()->addMinutes(100)->isPast() ?? false;
        }
        try {
            return Carbon::parse($generatedAt)->addMinutes(100)->isPast();
        } catch (Throwable) {
            return false;
        }
    }

    /** 只有渠道确认关单后才能本地关闭；关单异常必须中止调用方事务，禁止换渠道扣款。 */
    private function closeStale(Payment $payment): void
    {
        $this->gateways->for($payment->channel)->close($payment);
        $payment->update(['status' => 'closed']);
        $this->attempt($payment, 'closed', ['reason' => 'client_payload_expired'], null);
    }

    /** 支付配置或密钥变更后，关闭旧的待支付单，避免复用失效的调起参数。 */
    public function closePendingForChannel(string $channel): int
    {
        $payments = Payment::query()
            ->where('channel', $channel)
            ->where('status', 'pending')
            ->whereNotNull('client_payload')
            ->latest('id')
            ->limit(50)
            ->get();
        foreach ($payments as $payment) {
            $this->closeStale($payment);
        }

        return $payments->count();
    }

    private function newPayment(Order $order, User $user, string $channel, string $scene, string $hash): Payment
    {
        return Payment::query()->create(['payment_no' => 'P'.now()->format('YmdHis').strtoupper(Str::random(10)), 'order_id' => $order->id, 'user_id' => $user->id, 'channel' => $channel, 'scene' => $scene, 'cash_amount' => $order->payable_cash_amount, 'status' => $channel === 'wallet' ? 'processing' : 'pending', 'idempotency_key_hash' => $hash, 'expires_at' => $order->expires_at]);
    }

    private function attempt(Payment $payment, string $status, array $request, ?array $response, ?Throwable $error = null): void
    {
        DB::table('payment_attempts')->insert(['payment_id' => $payment->id, 'attempt_no' => DB::table('payment_attempts')->where('payment_id', $payment->id)->count() + 1, 'status' => $status, 'request_summary' => json_encode($request), 'response_summary' => $response ? json_encode($response) : null, 'error_code' => $error ? class_basename($error) : null, 'error_message' => $error ? Str::limit($error->getMessage(), 500) : null, 'created_at' => now(), 'updated_at' => now()]);
    }
}
