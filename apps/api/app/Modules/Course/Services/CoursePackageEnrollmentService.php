<?php

namespace App\Modules\Course\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Assets\Services\AssetLedgerService;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseEnrollment;
use App\Modules\Course\Models\CoursePackage;
use App\Modules\Course\Models\CoursePackageEnrollment;
use App\Modules\Payment\Models\Payment;
use App\Modules\Payment\Services\PaymentSceneChannelService;
use App\Modules\Payment\Services\PaymentService;
use App\Modules\Refund\Services\PaymentAnomalyRefundService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CoursePackageEnrollmentService
{
    public function __construct(
        private readonly CoursePackageCatalogService $catalog,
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
    public function enroll(User $user, CoursePackage $package, string $idempotencyKey, array $options = []): array
    {
        $circleEntry = (bool) ($options['circle_entry'] ?? false);
        if ($user->campus_id === null && ! $circleEntry) {
            throw ValidationException::withMessages(['campus' => ['请先绑定学校后再报名课程包。']]);
        }

        // 口令圈白名单：未绑校用户按圈子所属校区（可为空）匹配可见课程包
        $campusId = $user->campus_id !== null
            ? (int) $user->campus_id
            : ($circleEntry ? ($options['circle_campus_id'] ?? null) : null);
        $package = $this->catalog->visiblePackage($package->public_id, $campusId);

        if (! $this->access->allowsAccess($user, $package->access_type, $package->access_rules)) {
            throw ValidationException::withMessages([
                'package' => [$this->access->hintAccess($user, $package->access_type, $package->access_rules)],
            ]);
        }

        $hash = hash('sha256', 'course-package-enroll:'.$package->id.':'.$user->id.':'.$idempotencyKey);

        $existing = CoursePackageEnrollment::query()->where('idempotency_key_hash', $hash)->first();
        if ($existing !== null) {
            return ['enrollment' => $this->present($existing->load('package.category')), 'payment' => null];
        }

        $active = CoursePackageEnrollment::query()
            ->where('package_id', $package->id)
            ->where('user_id', $user->id)
            ->where('status', CoursePackageEnrollment::STATUS_ACTIVE)
            ->first();
        if ($active !== null) {
            return ['enrollment' => $this->present($active->load('package.category')), 'payment' => null];
        }

        $pending = CoursePackageEnrollment::query()
            ->where('package_id', $package->id)
            ->where('user_id', $user->id)
            ->where('status', CoursePackageEnrollment::STATUS_PENDING_PAYMENT)
            ->latest('id')
            ->first();
        if ($pending !== null) {
            return $this->payPending($user, $pending, $options);
        }

        try {
            $enrollment = $package->access_type === CoursePackage::ACCESS_PERMISSION
                ? $this->createActive($user, $package, $hash, CoursePackageEnrollment::SOURCE_PERMISSION, 'permission', $campusId)
                : match ($package->sale_type) {
                    CoursePackage::SALE_FREE => $this->createActive($user, $package, $hash, CoursePackageEnrollment::SOURCE_FREE, 'free', $campusId),
                    CoursePackage::SALE_POINTS => $this->createPoints($user, $package, $hash, $campusId),
                    CoursePackage::SALE_CASH => $this->createCash($user, $package, $hash, $campusId),
                    default => throw ValidationException::withMessages(['package' => ['课程包售卖方式无效。']]),
                };
        } catch (QueryException $exception) {
            // 并发报名下唯一键冲突：另一请求已创建同一报名，回查后幂等返回，避免抛出 500。
            if (! $this->isUniqueViolation($exception)) {
                throw $exception;
            }
            $created = CoursePackageEnrollment::query()->where('idempotency_key_hash', $hash)->first()
                ?? CoursePackageEnrollment::query()
                    ->where('package_id', $package->id)
                    ->where('user_id', $user->id)
                    ->latest('id')
                    ->first();
            if ($created === null) {
                throw $exception;
            }
            if ($created->status === CoursePackageEnrollment::STATUS_PENDING_PAYMENT) {
                return $this->payPending($user, $created, $options);
            }

            return ['enrollment' => $this->present($created->load('package.category')), 'payment' => null];
        }

        if ($package->sale_type === CoursePackage::SALE_CASH) {
            return $this->payPending($user, $enrollment, $options);
        }

        return ['enrollment' => $this->present($enrollment->load('package.category')), 'payment' => null];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function pay(User $user, CoursePackageEnrollment $enrollment, array $options): array
    {
        abort_unless($enrollment->user_id === $user->id, 404);

        return $this->payPending($user, $enrollment, $options);
    }

    public function markPaidInTransaction(CoursePackageEnrollment $enrollment, string $channel, int $amount): CoursePackageEnrollment
    {
        return DB::transaction(function () use ($enrollment, $channel, $amount): CoursePackageEnrollment {
            $locked = CoursePackageEnrollment::query()->lockForUpdate()->findOrFail($enrollment->id);
            if ($locked->status !== CoursePackageEnrollment::STATUS_PENDING_PAYMENT) {
                return $locked;
            }
            if ($amount !== $locked->price_cents) {
                throw ValidationException::withMessages(['payment' => ['支付金额与课程包价格不一致。']]);
            }

            $locked->forceFill([
                'status' => CoursePackageEnrollment::STATUS_ACTIVE,
                'paid_amount_cents' => $amount,
                'payment_method' => $channel,
                'paid_at' => now(),
            ])->save();

            $package = CoursePackage::query()->withoutGlobalScope('campus_context')->findOrFail($locked->package_id);
            CoursePackage::query()->withoutGlobalScope('campus_context')
                ->whereKey($package->id)
                ->increment('student_count');

            $this->unlockCourses(
                User::query()->findOrFail($locked->user_id),
                $package,
                $locked,
                $locked->campus_id !== null ? (int) $locked->campus_id : null,
            );

            return $locked->fresh();
        });
    }

    public function cancel(User $user, CoursePackageEnrollment $enrollment): CoursePackageEnrollment
    {
        abort_unless($enrollment->user_id === $user->id, 404);

        if ($enrollment->status === CoursePackageEnrollment::STATUS_CANCELLED) {
            return $enrollment;
        }

        // 已有进行中/已成功的支付时不允许取消，避免“取消后支付回调成功但课程未解锁”。
        $hasInFlightPayment = Payment::query()
            ->where('course_package_enrollment_id', $enrollment->id)
            ->whereIn('status', ['pending', 'processing', 'succeeded'])
            ->exists();
        if ($hasInFlightPayment) {
            throw ValidationException::withMessages([
                'enrollment' => ['该课程包报名已发起支付，请等待支付结果后再操作。'],
            ]);
        }

        $hasStarted = $enrollment->courseEnrollments()->where('progress', '>', 0)->exists();
        $canCancel = $enrollment->status === CoursePackageEnrollment::STATUS_PENDING_PAYMENT
            || ($enrollment->status === CoursePackageEnrollment::STATUS_ACTIVE
                && ! $hasStarted
                && in_array($enrollment->source, [
                    CoursePackageEnrollment::SOURCE_FREE,
                    CoursePackageEnrollment::SOURCE_POINTS,
                    CoursePackageEnrollment::SOURCE_PERMISSION,
                ], true));

        if (! $canCancel) {
            throw ValidationException::withMessages([
                'enrollment' => [$enrollment->source === CoursePackageEnrollment::SOURCE_CASH
                    ? '现金课程包暂不支持退款，请联系客服处理。'
                    : '课程包内课程已开始学习，暂不支持取消。'],
            ]);
        }

        DB::transaction(function () use ($user, $enrollment): void {
            $locked = CoursePackageEnrollment::query()->lockForUpdate()->findOrFail($enrollment->id);
            $wasActive = $locked->status === CoursePackageEnrollment::STATUS_ACTIVE;

            $locked->forceFill([
                'status' => CoursePackageEnrollment::STATUS_CANCELLED,
                'cancelled_at' => now(),
            ])->save();

            if ($wasActive) {
                CoursePackage::query()->withoutGlobalScope('campus_context')
                    ->whereKey($locked->package_id)
                    ->where('student_count', '>', 0)
                    ->decrement('student_count');
            }

            // 级联取消包内未开始学习的单课报名，避免取消后仍能进入学习页。
            CourseEnrollment::query()
                ->where('package_enrollment_id', $locked->id)
                ->whereIn('status', [CourseEnrollment::STATUS_ACTIVE, CourseEnrollment::STATUS_LEARNING])
                ->get()
                ->each(function (CourseEnrollment $courseEnrollment): void {
                    $courseEnrollment->forceFill([
                        'status' => CourseEnrollment::STATUS_CANCELLED,
                        'cancelled_at' => now(),
                    ])->save();
                    Course::query()->withoutGlobalScope('campus_context')
                        ->whereKey($courseEnrollment->course_id)
                        ->where('student_count', '>', 0)
                        ->decrement('student_count');
                });

            if ($locked->source === CoursePackageEnrollment::SOURCE_POINTS) {
                $points = (int) CoursePackage::query()->withoutGlobalScope('campus_context')
                    ->whereKey($locked->package_id)
                    ->value('points_price');
                if ($points > 0) {
                    $this->ledger->grantPoints(
                        $user,
                        $points,
                        'course_package_cancel_refund',
                        $locked->public_id,
                        '课程包取消退回积分。',
                        'course-package-cancel-refund:'.$locked->public_id,
                    );
                }
            }
        });

        return $enrollment->fresh();
    }

    /**
     * 管理员为现金课程包报名退款：钱包报名原路退回余额，线上支付走系统退款通道，
     * 退款后取消报名并级联取消包内单课报名。重复调用不会重复退款。
     */
    public function refundByAdmin(AdminUser $admin, CoursePackageEnrollment $enrollment, string $reason): CoursePackageEnrollment
    {
        $payment = null;
        if ($enrollment->source === CoursePackageEnrollment::SOURCE_CASH && $enrollment->payment_method !== 'wallet') {
            $payment = Payment::query()
                ->where('course_package_enrollment_id', $enrollment->id)
                ->where('status', 'succeeded')
                ->latest('id')
                ->first();
            if ($payment === null) {
                throw ValidationException::withMessages(['enrollment' => ['未找到该报名的成功支付单，无法原路退款。']]);
            }
        }

        $refunded = DB::transaction(function () use ($admin, $enrollment): CoursePackageEnrollment {
            $locked = CoursePackageEnrollment::query()->lockForUpdate()->findOrFail($enrollment->id);
            if ($locked->status === CoursePackageEnrollment::STATUS_CANCELLED) {
                return $locked;
            }
            if ($locked->source !== CoursePackageEnrollment::SOURCE_CASH
                || $locked->status !== CoursePackageEnrollment::STATUS_ACTIVE) {
                throw ValidationException::withMessages(['enrollment' => ['仅已支付的现金课程包报名可以退款。']]);
            }
            if ((int) $locked->paid_amount_cents < 1) {
                throw ValidationException::withMessages(['enrollment' => ['该报名没有可退金额。']]);
            }

            if ($locked->payment_method === 'wallet') {
                $this->ledger->changeWallet(
                    User::query()->findOrFail($locked->user_id),
                    (int) $locked->paid_amount_cents,
                    '课程包报名退款：'.$locked->public_id,
                    'course-package-admin-refund:'.$locked->public_id,
                    $admin,
                    'course',
                );
            }

            $locked->forceFill([
                'status' => CoursePackageEnrollment::STATUS_CANCELLED,
                'cancelled_at' => now(),
            ])->save();
            CoursePackage::query()->withoutGlobalScope('campus_context')
                ->whereKey($locked->package_id)
                ->where('student_count', '>', 0)
                ->decrement('student_count');

            // 级联取消包内单课报名，避免退款后学员仍能进入学习页。
            CourseEnrollment::query()
                ->where('package_enrollment_id', $locked->id)
                ->whereIn('status', [CourseEnrollment::STATUS_ACTIVE, CourseEnrollment::STATUS_LEARNING])
                ->get()
                ->each(function (CourseEnrollment $courseEnrollment): void {
                    $courseEnrollment->forceFill([
                        'status' => CourseEnrollment::STATUS_CANCELLED,
                        'cancelled_at' => now(),
                    ])->save();
                    Course::query()->withoutGlobalScope('campus_context')
                        ->whereKey($courseEnrollment->course_id)
                        ->where('student_count', '>', 0)
                        ->decrement('student_count');
                });

            return $locked->fresh();
        });

        // 线上支付在事务外提交渠道退款：退款单已落库且可重试，不阻塞报名取消结果。
        if ($payment !== null) {
            $this->anomalyRefunds->refund($payment, 'course_package_refund', $reason, $admin);
        }

        return $refunded;
    }

    /**
     * @return array<string, mixed>
     */
    public function mine(User $user, ?string $status = null): array
    {
        $query = CoursePackageEnrollment::query()
            ->where('user_id', $user->id)
            ->with('package.category')
            ->latest('id');

        if ($status === 'learning') {
            $query->where('status', CoursePackageEnrollment::STATUS_ACTIVE);
        } elseif ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        return $query->limit(100)->get()->map(fn (CoursePackageEnrollment $item) => $this->present($item))->values()->all();
    }

    /**
     * 清理超时未支付的报名单：超过 TTL 且无在途/成功支付的 pending 单置为 cancelled，
     * 避免僵尸单长期占用旧价格被后续复用。返回被取消的行数。
     */
    public function expireStalePending(int $ttlMinutes = 30): int
    {
        $cutoff = now()->subMinutes(max(1, $ttlMinutes));
        $ids = CoursePackageEnrollment::query()
            ->where('status', CoursePackageEnrollment::STATUS_PENDING_PAYMENT)
            ->where('created_at', '<', $cutoff)
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))
                ->from('payments')
                ->whereColumn('payments.course_package_enrollment_id', 'course_package_enrollments.id')
                ->whereIn('payments.status', ['pending', 'processing', 'succeeded']))
            ->pluck('id');

        $count = 0;
        foreach ($ids as $id) {
            $count += CoursePackageEnrollment::query()
                ->whereKey($id)
                ->where('status', CoursePackageEnrollment::STATUS_PENDING_PAYMENT)
                ->update([
                    'status' => CoursePackageEnrollment::STATUS_CANCELLED,
                    'cancelled_at' => now(),
                ]);
        }

        return $count;
    }

    /**
     * @return array<string, mixed>
     */
    public function present(CoursePackageEnrollment $enrollment, bool $withCourses = false): array
    {
        $payload = [
            'id' => $enrollment->public_id,
            'status' => $enrollment->status,
            'source' => $enrollment->source,
            'price_cents' => $enrollment->price_cents,
            'paid_amount_cents' => $enrollment->paid_amount_cents,
            'payment_method' => $enrollment->payment_method,
            'paid_at' => $enrollment->paid_at?->toIso8601String(),
            'cancelled_at' => $enrollment->cancelled_at?->toIso8601String(),
            'created_at' => $enrollment->created_at?->toIso8601String(),
            'package' => $enrollment->package ? $this->catalog->presentCard($enrollment->package) : null,
        ];

        if ($withCourses) {
            $payload['courses'] = CourseEnrollment::query()
                ->where('package_enrollment_id', $enrollment->id)
                ->with(['course' => fn ($query) => $query->withoutGlobalScope('campus_context')])
                ->get()
                ->map(fn (CourseEnrollment $item) => $item->course ? [
                    'id' => $item->course->public_id,
                    'title' => $item->course->title,
                    'cover' => $item->course->cover,
                    'status' => $item->status,
                ] : null)
                ->filter()
                ->values()
                ->all();
        }

        return $payload;
    }

    /**
     * 包报名成功即解锁包内全部已发布课程，写入 source=package 的单课报名。
     */
    private function unlockCourses(User $user, CoursePackage $package, CoursePackageEnrollment $enrollment, ?int $campusId): void
    {
        $courses = $package->courses()->withoutGlobalScope('campus_context')->where('status', Course::STATUS_PUBLISHED)->get();

        foreach ($courses as $course) {
            $exists = CourseEnrollment::query()
                ->where('course_id', $course->id)
                ->where('user_id', $user->id)
                ->whereIn('status', [
                    CourseEnrollment::STATUS_ACTIVE,
                    CourseEnrollment::STATUS_LEARNING,
                    CourseEnrollment::STATUS_COMPLETED,
                ])
                ->exists();
            if ($exists) {
                continue;
            }

            CourseEnrollment::query()->create([
                'campus_id' => $campusId,
                'course_id' => $course->id,
                'package_enrollment_id' => $enrollment->id,
                'user_id' => $user->id,
                'source' => CourseEnrollment::SOURCE_PACKAGE,
                'status' => CourseEnrollment::STATUS_ACTIVE,
                'price_cents' => 0,
                'paid_amount_cents' => 0,
                'payment_method' => 'package',
                'paid_at' => now(),
                'idempotency_key_hash' => hash('sha256', 'package-unlock:'.$enrollment->id.':'.$course->id),
            ]);

            Course::query()->withoutGlobalScope('campus_context')->whereKey($course->id)->increment('student_count');
        }
    }

    private function createActive(User $user, CoursePackage $package, string $hash, string $source, string $paymentMethod, ?int $campusId): CoursePackageEnrollment
    {
        return DB::transaction(function () use ($user, $package, $hash, $source, $paymentMethod, $campusId): CoursePackageEnrollment {
            $enrollment = CoursePackageEnrollment::query()->create([
                'campus_id' => $campusId,
                'package_id' => $package->id,
                'user_id' => $user->id,
                'source' => $source,
                'status' => CoursePackageEnrollment::STATUS_ACTIVE,
                'price_cents' => 0,
                'paid_amount_cents' => 0,
                'payment_method' => $paymentMethod,
                'paid_at' => now(),
                'idempotency_key_hash' => $hash,
            ]);
            CoursePackage::query()->withoutGlobalScope('campus_context')->whereKey($package->id)->increment('student_count');
            $this->unlockCourses($user, $package, $enrollment, $campusId);

            return $enrollment;
        });
    }

    private function createPoints(User $user, CoursePackage $package, string $hash, ?int $campusId): CoursePackageEnrollment
    {
        if ((int) $package->points_price <= 0) {
            throw ValidationException::withMessages(['package' => ['该课程包积分价格未配置。']]);
        }

        return DB::transaction(function () use ($user, $package, $hash, $campusId): CoursePackageEnrollment {
            $this->ledger->debitPoints(
                $user,
                (int) $package->points_price,
                '课程包报名：'.$package->title,
                'course-package-enroll-points:'.$package->public_id.':'.$user->id,
                null,
                'course',
            );

            return $this->createActive($user, $package, $hash, CoursePackageEnrollment::SOURCE_POINTS, 'points', $campusId);
        });
    }

    private function createCash(User $user, CoursePackage $package, string $hash, ?int $campusId): CoursePackageEnrollment
    {
        if ((int) $package->price_cents <= 0) {
            throw ValidationException::withMessages(['package' => ['该课程包现金价格未配置。']]);
        }

        return CoursePackageEnrollment::query()->create([
            'campus_id' => $campusId,
            'package_id' => $package->id,
            'user_id' => $user->id,
            'source' => CoursePackageEnrollment::SOURCE_CASH,
            'status' => CoursePackageEnrollment::STATUS_PENDING_PAYMENT,
            'price_cents' => (int) $package->price_cents,
            'idempotency_key_hash' => $hash,
        ]);
    }

    /** 是否为唯一键冲突（MySQL 1062 / SQLite 19 / SQLSTATE 23000、23505）。 */
    private function isUniqueViolation(QueryException $exception): bool
    {
        if (in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
            return true;
        }
        $driverCode = $exception->errorInfo[1] ?? null;

        return in_array($driverCode, [1062, 19], true);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function payPending(User $user, CoursePackageEnrollment $enrollment, array $options): array
    {
        if ($enrollment->status !== CoursePackageEnrollment::STATUS_PENDING_PAYMENT) {
            return ['enrollment' => $this->present($enrollment->load('package.category')), 'payment' => null];
        }

        $method = (string) ($options['method'] ?? 'wechat');
        if (! in_array($method, ['wallet', 'wechat', 'saobei'], true)) {
            throw ValidationException::withMessages(['method' => ['支付方式无效。']]);
        }
        $this->sceneChannels->assertAllowed('course_package', $method);
        $key = (string) ($options['idempotency_key'] ?? '');
        if (strlen($key) < 12) {
            throw ValidationException::withMessages(['idempotency_key' => ['缺少有效的 Idempotency-Key。']]);
        }

        if ($method === 'wallet') {
            $paid = DB::transaction(function () use ($user, $enrollment, $key): CoursePackageEnrollment {
                // 与线上支付创建共用报名行锁，避免在途单检查与扣款之间被并发改写渠道。
                $locked = CoursePackageEnrollment::query()->lockForUpdate()->findOrFail($enrollment->id);
                if ($locked->status !== CoursePackageEnrollment::STATUS_PENDING_PAYMENT) {
                    return $locked;
                }
                if ($this->payments->resolveActiveCoursePackagePayment($locked) !== null) {
                    throw ValidationException::withMessages([
                        'payment' => ['该课程包已有进行中的线上支付，请先完成原渠道支付或等待订单过期后再试。'],
                    ]);
                }

                $this->ledger->changeWallet(
                    $user,
                    -$locked->price_cents,
                    '课程包报名：'.$locked->public_id,
                    'course-package-wallet:'.$locked->public_id.':'.$key,
                    null,
                    'course',
                );

                return $this->markPaidInTransaction($locked, 'wallet', $locked->price_cents);
            });

            return ['enrollment' => $this->present($paid->load('package.category'), true), 'payment' => null];
        }

        $payment = $this->payments->createCoursePackagePayment(
            $enrollment,
            $user,
            (string) ($options['scene'] ?? 'wechat-mini'),
            $key,
            $method,
        );

        return [
            'enrollment' => $this->present($enrollment->fresh()->load('package.category')),
            'payment' => $this->payments->present($payment),
        ];
    }
}
