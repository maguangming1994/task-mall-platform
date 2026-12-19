<?php

namespace Tests\Feature\Course;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Assets\Services\AssetLedgerService;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseEnrollment;
use App\Modules\Course\Services\CourseEnrollmentService;
use App\Modules\Operations\Models\FeatureFlag;
use App\Modules\Payment\Contracts\WechatPaymentGateway;
use App\Modules\Payment\Models\Payment;
use App\Modules\Payment\Services\PaymentService;
use App\Modules\Refund\Models\Refund;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CourseEnrollmentTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    private User $tutor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seed(DatabaseSeeder::class);
        foreach (['module_course', 'module_course_apply', 'module_course_tutor'] as $code) {
            FeatureFlag::query()->updateOrCreate(['code' => $code], ['mode' => 'enabled', 'rollout_percentage' => 100]);
        }
        $this->campus = Campus::query()->firstOrFail();
        [$this->tutor] = $this->makeUser('13900000101');
    }

    public function test_free_course_enrollment_is_idempotent(): void
    {
        [$student, $token] = $this->makeUser('13900000102');
        $course = $this->course(['sale_type' => Course::SALE_FREE]);

        $first = $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'course-free-enroll-key-1'])
            ->postJson('/api/v1/courses/'.$course->public_id.'/enrollments', [])
            ->assertCreated()
            ->assertJsonPath('data.enrollment.status', 'active');

        $second = $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'course-free-enroll-key-1'])
            ->postJson('/api/v1/courses/'.$course->public_id.'/enrollments', [])
            ->assertCreated();

        $this->assertSame($first->json('data.enrollment.id'), $second->json('data.enrollment.id'));
        $this->assertSame(1, CourseEnrollment::query()->where('user_id', $student->id)->count());
        $this->assertSame(1, $course->fresh()->student_count);
    }

    public function test_points_course_deducts_points_and_rejects_when_insufficient(): void
    {
        [$student, $token] = $this->makeUser('13900000103');
        $course = $this->course(['sale_type' => Course::SALE_POINTS, 'points_price' => 50]);

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'course-points-enroll-key-1'])
            ->postJson('/api/v1/courses/'.$course->public_id.'/enrollments', [])
            ->assertStatus(422);

        app(AssetLedgerService::class)->grantPoints($student, 100, 'test_grant', 'test', '测试发放', 'course-test-grant-1');

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'course-points-enroll-key-2'])
            ->postJson('/api/v1/courses/'.$course->public_id.'/enrollments', [])
            ->assertCreated()
            ->assertJsonPath('data.enrollment.status', 'active');
    }

    public function test_cash_course_can_be_paid_with_wallet(): void
    {
        [$student, $token] = $this->makeUser('13900000104');
        $course = $this->course(['sale_type' => Course::SALE_CASH, 'price_cents' => 9900]);
        app(AssetLedgerService::class)->changeWallet($student, 20000, '测试充值', 'course-test-wallet-1');

        $created = $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'course-cash-enroll-key-1'])
            ->postJson('/api/v1/courses/'.$course->public_id.'/enrollments', ['method' => 'wallet'])
            ->assertCreated()
            ->assertJsonPath('data.enrollment.status', 'active');

        $enrollment = CourseEnrollment::query()->where('public_id', $created->json('data.enrollment.id'))->firstOrFail();
        $this->assertSame('wallet', $enrollment->payment_method);
        $this->assertSame(9900, (int) $enrollment->paid_amount_cents);
    }

    public function test_wallet_payment_is_rejected_while_online_payment_is_in_flight(): void
    {
        [$student, $token] = $this->makeUser('13900000105');
        $course = $this->course(['sale_type' => Course::SALE_CASH, 'price_cents' => 9900]);
        app(AssetLedgerService::class)->changeWallet($student, 20000, '测试充值', 'course-test-wallet-2');

        $enrollment = CourseEnrollment::query()->create([
            'campus_id' => $this->campus->id,
            'course_id' => $course->id,
            'user_id' => $student->id,
            'source' => CourseEnrollment::SOURCE_CASH,
            'status' => CourseEnrollment::STATUS_PENDING_PAYMENT,
            'price_cents' => 9900,
            'idempotency_key_hash' => hash('sha256', 'course-wallet-guard-enroll'),
        ]);
        // 模拟已存在可继续支付的微信在途单。
        Payment::query()->create([
            'payment_no' => 'P'.now()->format('YmdHis').'INFLIGHT01',
            'course_enrollment_id' => $enrollment->id,
            'user_id' => $student->id,
            'channel' => 'wechat',
            'scene' => 'wechat-mini',
            'cash_amount' => 9900,
            'status' => 'pending',
            'idempotency_key_hash' => hash('sha256', 'course-wallet-guard-payment'),
            'client_payload' => ['kind' => 'mini_program', 'generated_at' => now()->toIso8601String()],
            'expires_at' => now()->addMinutes(10),
        ]);

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'course-wallet-guard-key-1'])
            ->postJson('/api/v1/courses/'.$course->public_id.'/enrollments', ['method' => 'wallet'])
            ->assertStatus(422);

        $this->assertSame(CourseEnrollment::STATUS_PENDING_PAYMENT, $enrollment->fresh()->status);
        $this->assertSame(20000, (int) app(AssetLedgerService::class)->account($student)->wallet_available_cents);
    }

    public function test_wallet_payment_stops_when_stale_online_payment_cannot_be_closed(): void
    {
        [$student] = $this->makeUser('13900000107');
        $course = $this->course(['sale_type' => Course::SALE_CASH, 'price_cents' => 9900]);
        app(AssetLedgerService::class)->changeWallet($student, 20000, '关单失败测试充值', 'course-wallet-close-failure-topup');

        $enrollment = CourseEnrollment::query()->create([
            'campus_id' => $this->campus->id,
            'course_id' => $course->id,
            'user_id' => $student->id,
            'source' => CourseEnrollment::SOURCE_CASH,
            'status' => CourseEnrollment::STATUS_PENDING_PAYMENT,
            'price_cents' => 9900,
            'idempotency_key_hash' => hash('sha256', 'course-wallet-close-failure-enroll'),
        ]);
        $payment = Payment::query()->create([
            'payment_no' => 'P-COURSE-CLOSE-FAILURE',
            'course_enrollment_id' => $enrollment->id,
            'user_id' => $student->id,
            'channel' => 'wechat',
            'scene' => 'wechat-mini',
            'cash_amount' => 9900,
            'status' => 'processing',
            'idempotency_key_hash' => hash('sha256', 'course-wallet-close-failure-payment'),
            'client_payload' => ['kind' => 'mini_program', 'generated_at' => now()->subHours(3)->toIso8601String()],
            'expires_at' => now()->subHour(),
        ]);
        $gateway = \Mockery::mock(WechatPaymentGateway::class);
        $gateway->shouldReceive('close')->once()->andThrow(new \RuntimeException('ORDERPAID'));
        $this->app->instance(WechatPaymentGateway::class, $gateway);

        try {
            app(CourseEnrollmentService::class)->pay($student, $enrollment->fresh(), [
                'method' => 'wallet',
                'idempotency_key' => 'course-wallet-close-failure-key',
            ]);
            $this->fail('渠道关单失败时不能继续钱包扣款。');
        } catch (\RuntimeException $exception) {
            $this->assertSame('ORDERPAID', $exception->getMessage());
        }

        $this->assertSame('processing', $payment->fresh()->status);
        $this->assertSame(CourseEnrollment::STATUS_PENDING_PAYMENT, $enrollment->fresh()->status);
        $this->assertSame(20000, (int) app(AssetLedgerService::class)->account($student)->wallet_available_cents);
        $this->assertSame(0, (int) $course->fresh()->student_count);
    }

    public function test_online_payment_channel_cannot_be_switched_while_in_flight(): void
    {
        [$student, $token] = $this->makeUser('13900000106');
        $course = $this->course(['sale_type' => Course::SALE_CASH, 'price_cents' => 9900]);

        $enrollment = CourseEnrollment::query()->create([
            'campus_id' => $this->campus->id,
            'course_id' => $course->id,
            'user_id' => $student->id,
            'source' => CourseEnrollment::SOURCE_CASH,
            'status' => CourseEnrollment::STATUS_PENDING_PAYMENT,
            'price_cents' => 9900,
            'idempotency_key_hash' => hash('sha256', 'course-channel-guard-enroll'),
        ]);
        Payment::query()->create([
            'payment_no' => 'P'.now()->format('YmdHis').'INFLIGHT02',
            'course_enrollment_id' => $enrollment->id,
            'user_id' => $student->id,
            'channel' => 'wechat',
            'scene' => 'wechat-mini',
            'cash_amount' => 9900,
            'status' => 'pending',
            'idempotency_key_hash' => hash('sha256', 'course-channel-guard-payment'),
            'client_payload' => ['kind' => 'mini_program', 'generated_at' => now()->toIso8601String()],
            'expires_at' => now()->addMinutes(10),
        ]);

        // 换渠道时必须拒绝，否则旧单仍可支付，形成重复收款。
        $this->expectException(ValidationException::class);
        app(PaymentService::class)->createCoursePayment(
            $enrollment->fresh(),
            $student,
            'wechat-mini',
            'course-channel-guard-key-1',
            'saobei',
        );
    }

    public function test_admin_refund_returns_wallet_cash_course_and_cancels_enrollment(): void
    {
        [$student] = $this->makeUser('13900000108');
        $course = $this->course(['sale_type' => Course::SALE_CASH, 'price_cents' => 9900]);
        app(AssetLedgerService::class)->changeWallet($student, 20000, '退款测试充值', 'course-refund-wallet-topup');
        app(AssetLedgerService::class)->changeWallet($student, -9900, '课程报名扣款', 'course-refund-wallet-pay');
        $enrollment = CourseEnrollment::query()->create([
            'campus_id' => $this->campus->id,
            'course_id' => $course->id,
            'user_id' => $student->id,
            'source' => CourseEnrollment::SOURCE_CASH,
            'status' => CourseEnrollment::STATUS_ACTIVE,
            'price_cents' => 9900,
            'paid_amount_cents' => 9900,
            'payment_method' => 'wallet',
            'paid_at' => now(),
            'idempotency_key_hash' => hash('sha256', 'course-refund-wallet-enroll'),
        ]);
        Course::query()->whereKey($course->id)->update(['student_count' => 1]);

        $admin = $this->admin();
        $refunded = app(CourseEnrollmentService::class)->refundByAdmin($admin, $enrollment, '课程取消，退回学费。');

        $this->assertSame(CourseEnrollment::STATUS_CANCELLED, $refunded->status);
        $this->assertSame(20000, (int) app(AssetLedgerService::class)->account($student)->wallet_available_cents);
        $this->assertSame(0, (int) $course->fresh()->student_count);

        // 重复退款必须幂等，不能二次入账。
        app(CourseEnrollmentService::class)->refundByAdmin($admin, $refunded, '重复退款测试');
        $this->assertSame(20000, (int) app(AssetLedgerService::class)->account($student)->wallet_available_cents);
    }

    public function test_admin_refund_submits_provider_refund_for_online_cash_course(): void
    {
        [$student] = $this->makeUser('13900000109');
        $course = $this->course(['sale_type' => Course::SALE_CASH, 'price_cents' => 9900]);
        $enrollment = CourseEnrollment::query()->create([
            'campus_id' => $this->campus->id,
            'course_id' => $course->id,
            'user_id' => $student->id,
            'source' => CourseEnrollment::SOURCE_CASH,
            'status' => CourseEnrollment::STATUS_ACTIVE,
            'price_cents' => 9900,
            'paid_amount_cents' => 9900,
            'payment_method' => 'wechat',
            'paid_at' => now(),
            'idempotency_key_hash' => hash('sha256', 'course-refund-online-enroll'),
        ]);
        Course::query()->whereKey($course->id)->update(['student_count' => 1]);
        $payment = Payment::query()->create([
            'payment_no' => 'P-COURSE-ADMIN-REFUND',
            'course_enrollment_id' => $enrollment->id,
            'user_id' => $student->id,
            'channel' => 'wechat',
            'scene' => 'wechat-mini',
            'cash_amount' => 9900,
            'status' => 'succeeded',
            'succeeded_at' => now(),
            'idempotency_key_hash' => hash('sha256', 'course-refund-online-payment'),
            'expires_at' => now()->addMinutes(15),
        ]);
        $gateway = \Mockery::mock(WechatPaymentGateway::class);
        $gateway->shouldReceive('refund')->once()->andReturnUsing(function (Payment $paid, Refund $refund): array {
            return [
                'notification_id' => 'course-admin-refund-event-1',
                'refund_no' => $refund->refund_no,
                'provider' => 'wechat',
                'refund_state' => 'SUCCESS',
                'provider_refund_no' => 'wx-refund-'.$refund->refund_no,
                'refund_amount' => (int) $refund->refund_external_amount,
                'success_time' => now()->toIso8601String(),
            ];
        });
        $this->app->instance(WechatPaymentGateway::class, $gateway);

        $admin = $this->admin();
        $refunded = app(CourseEnrollmentService::class)->refundByAdmin($admin, $enrollment, '课程无法开课，原路退款。');

        $this->assertSame(CourseEnrollment::STATUS_CANCELLED, $refunded->status);
        $refund = Refund::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame('admin', $refund->origin);
        $this->assertSame('course_refund', $refund->reason_code);
        $this->assertSame($admin->id, (int) $refund->reviewed_by_admin_id);
        $this->assertSame('succeeded', $refund->status);
        $this->assertSame(9900, (int) $refund->refund_external_amount);
        $this->assertSame(0, (int) $course->fresh()->student_count);
    }

    private function admin(): AdminUser
    {
        return AdminUser::query()->create([
            'account' => 'course-refund-admin',
            'display_name' => 'course-refund-admin',
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
    }

    private function makeUser(string $phone): array
    {
        $user = new User;
        $user->forceFill([
            'public_id' => (string) Str::ulid(),
            'nickname' => '课程用户'.$phone,
            'phone' => $phone,
            'phone_hash' => hash('sha256', $phone),
            'phone_verified_at' => now(),
            'campus_id' => $this->campus->id,
            'status' => 'active',
            'grade_year' => 2025,
            'major' => '计算机科学',
        ])->save();

        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_fingerprint_hash' => hash('sha256', 'course-enroll-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'course-enroll-refresh-'.$phone),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        return [$user, app(AccessTokenService::class)->issue($user, $session)['token']];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function course(array $overrides = []): Course
    {
        return Course::query()->create(array_merge([
            'campus_id' => $this->campus->id,
            'tutor_id' => $this->tutor->id,
            'type' => Course::TYPE_VIDEO,
            'title' => '报名测试课程',
            'visible_scope' => Course::VISIBLE_CAMPUS,
            'status' => Course::STATUS_PUBLISHED,
            'published_at' => now(),
        ], $overrides));
    }
}
