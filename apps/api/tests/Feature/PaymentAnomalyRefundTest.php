<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Assets\Models\WalletRecharge;
use App\Modules\Campus\Models\Campus;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseEnrollment;
use App\Modules\Course\Services\CourseEnrollmentService;
use App\Modules\Payment\Contracts\WechatPaymentGateway;
use App\Modules\Payment\Models\Payment;
use App\Modules\Payment\Services\PaymentNotificationService;
use App\Modules\Refund\Models\Refund;
use App\Modules\Refund\Services\RefundService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * 非订单类支付「已扣款但业务无法交付」时的自动原路退款回归测试。
 */
class PaymentAnomalyRefundTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    private FakeAnomalyRefundGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->campus = Campus::query()->firstOrFail();
        $this->gateway = new FakeAnomalyRefundGateway;
        $this->app->instance(WechatPaymentGateway::class, $this->gateway);
    }

    public function test_cancelled_course_enrollment_payment_is_refunded_automatically(): void
    {
        $enrollment = $this->enrollment(CourseEnrollment::STATUS_CANCELLED);
        $payment = $this->pendingPayment($enrollment);

        $this->notify($payment, 'notify-anomaly-cancelled');

        $refund = Refund::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame('system', $refund->origin);
        $this->assertNull($refund->order_id);
        $this->assertSame('system_anomaly', $refund->service_type);
        $this->assertSame('enrollment_cancelled', $refund->reason_code);
        $this->assertSame(9900, (int) $refund->refund_external_amount);
        $this->assertSame('processing', $refund->status);
        $this->assertLessThanOrEqual(40, strlen((string) $refund->refund_no));
        $this->assertSame(1, $this->gateway->refundCalls);
        $this->assertDatabaseHas('refund_components', [
            'refund_id' => $refund->id,
            'component_type' => 'external',
            'amount' => 9900,
            'status' => 'processing',
        ]);
        $this->assertSame('succeeded', $payment->fresh()->status);
        $this->assertSame(CourseEnrollment::STATUS_CANCELLED, $enrollment->fresh()->status);
        $this->assertNull($enrollment->fresh()->paid_at);
    }

    public function test_second_payment_for_same_enrollment_is_refunded_and_keeps_enrollment_active(): void
    {
        $enrollment = $this->enrollment(CourseEnrollment::STATUS_PENDING_PAYMENT);
        $first = $this->pendingPayment($enrollment);
        $this->notify($first, 'notify-anomaly-duplicate-a');

        $this->assertSame(CourseEnrollment::STATUS_ACTIVE, $enrollment->fresh()->status);
        $this->assertSame(0, Refund::query()->count());

        // 同一报名第二笔支付成功属于重复收款，必须自动退回且不影响已有报名。
        $second = $this->pendingPayment($enrollment);
        $this->notify($second, 'notify-anomaly-duplicate-b');

        $refund = Refund::query()->where('payment_id', $second->id)->firstOrFail();
        $this->assertSame('duplicate_payment', $refund->reason_code);
        $this->assertSame(9900, (int) $refund->refund_external_amount);
        $this->assertSame(1, Refund::query()->count());
        $this->assertSame(1, $this->gateway->refundCalls);

        $fresh = $enrollment->fresh();
        $this->assertSame(CourseEnrollment::STATUS_ACTIVE, $fresh->status);
        $this->assertSame(9900, (int) $fresh->paid_amount_cents);
        $this->assertSame('wechat', $fresh->payment_method);
        $this->assertSame(1, (int) Course::query()->withoutGlobalScope('campus_context')->whereKey($fresh->course_id)->value('student_count'));
        $this->assertSame('succeeded', $second->fresh()->status);
    }

    public function test_late_success_for_closed_course_payment_is_refunded_without_duplicate_delivery(): void
    {
        $enrollment = $this->enrollment(CourseEnrollment::STATUS_PENDING_PAYMENT);
        app(CourseEnrollmentService::class)->markPaidInTransaction($enrollment, 'wallet', 9900);
        $payment = $this->pendingPayment($enrollment);
        $payment->update(['status' => 'closed', 'closed_at' => now()]);

        // 本地关单不代表渠道未收款：迟到 SUCCESS 必须登记实收并退款，不能重复交付课程。
        $this->notify($payment, 'notify-anomaly-late-closed-success');

        $refund = Refund::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame('late_success_after_close', $refund->reason_code);
        $this->assertSame(9900, (int) $refund->refund_external_amount);
        $this->assertSame('succeeded', $payment->fresh()->status);
        $this->assertNull($payment->fresh()->closed_at);
        $this->assertSame(CourseEnrollment::STATUS_ACTIVE, $enrollment->fresh()->status);
        $this->assertSame('wallet', $enrollment->fresh()->payment_method);
        $this->assertSame(1, (int) Course::query()->withoutGlobalScope('campus_context')->whereKey($enrollment->course_id)->value('student_count'));
        $this->assertSame('processed', DB::table('payment_notifications')->where('notification_id', 'notify-anomaly-late-closed-success')->value('status'));
    }

    public function test_repeated_payment_notification_creates_only_one_refund(): void
    {
        $enrollment = $this->enrollment(CourseEnrollment::STATUS_CANCELLED);
        $payment = $this->pendingPayment($enrollment);

        $this->notify($payment, 'notify-anomaly-idempotent');
        $this->notify($payment, 'notify-anomaly-idempotent');
        $this->notify($payment, 'notify-anomaly-idempotent-other-event');

        $this->assertSame(1, Refund::query()->where('payment_id', $payment->id)->count());
        $this->assertSame(1, $this->gateway->refundCalls);
        $this->assertSame(1, DB::table('refund_components')->count());
    }

    public function test_provider_failure_keeps_refund_retryable_and_payment_succeeded(): void
    {
        $this->gateway->failRefund = true;
        $enrollment = $this->enrollment(CourseEnrollment::STATUS_CANCELLED);
        $payment = $this->pendingPayment($enrollment);

        // 渠道异常不能中断支付回调，也不能回滚已成功的支付单。
        $this->notify($payment, 'notify-anomaly-provider-failure');

        $refund = Refund::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame('processing', $refund->status);
        $this->assertDatabaseHas('refund_components', [
            'refund_id' => $refund->id,
            'component_type' => 'external',
            'status' => 'pending_provider',
            'retry_count' => 1,
        ]);
        $this->assertSame('succeeded', $payment->fresh()->status);
        $this->assertSame(CourseEnrollment::STATUS_CANCELLED, $enrollment->fresh()->status);
        $this->assertSame('processed', DB::table('payment_notifications')->where('notification_id', 'notify-anomaly-provider-failure')->value('status'));
    }

    public function test_retry_system_command_redispatches_pending_system_refunds(): void
    {
        $this->gateway->failRefund = true;
        $enrollment = $this->enrollment(CourseEnrollment::STATUS_CANCELLED);
        $payment = $this->pendingPayment($enrollment);
        $this->notify($payment, 'notify-anomaly-retry');
        $refund = Refund::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame(1, $this->gateway->refundCalls);

        $this->gateway->failRefund = false;
        $this->artisan('refunds:retry-system')->assertSuccessful();

        $this->assertSame(2, $this->gateway->refundCalls);
        $this->assertDatabaseHas('refund_components', ['refund_id' => $refund->id, 'status' => 'processing']);

        // 已提交到渠道（processing）的退款不再重复提交，避免重复退款。
        $this->artisan('refunds:retry-system')->assertSuccessful();
        $this->assertSame(2, $this->gateway->refundCalls);
    }

    public function test_system_refund_completes_without_order_settlement_when_provider_confirms(): void
    {
        $enrollment = $this->enrollment(CourseEnrollment::STATUS_CANCELLED);
        $payment = $this->pendingPayment($enrollment);
        $this->notify($payment, 'notify-anomaly-complete');
        $refund = Refund::query()->where('payment_id', $payment->id)->firstOrFail();

        $this->gateway->refundState = 'SUCCESS';
        app(RefundService::class)->syncProviderRefund($refund->fresh());

        $completed = $refund->fresh();
        $this->assertSame('succeeded', $completed->status);
        $this->assertNotNull($completed->completed_at);
        $this->assertDatabaseHas('refund_components', ['refund_id' => $refund->id, 'status' => 'succeeded']);
    }

    public function test_admin_refund_list_tolerates_system_refund_without_order(): void
    {
        $enrollment = $this->enrollment(CourseEnrollment::STATUS_CANCELLED);
        $payment = $this->pendingPayment($enrollment);
        $this->notify($payment, 'notify-anomaly-admin-list');
        $refund = Refund::query()->where('payment_id', $payment->id)->firstOrFail();

        AdminUser::query()->create(['account' => 'anomaly-admin', 'display_name' => 'anomaly-admin', 'password' => 'AdminPassword12345!'])
            ->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));
        $token = $this->postJson('/api/v1/admin/auth/login', ['account' => 'anomaly-admin', 'password' => 'AdminPassword12345!'])
            ->assertOk()
            ->json('data.access_token');

        // 系统退款没有订单号，后台列表必须能正常返回并标记来源。
        $this->withToken($token)->getJson('/api/v1/admin/refunds')
            ->assertOk()
            ->assertJsonFragment(['refund_no' => $refund->refund_no, 'origin' => 'system', 'order_no' => null, 'payment_no' => $payment->payment_no]);
    }

    public function test_expired_wallet_recharge_payment_is_refunded_instead_of_failing_callback(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['campus_id' => $this->campus->id])->save();
        $recharge = WalletRecharge::query()->create([
            'user_id' => $user->id,
            'recharge_no' => 'R'.Str::upper(Str::random(20)),
            'method' => 'wechat',
            'amount_cents' => 5000,
            'status' => 'expired',
            'idempotency_key_hash' => hash('sha256', 'anomaly-recharge-'.Str::random(12)),
            'expires_at' => now()->subMinute(),
        ]);
        $payment = Payment::query()->create([
            'payment_no' => 'P'.Str::upper(Str::random(20)),
            'wallet_recharge_id' => $recharge->id,
            'user_id' => $user->id,
            'channel' => 'wechat',
            'scene' => 'wechat-mini',
            'cash_amount' => 5000,
            'status' => 'pending',
            'idempotency_key_hash' => hash('sha256', 'anomaly-recharge-payment-'.Str::random(12)),
            'expires_at' => now()->addMinutes(15),
        ]);

        // 充值单已过期时不能抛异常让回调失败，否则钱收了、钱包没到账也没有退款。
        $this->notify($payment, 'notify-anomaly-recharge-expired');

        $refund = Refund::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame('business_unavailable', $refund->reason_code);
        $this->assertSame(5000, (int) $refund->refund_external_amount);
        $this->assertSame('succeeded', $payment->fresh()->status);
        $this->assertSame('expired', $recharge->fresh()->status);
        $this->assertSame('processed', DB::table('payment_notifications')->where('notification_id', 'notify-anomaly-recharge-expired')->value('status'));
    }

    private function notify(Payment $payment, string $notificationId): void
    {
        app(PaymentNotificationService::class)->process([
            'provider' => 'wechat',
            'notification_id' => $notificationId,
            'event_type' => 'TRANSACTION.SUCCESS',
            'trade_state' => 'SUCCESS',
            'payment_no' => $payment->payment_no,
            'cash_amount' => (int) $payment->cash_amount,
            'provider_trade_no' => 'wx-trade-'.$payment->payment_no,
            'success_time' => now()->toIso8601String(),
            'raw_resource' => ['trade_state' => 'SUCCESS'],
        ]);
    }

    private function enrollment(string $status, int $price = 9900): CourseEnrollment
    {
        $student = User::factory()->create();
        $student->forceFill(['campus_id' => $this->campus->id])->save();
        $tutor = User::factory()->create();
        $tutor->forceFill(['campus_id' => $this->campus->id])->save();
        $course = Course::query()->create([
            'campus_id' => $this->campus->id,
            'tutor_id' => $tutor->id,
            'type' => Course::TYPE_VIDEO,
            'title' => '自动退款测试课程',
            'visible_scope' => Course::VISIBLE_CAMPUS,
            'status' => Course::STATUS_PUBLISHED,
            'sale_type' => Course::SALE_CASH,
            'price_cents' => $price,
            'published_at' => now(),
        ]);

        return CourseEnrollment::query()->create([
            'campus_id' => $this->campus->id,
            'course_id' => $course->id,
            'user_id' => $student->id,
            'source' => CourseEnrollment::SOURCE_CASH,
            'status' => $status,
            'price_cents' => $price,
            'idempotency_key_hash' => hash('sha256', 'anomaly-enroll-'.Str::random(12)),
            'cancelled_at' => $status === CourseEnrollment::STATUS_CANCELLED ? now() : null,
        ]);
    }

    private function pendingPayment(CourseEnrollment $enrollment, int $amount = 9900): Payment
    {
        return Payment::query()->create([
            'payment_no' => 'P'.Str::upper(Str::random(20)),
            'course_enrollment_id' => $enrollment->id,
            'user_id' => $enrollment->user_id,
            'channel' => 'wechat',
            'scene' => 'wechat-mini',
            'cash_amount' => $amount,
            'status' => 'pending',
            'idempotency_key_hash' => hash('sha256', 'anomaly-payment-'.Str::random(12)),
            'expires_at' => now()->addMinutes(15),
        ]);
    }
}

