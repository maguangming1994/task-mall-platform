<?php

namespace App\Modules\Course\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Assets\Services\AssetLedgerService;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseEnrollment;
use App\Modules\Payment\Models\Payment;
use App\Modules\Payment\Services\PaymentSceneChannelService;
use App\Modules\Payment\Services\PaymentService;
use App\Modules\Refund\Services\PaymentAnomalyRefundService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CourseEnrollmentService
{
    public function __construct(
        private readonly CourseCatalogService $catalog,
        private readonly CourseAccessService $access,
        private readonly AssetLedgerService $ledger,
        private readonly PaymentService $payments,
        private readonly PaymentSceneChannelService $sceneChannels,
        private readonly PaymentAnomalyRefundService $anomalyRefunds,
    ) {}

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function enroll(User $user, Course $course, string $idempotencyKey, array $options = []): array
    {
        $circleEntry = (bool) ($options['circle_entry'] ?? false);
        if ($user->campus_id === null && ! $circleEntry) {
            throw ValidationException::withMessages(['campus' => ['请先绑定学校后再报名课程。']]);
        }

        // 口令圈白名单：未绑校用户按圈子所属校区（可为空）匹配可见课程，
        // 已绑校用户仍按本人校区，避免绕过校区隔离。
        $campusId = $user->campus_id !== null
            ? (int) $user->campus_id
            : ($circleEntry ? ($options['circle_campus_id'] ?? null) : null);
        $course = $this->catalog->visibleCourse($course->public_id, $campusId);

        if (! $this->access->allows($user, $course)) {
            throw ValidationException::withMessages(['course' => [$this->access->hint($user, $course)]]);
        }

        $hash = hash('sha256', 'course-enroll:'.$course->id.':'.$user->id.':'.$idempotencyKey);

        $existing = CourseEnrollment::query()->where('idempotency_key_hash', $hash)->first();
        if ($existing !== null) {
            return ['enrollment' => $this->present($existing->load('course')), 'payment' => null];
        }

        $active = CourseEnrollment::query()
            ->where('course_id', $course->id)
            ->where('user_id', $user->id)
            ->whereIn('status', [
                CourseEnrollment::STATUS_ACTIVE,
                CourseEnrollment::STATUS_LEARNING,
                CourseEnrollment::STATUS_COMPLETED,
            ])
            ->first();
        if ($active !== null) {
            return ['enrollment' => $this->present($active->load('course')), 'payment' => null];
        }

        $pending = CourseEnrollment::query()
            ->where('course_id', $course->id)
            ->where('user_id', $user->id)
            ->where('status', CourseEnrollment::STATUS_PENDING_PAYMENT)
            ->latest('id')
            ->first();
        if ($pending !== null) {
            return $this->payPending($user, $pending, $options);
        }

        $enrollment = $course->access_type === Course::ACCESS_PERMISSION
            ? $this->createPermission($user, $course, $hash, $campusId)
            : match ($course->sale_type) {
                Course::SALE_FREE => $this->createFree($user, $course, $hash, $campusId),
                Course::SALE_POINTS => $this->createPoints($user, $course, $hash, $campusId),
                Course::SALE_CASH => $this->createCash($user, $course, $hash, $campusId),
                default => throw ValidationException::withMessages(['course' => ['课程售卖方式无效。']]),
            };

        if ($course->sale_type === Course::SALE_CASH) {
            return $this->payPending($user, $enrollment, $options);
        }

        return ['enrollment' => $this->present($enrollment->load('course')), 'payment' => null];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function pay(User $user, CourseEnrollment $enrollment, array $options): array
    {
        abort_unless($enrollment->user_id === $user->id, 404);

        return $this->payPending($user, $enrollment, $options);
    }

    public function markPaidInTransaction(CourseEnrollment $enrollment, string $channel, int $amount): CourseEnrollment
    {
        return DB::transaction(function () use ($enrollment, $channel, $amount): CourseEnrollment {
            $locked = CourseEnrollment::query()->lockForUpdate()->findOrFail($enrollment->id);
            if ($locked->status !== CourseEnrollment::STATUS_PENDING_PAYMENT) {
                return $locked;
            }
            if ($amount !== $locked->price_cents) {
                throw ValidationException::withMessages(['payment' => ['支付金额与课程价格不一致。']]);
            }

            $locked->forceFill([
                'status' => CourseEnrollment::STATUS_ACTIVE,
                'paid_amount_cents' => $amount,
                'payment_method' => $channel,
                'paid_at' => now(),
            ])->save();

            Course::query()->withoutGlobalScope('campus_context')
                ->whereKey($locked->course_id)
                ->increment('student_count');

            return $locked->fresh();
        });
    }

    public function cancel(User $user, CourseEnrollment $enrollment): CourseEnrollment
    {
        abort_unless($enrollment->user_id === $user->id, 404);

        if ($enrollment->status === CourseEnrollment::STATUS_CANCELLED) {
            return $enrollment;
        }

        $canCancel = $enrollment->status === CourseEnrollment::STATUS_PENDING_PAYMENT
            || (in_array($enrollment->status, [CourseEnrollment::STATUS_ACTIVE, CourseEnrollment::STATUS_LEARNING], true)
                && $enrollment->progress === 0
                && in_array($enrollment->source, [CourseEnrollment::SOURCE_FREE, CourseEnrollment::SOURCE_POINTS, CourseEnrollment::SOURCE_PERMISSION], true));

        if (! $canCancel) {
            throw ValidationException::withMessages([
                'enrollment' => [$enrollment->source === CourseEnrollment::SOURCE_CASH
                    ? '现金课程暂不支持退款，请联系客服处理。'
                    : '课程已开始学习，暂不支持取消。'],
            ]);
        }

        DB::transaction(function () use ($user, $enrollment): void {
            $locked = CourseEnrollment::query()->lockForUpdate()->findOrFail($enrollment->id);
            $wasActive = in_array($locked->status, [CourseEnrollment::STATUS_ACTIVE, CourseEnrollment::STATUS_LEARNING], true);

            $locked->forceFill([
                'status' => CourseEnrollment::STATUS_CANCELLED,
                'cancelled_at' => now(),
            ])->save();

            if ($wasActive) {
                Course::query()->withoutGlobalScope('campus_context')
                    ->whereKey($locked->course_id)
                    ->where('student_count', '>', 0)
                    ->decrement('student_count');
            }

            if ($locked->source === CourseEnrollment::SOURCE_POINTS) {
                $points = (int) Course::query()->withoutGlobalScope('campus_context')
                    ->whereKey($locked->course_id)
                    ->value('points_price');
                if ($points > 0) {
                    $this->ledger->grantPoints(
                        $user,
                        $points,
                        'course_cancel_refund',
                        $locked->public_id,
                        '课程取消退回积分。',
                        'course-cancel-refund:'.$locked->public_id,
                    );
                }
            }
        });

        return $enrollment->fresh();
    }

    /**
     * 管理员为现金报名退款：钱包报名原路退回余额，线上支付走系统退款通道，
     * 退款后取消报名并释放课程人数。重复调用不会重复退款。
     */
    public function refundByAdmin(AdminUser $admin, CourseEnrollment $enrollment, string $reason): CourseEnrollment
    {
        $payment = null;
        if ($enrollment->source === CourseEnrollment::SOURCE_CASH && $enrollment->payment_method !== 'wallet') {
            $payment = Payment::query()
                ->where('course_enrollment_id', $enrollment->id)
                ->where('status', 'succeeded')
                ->latest('id')
                ->first();
            if ($payment === null) {
                throw ValidationException::withMessages(['enrollment' => ['未找到该报名的成功支付单，无法原路退款。']]);
            }
        }

        $refunded = DB::transaction(function () use ($admin, $enrollment): CourseEnrollment {
            $locked = CourseEnrollment::query()->lockForUpdate()->findOrFail($enrollment->id);
            if ($locked->status === CourseEnrollment::STATUS_CANCELLED) {
                return $locked;
            }
            if ($locked->source !== CourseEnrollment::SOURCE_CASH
                || ! in_array($locked->status, [CourseEnrollment::STATUS_ACTIVE, CourseEnrollment::STATUS_LEARNING], true)) {
                throw ValidationException::withMessages(['enrollment' => ['仅已支付的现金报名可以退款。']]);
            }
            if ((int) $locked->paid_amount_cents < 1) {
                throw ValidationException::withMessages(['enrollment' => ['该报名没有可退金额。']]);
            }

            if ($locked->payment_method === 'wallet') {
                $this->ledger->changeWallet(
                    User::query()->findOrFail($locked->user_id),
                    (int) $locked->paid_amount_cents,
                    '课程报名退款：'.$locked->public_id,
                    'course-admin-refund:'.$locked->public_id,
                    $admin,
                    'course',
                );
            }

            $locked->forceFill([
                'status' => CourseEnrollment::STATUS_CANCELLED,
                'cancelled_at' => now(),
            ])->save();
            Course::query()->withoutGlobalScope('campus_context')
                ->whereKey($locked->course_id)
                ->where('student_count', '>', 0)
                ->decrement('student_count');

            return $locked->fresh();
        });

        // 线上支付在事务外提交渠道退款：退款单已落库且可重试，不阻塞报名取消结果。
        if ($payment !== null) {
            $this->anomalyRefunds->refund($payment, 'course_refund', $reason, $admin);
        }

        return $refunded;
    }

    /**
     * @return array<string, mixed>
     */
    public function mine(User $user, ?string $status = null): array
    {
        $query = CourseEnrollment::query()
            ->where('user_id', $user->id)
            ->with('course.category', 'course.tutor')
            ->latest('id');

        if ($status === 'learning') {
            $query->whereIn('status', [CourseEnrollment::STATUS_ACTIVE, CourseEnrollment::STATUS_LEARNING]);
        } elseif ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        return $query->limit(100)->get()->map(fn (CourseEnrollment $item) => $this->present($item))->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(CourseEnrollment $enrollment): array
    {
        return [
            'id' => $enrollment->public_id,
            'status' => $enrollment->status,
            'source' => $enrollment->source,
            'progress' => $enrollment->progress,
            'price_cents' => $enrollment->price_cents,
            'paid_amount_cents' => $enrollment->paid_amount_cents,
            'payment_method' => $enrollment->payment_method,
            'paid_at' => $enrollment->paid_at?->toIso8601String(),
            'completed_at' => $enrollment->completed_at?->toIso8601String(),
            'created_at' => $enrollment->created_at?->toIso8601String(),
            'course' => $enrollment->course ? $this->catalog->presentCard($enrollment->course) : null,
        ];
    }

    private function createFree(User $user, Course $course, string $hash, ?int $campusId): CourseEnrollment
    {
        return DB::transaction(function () use ($user, $course, $hash, $campusId): CourseEnrollment {
            $enrollment = CourseEnrollment::query()->create([
                'campus_id' => $campusId,
                'course_id' => $course->id,
                'user_id' => $user->id,
                'source' => CourseEnrollment::SOURCE_FREE,
                'status' => CourseEnrollment::STATUS_ACTIVE,
                'price_cents' => 0,
                'paid_amount_cents' => 0,
                'payment_method' => 'free',
                'paid_at' => now(),
                'idempotency_key_hash' => $hash,
            ]);
            Course::query()->withoutGlobalScope('campus_context')->whereKey($course->id)->increment('student_count');

            return $enrollment;
        });
    }

    private function createPermission(User $user, Course $course, string $hash, ?int $campusId): CourseEnrollment
    {
        return DB::transaction(function () use ($user, $course, $hash, $campusId): CourseEnrollment {
            $enrollment = CourseEnrollment::query()->create([
                'campus_id' => $campusId,
                'course_id' => $course->id,
                'user_id' => $user->id,
                'source' => CourseEnrollment::SOURCE_PERMISSION,
                'status' => CourseEnrollment::STATUS_ACTIVE,
                'price_cents' => 0,
                'paid_amount_cents' => 0,
                'payment_method' => 'permission',
                'paid_at' => now(),
                'idempotency_key_hash' => $hash,
            ]);
            Course::query()->withoutGlobalScope('campus_context')->whereKey($course->id)->increment('student_count');

            return $enrollment;
        });
    }

    private function createPoints(User $user, Course $course, string $hash, ?int $campusId): CourseEnrollment
    {
        if ((int) $course->points_price <= 0) {
            throw ValidationException::withMessages(['course' => ['该课程积分价格未配置。']]);
        }

        return DB::transaction(function () use ($user, $course, $hash, $campusId): CourseEnrollment {
            $this->ledger->debitPoints(
                $user,
                (int) $course->points_price,
                '课程报名：'.$course->title,
                'course-enroll-points:'.$course->public_id.':'.$user->id,
                null,
                'course',
            );

            $enrollment = CourseEnrollment::query()->create([
                'campus_id' => $campusId,
                'course_id' => $course->id,
                'user_id' => $user->id,
                'source' => CourseEnrollment::SOURCE_POINTS,
                'status' => CourseEnrollment::STATUS_ACTIVE,
                'price_cents' => 0,
                'paid_amount_cents' => 0,
                'payment_method' => 'points',
                'paid_at' => now(),
                'idempotency_key_hash' => $hash,
            ]);
            Course::query()->withoutGlobalScope('campus_context')->whereKey($course->id)->increment('student_count');

            return $enrollment;
        });
    }

    private function createCash(User $user, Course $course, string $hash, ?int $campusId): CourseEnrollment
    {
        if ((int) $course->price_cents <= 0) {
            throw ValidationException::withMessages(['course' => ['该课程现金价格未配置。']]);
        }

        return CourseEnrollment::query()->create([
            'campus_id' => $campusId,
            'course_id' => $course->id,
            'user_id' => $user->id,
            'source' => CourseEnrollment::SOURCE_CASH,
            'status' => CourseEnrollment::STATUS_PENDING_PAYMENT,
            'price_cents' => (int) $course->price_cents,
            'idempotency_key_hash' => $hash,
        ]);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function payPending(User $user, CourseEnrollment $enrollment, array $options): array
    {
        if ($enrollment->status !== CourseEnrollment::STATUS_PENDING_PAYMENT) {
            return ['enrollment' => $this->present($enrollment->load('course')), 'payment' => null];
        }

        $method = (string) ($options['method'] ?? 'wechat');
        if (! in_array($method, ['wallet', 'wechat', 'saobei'], true)) {
            throw ValidationException::withMessages(['method' => ['支付方式无效。']]);
        }
        $this->sceneChannels->assertAllowed('course_enrollment', $method);
        $key = (string) ($options['idempotency_key'] ?? '');
        if (strlen($key) < 12) {
            throw ValidationException::withMessages(['idempotency_key' => ['缺少有效的 Idempotency-Key。']]);
        }

        if ($method === 'wallet') {
            $paid = DB::transaction(function () use ($user, $enrollment, $key): CourseEnrollment {
                // 与线上支付创建共用报名行锁，避免在途单检查与扣款之间被并发改写渠道。
                $locked = CourseEnrollment::query()->lockForUpdate()->findOrFail($enrollment->id);
                if ($locked->status !== CourseEnrollment::STATUS_PENDING_PAYMENT) {
                    return $locked;
                }
                if ($this->payments->resolveActiveCoursePayment($locked) !== null) {
                    throw ValidationException::withMessages([
                        'payment' => ['该课程已有进行中的线上支付，请先完成原渠道支付或等待订单过期后再试。'],
                    ]);
                }

                $this->ledger->changeWallet(
                    $user,
                    -$locked->price_cents,
                    '课程报名：'.$locked->public_id,
                    'course-wallet:'.$locked->public_id.':'.$key,
                    null,
                    'course',
                );

                return $this->markPaidInTransaction($locked, 'wallet', $locked->price_cents);
            });

            return ['enrollment' => $this->present($paid->load('course')), 'payment' => null];
        }

        $payment = $this->payments->createCoursePayment(
            $enrollment,
            $user,
            (string) ($options['scene'] ?? 'wechat-mini'),
            $key,
            $method,
        );

        return [
            'enrollment' => $this->present($enrollment->fresh()->load('course')),
            'payment' => $this->payments->present($payment),
        ];
    }
}