class FakeAnomalyRefundGateway implements WechatPaymentGateway
{
    public int $refundCalls = 0;

    public bool $failRefund = false;

    public string $refundState = 'PROCESSING';

    public function channel(): string
    {
        return 'wechat';
    }

    public function prepare(Payment $payment, User $user): array
    {
        return [];
    }

    public function parseNotification(array $headers, string $body): array
    {
        return (array) json_decode($body, true);
    }

    public function query(Payment $payment): array
    {
        return [];
    }

    public function close(Payment $payment): void {}

    public function refund(Payment $payment, Refund $refund): array
    {
        $this->refundCalls++;
        if ($this->failRefund) {
            throw new RuntimeException('微信退款接口暂时不可用');
        }

        return $this->result($refund, $this->refundState, 'submit', $payment);
    }

    public function queryRefund(Refund $refund): array
    {
        return $this->result($refund, $this->refundState, 'query');
    }

    public function parseRefundNotification(array $headers, string $body): array
    {
        return (array) json_decode($body, true);
    }

    private function result(Refund $refund, string $state, string $source, ?Payment $payment = null): array
    {
        return [
            'notification_id' => "fake-{$source}-{$refund->refund_no}-{$state}",
            'event_type' => 'REFUND.'.strtoupper($source),
            'refund_no' => $refund->refund_no,
            'provider_refund_no' => 'wx-refund-'.$refund->id,
            'refund_state' => $state,
            'refund_amount' => (int) $refund->refund_external_amount,
            'total_amount' => (int) ($payment?->cash_amount ?? $refund->refund_external_amount),
            'success_time' => $state === 'SUCCESS' ? now()->toIso8601String() : null,
            'raw_resource' => ['state' => $state],
        ];
    }
}
