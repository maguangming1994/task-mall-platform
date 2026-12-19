<?php

namespace Tests\Feature\Course;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Assets\Services\AssetLedgerService;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseCategory;
use App\Modules\Course\Models\CourseChapter;
use App\Modules\Course\Models\CourseEnrollment;
use App\Modules\Course\Models\CourseLesson;
use App\Modules\Course\Models\CoursePackage;
use App\Modules\Course\Models\CoursePackageEnrollment;
use App\Modules\Course\Models\CoursePackageItem;
use App\Modules\Course\Services\CoursePackageEnrollmentService;
use App\Modules\Identity\Models\UserIdentityVerification;
use App\Modules\Operations\Models\FeatureFlag;
use App\Modules\Payment\Models\Payment;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CoursePackageTest extends TestCase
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
        [$this->tutor] = $this->makeUser('13900000401');
    }

    public function test_free_package_enrollment_unlocks_all_courses(): void
    {
        [$student, $token] = $this->makeUser('13900000402');
        $first = $this->course('课程包课程一');
        $second = $this->course('课程包课程二');
        $package = $this->package([], [$first, $second]);

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'course-package-free-key-1'])
            ->postJson('/api/v1/course-packages/'.$package->public_id.'/enrollments', [])
            ->assertCreated()
            ->assertJsonPath('data.enrollment.status', 'active')
            ->assertJsonPath('data.enrollment.source', 'free');

        $this->assertSame(1, CoursePackageEnrollment::query()->where('user_id', $student->id)->count());
        $this->assertSame(2, CourseEnrollment::query()
            ->where('user_id', $student->id)
            ->where('source', CourseEnrollment::SOURCE_PACKAGE)
            ->count());
        $this->assertSame(1, (int) $package->fresh()->student_count);
        $this->assertSame(1, (int) $first->fresh()->student_count);
        $this->assertSame(1, (int) $second->fresh()->student_count);

        $this->withToken($token)
            ->getJson('/api/v1/course-packages/'.$package->public_id)
            ->assertOk()
            ->assertJsonPath('data.package.is_enrolled', true)
            ->assertJsonPath('data.enrollment.status', 'active');
    }

    public function test_cash_package_paid_with_wallet_unlocks_courses(): void
    {
        [$student, $token] = $this->makeUser('13900000403');
        $first = $this->course('课程包付费课程一');
        $second = $this->course('课程包付费课程二');
        $package = $this->package([
            'access_type' => CoursePackage::ACCESS_PAID,
            'sale_type' => CoursePackage::SALE_CASH,
            'price_cents' => 15000,
        ], [$first, $second]);
        app(AssetLedgerService::class)->changeWallet($student, 20000, '课程包测试充值', 'course-package-wallet-topup-1');

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'course-package-cash-key-1'])
            ->postJson('/api/v1/course-packages/'.$package->public_id.'/enrollments', ['method' => 'wallet'])
            ->assertCreated()
            ->assertJsonPath('data.enrollment.status', 'active');

        $enrollment = CoursePackageEnrollment::query()->where('user_id', $student->id)->firstOrFail();
        $this->assertSame('wallet', $enrollment->payment_method);
        $this->assertSame(15000, (int) $enrollment->paid_amount_cents);
        $this->assertSame(2, CourseEnrollment::query()
            ->where('package_enrollment_id', $enrollment->id)
            ->where('status', CourseEnrollment::STATUS_ACTIVE)
            ->count());
    }

    public function test_wallet_payment_is_rejected_while_online_payment_is_in_flight(): void
    {
        [$student, $token] = $this->makeUser('13900000431');
        $course = $this->course('课程包钱包守卫课程');
        $package = $this->package([
            'access_type' => CoursePackage::ACCESS_PAID,
            'sale_type' => CoursePackage::SALE_CASH,
            'price_cents' => 9900,
        ], [$course]);
        app(AssetLedgerService::class)->changeWallet($student, 20000, '课程包守卫测试充值', 'course-package-wallet-guard-topup');
        $walletTransactions = DB::table('wallet_transactions')->count();

        $enrollment = CoursePackageEnrollment::query()->create([
            'campus_id' => $this->campus->id,
            'package_id' => $package->id,
            'user_id' => $student->id,
            'source' => CoursePackageEnrollment::SOURCE_CASH,
            'status' => CoursePackageEnrollment::STATUS_PENDING_PAYMENT,
            'price_cents' => 9900,
            'idempotency_key_hash' => hash('sha256', 'course-package-wallet-guard-enrollment'),
        ]);

        // pending 与 processing 都属于在途支付，两种状态均应在扣款前拒绝。
        foreach (['pending', 'processing'] as $status) {
            Payment::query()->create([
                'payment_no' => 'PAY-PACKAGE-GUARD-'.strtoupper($status),
                'course_package_enrollment_id' => $enrollment->id,
                'user_id' => $student->id,
                'channel' => 'wechat',
                'scene' => 'wechat-mini',
                'cash_amount' => 9900,
                'status' => $status,
                'idempotency_key_hash' => hash('sha256', 'course-package-wallet-guard-payment-'.$status),
                'client_payload' => ['kind' => 'mini_program', 'generated_at' => now()->toIso8601String()],
                'expires_at' => now()->addMinutes(10),
            ]);

            $this->withToken($token)
                ->withHeaders(['Idempotency-Key' => 'course-package-wallet-guard-'.$status])
                ->postJson('/api/v1/course-packages/'.$package->public_id.'/enrollments', ['method' => 'wallet'])
                ->assertUnprocessable();
        }

        $this->assertSame(CoursePackageEnrollment::STATUS_PENDING_PAYMENT, $enrollment->fresh()->status);
        $this->assertSame(20000, (int) app(AssetLedgerService::class)->account($student)->wallet_available_cents);
        $this->assertSame($walletTransactions, DB::table('wallet_transactions')->count());
        $this->assertSame(0, CourseEnrollment::query()->where('package_enrollment_id', $enrollment->id)->count());
        $this->assertSame(0, (int) $package->fresh()->student_count);
        $this->assertSame(0, (int) $course->fresh()->student_count);
    }

    public function test_permission_package_blocks_ineligible_user(): void
    {
        [$student, $token] = $this->makeUser('13900000404');
        $package = $this->package([
            'access_type' => CoursePackage::ACCESS_PERMISSION,
            'access_rules' => ['real_name_verified'],
        ], [$this->course('权限课程包课程')]);

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'course-package-permission-key-1'])
            ->postJson('/api/v1/course-packages/'.$package->public_id.'/enrollments', [])
            ->assertStatus(422);

        $this->assertSame(0, CoursePackageEnrollment::query()->where('user_id', $student->id)->count());

        UserIdentityVerification::query()->create([
            'user_id' => $student->id,
            'provider' => 'manual',
            'status' => 'verified',
            'real_name_masked' => '张*',
            'identity_number_masked' => '110***********1234',
            'identity_number_hash' => hash('sha256', 'course-package-test-'.$student->id),
            'verified_at' => now(),
        ]);

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'course-package-permission-key-2'])
            ->postJson('/api/v1/course-packages/'.$package->public_id.'/enrollments', [])
            ->assertCreated()
            ->assertJsonPath('data.enrollment.source', 'permission');
    }

    public function test_cancel_free_package_cascades_course_enrollments(): void
    {
        [$student, $token] = $this->makeUser('13900000405');
        $course = $this->course('可取消课程包课程');
        $package = $this->package([], [$course]);

        $created = $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'course-package-cancel-key-1'])
            ->postJson('/api/v1/course-packages/'.$package->public_id.'/enrollments', [])
            ->assertCreated();

        $this->withToken($token)
            ->postJson('/api/v1/course-package-enrollments/'.$created->json('data.enrollment.id').'/cancel', [])
            ->assertOk()
            ->assertJsonPath('data.enrollment.status', 'cancelled');

        $this->assertSame(0, CourseEnrollment::query()
            ->where('user_id', $student->id)
            ->where('status', CourseEnrollment::STATUS_ACTIVE)
            ->count());
        $this->assertSame(0, (int) $package->fresh()->student_count);
        $this->assertSame(0, (int) $course->fresh()->student_count);
    }

    public function test_course_catalog_groups_packages_and_courses_with_chapters(): void
    {
        [, $token] = $this->makeUser('13900000406');
        $category = CourseCategory::query()->create(['name' => '考研考证', 'sort_order' => 1]);
        $course = $this->course('目录课程', ['category_id' => $category->id]);
        $chapter = CourseChapter::query()->create(['course_id' => $course->id, 'title' => '第一章', 'sort_order' => 1]);
        CourseLesson::query()->create(['chapter_id' => $chapter->id, 'type' => CourseLesson::TYPE_VIDEO, 'title' => '第一课']);
        $package = $this->package(['category_id' => $category->id, 'title' => '目录课程包'], [$course]);

        $this->withToken($token)
            ->getJson('/api/v1/course-catalog')
            ->assertOk()
            ->assertJsonPath('data.groups.0.category.name', '考研考证')
            ->assertJsonPath('data.groups.0.packages.0.id', $package->public_id)
            ->assertJsonPath('data.groups.0.courses.0.id', $course->public_id)
            ->assertJsonPath('data.groups.0.courses.0.chapters.0.title', '第一章')
            ->assertJsonPath('data.groups.0.courses.0.chapters.0.lesson_count', 1);

        $this->withToken($token)
            ->getJson('/api/v1/course-catalog?category_id='.$category->public_id)
            ->assertOk()
            ->assertJsonPath('data.groups.0.packages.0.id', $package->public_id);
    }

    public function test_admin_can_create_update_and_publish_package(): void
    {
        [, $adminToken] = $this->loginAdmin();
        $published = $this->course('已发布课程');
        $draft = $this->course('草稿课程', ['status' => Course::STATUS_DRAFT]);

        $this->withToken($adminToken)
            ->postJson('/api/v1/admin/course-packages', [
                'title' => '非法课程包',
                'access_type' => 'free',
                'course_ids' => [$draft->public_id],
            ])
            ->assertStatus(422);

        $created = $this->withToken($adminToken)
            ->postJson('/api/v1/admin/course-packages', [
                'title' => '考研冲刺课程包',
                'subtitle' => '两门课程打包',
                'access_type' => 'free',
                'visible_scope' => 'all',
                'course_ids' => [$published->public_id],
            ])
            ->assertCreated()
            ->assertJsonPath('data.package.status', 'draft')
            ->assertJsonPath('data.package.course_count', 1);

        $packageId = $created->json('data.package.id');

        $this->withToken($adminToken)
            ->putJson('/api/v1/admin/course-packages/'.$packageId.'/access', [
                'access_type' => 'paid',
                'sale_type' => 'cash',
                'price_cents' => 9900,
            ])
            ->assertOk()
            ->assertJsonPath('data.package.access_type', 'paid')
            ->assertJsonPath('data.package.price_cents', 9900);

        $this->withToken($adminToken)
            ->postJson('/api/v1/admin/course-packages/'.$packageId.'/status', ['status' => 'published'])
            ->assertOk()
            ->assertJsonPath('data.package.status', 'published');

        $this->withToken($adminToken)
            ->getJson('/api/v1/admin/course-packages?status=published')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $packageId);
    }

    public function test_admin_can_view_package_enrollments(): void
    {
        [$student, $token] = $this->makeUser('13900000407');
        $package = $this->package([], [$this->course('后台学员课程')]);
        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'course-package-admin-list-key-1'])
            ->postJson('/api/v1/course-packages/'.$package->public_id.'/enrollments', [])
            ->assertCreated();

        [, $adminToken] = $this->loginAdmin();

        $this->withToken($adminToken)
            ->getJson('/api/v1/admin/course-packages/'.$package->public_id.'/enrollments')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.summary.tab_counts.active', 1)
            ->assertJsonPath('data.items.0.user.phone', $student->phone)
            ->assertJsonPath('data.items.0.source', 'free');
    }

    public function test_admin_can_refund_cash_package_enrollment_and_close_unlocked_courses(): void
    {
        [$student, $token] = $this->makeUser('13900000440');
        $first = $this->course('退款课程一');
        $second = $this->course('退款课程二');
        $package = $this->package([
            'access_type' => CoursePackage::ACCESS_PAID,
            'sale_type' => CoursePackage::SALE_CASH,
            'price_cents' => 15000,
        ], [$first, $second]);
        app(AssetLedgerService::class)->changeWallet($student, 20000, '课程包退款测试充值', 'course-package-refund-topup');

        $enrollmentId = $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'course-package-refund-key-1'])
            ->postJson('/api/v1/course-packages/'.$package->public_id.'/enrollments', ['method' => 'wallet'])
            ->assertCreated()
            ->json('data.enrollment.id');
        $this->assertSame(5000, (int) app(AssetLedgerService::class)->account($student)->wallet_available_cents);

        [, $adminToken] = $this->loginAdmin();
        $this->withToken($adminToken)
            ->postJson('/api/v1/admin/course-package-enrollments/'.$enrollmentId.'/refund', ['reason' => '课程包调整，原路退款。'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $enrollment = CoursePackageEnrollment::query()->where('public_id', $enrollmentId)->firstOrFail();
        $this->assertSame(CoursePackageEnrollment::STATUS_CANCELLED, $enrollment->status);
        $this->assertSame(20000, (int) app(AssetLedgerService::class)->account($student)->wallet_available_cents);
        $this->assertSame(0, (int) $package->fresh()->student_count);
        $this->assertSame(0, CourseEnrollment::query()
            ->where('package_enrollment_id', $enrollment->id)
            ->whereIn('status', [CourseEnrollment::STATUS_ACTIVE, CourseEnrollment::STATUS_LEARNING])
            ->count());

        // 重复退款必须幂等，不能二次入账。
        $this->withToken($adminToken)
            ->postJson('/api/v1/admin/course-package-enrollments/'.$enrollmentId.'/refund', ['reason' => '重复退款测试。'])
            ->assertOk();
        $this->assertSame(20000, (int) app(AssetLedgerService::class)->account($student)->wallet_available_cents);
    }

    public function test_stale_pending_enrollments_are_expired_but_inflight_payments_are_protected(): void
    {
        [$student] = $this->makeUser('13900000430');
        $package = $this->package([
            'sale_type' => CoursePackage::SALE_CASH,
            'price_cents' => 9900,
            'access_type' => CoursePackage::ACCESS_FREE,
        ], [$this->course('过期清理课程')]);

        $makePending = function (string $key) use ($student, $package): CoursePackageEnrollment {
            return CoursePackageEnrollment::query()->create([
                'campus_id' => $this->campus->id,
                'package_id' => $package->id,
                'user_id' => $student->id,
                'source' => CoursePackageEnrollment::SOURCE_CASH,
                'status' => CoursePackageEnrollment::STATUS_PENDING_PAYMENT,
                'price_cents' => 9900,
                'idempotency_key_hash' => hash('sha256', $key),
            ]);
        };

        $stale = $makePending('stale-pending-key');
        $stale->forceFill(['created_at' => now()->subMinutes(45)])->save();

        // 有在途支付的超时单应受保护，不能被清理（避免支付回调成功但报名被取消）。
        $protected = $makePending('stale-with-payment-key');
        $protected->forceFill(['created_at' => now()->subMinutes(45)])->save();
        Payment::query()->create([
            'course_package_enrollment_id' => $protected->id,
            'user_id' => $student->id,
            'channel' => 'wechat',
            'scene' => 'wechat-mini',
            'cash_amount' => 9900,
            'status' => 'processing',
            'payment_no' => 'PAY-TEST-'.(string) Str::ulid(),
            'idempotency_key_hash' => hash('sha256', 'pay-protected'),
            'expires_at' => now()->addMinutes(30),
        ]);

        $recent = $makePending('recent-pending-key'); // created_at = now()

        $service = app(CoursePackageEnrollmentService::class);
        $this->assertSame(1, $service->expireStalePending(30));

        $this->assertSame(CoursePackageEnrollment::STATUS_CANCELLED, $stale->fresh()->status);
        $this->assertNotNull($stale->fresh()->cancelled_at);
        $this->assertSame(CoursePackageEnrollment::STATUS_PENDING_PAYMENT, $protected->fresh()->status);
        $this->assertSame(CoursePackageEnrollment::STATUS_PENDING_PAYMENT, $recent->fresh()->status);

        // 重复运行幂等，不产生新的取消。
        $this->assertSame(0, $service->expireStalePending(30));
    }

    private function makeUser(string $phone): array
    {
        $user = new User;
        $user->forceFill([
            'public_id' => (string) Str::ulid(),
            'nickname' => '课程包用户'.$phone,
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
            'device_fingerprint_hash' => hash('sha256', 'course-package-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'course-package-refresh-'.$phone),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        return [$user, app(AccessTokenService::class)->issue($user, $session)['token']];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function course(string $title, array $overrides = []): Course
    {
        return Course::query()->create(array_merge([
            'campus_id' => $this->campus->id,
            'tutor_id' => $this->tutor->id,
            'type' => Course::TYPE_VIDEO,
            'title' => $title,
            'visible_scope' => Course::VISIBLE_CAMPUS,
            'status' => Course::STATUS_PUBLISHED,
            'published_at' => now(),
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @param  array<int, Course>  $courses
     */
    private function package(array $overrides = [], array $courses = []): CoursePackage
    {
        $package = CoursePackage::query()->create(array_merge([
            'campus_id' => $this->campus->id,
            'title' => '课程包测试',
            'access_type' => CoursePackage::ACCESS_FREE,
            'sale_type' => CoursePackage::SALE_FREE,
            'visible_scope' => CoursePackage::VISIBLE_CAMPUS,
            'status' => CoursePackage::STATUS_PUBLISHED,
            'published_at' => now(),
        ], $overrides));

        foreach ($courses as $index => $course) {
            CoursePackageItem::query()->create([
                'package_id' => $package->id,
                'course_id' => $course->id,
                'sort_order' => ($index + 1) * 10,
            ]);
        }
        $package->forceFill(['course_count' => count($courses)])->save();

        return $package->fresh();
    }

    /**
     * @return array{0: AdminUser, 1: string}
     */
    private function loginAdmin(): array
    {
        $admin = AdminUser::query()->create([
            'account' => 'course-package-admin',
            'display_name' => '课程包管理员',
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));

        $login = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'course-package-admin',
            'password' => 'StrongPassword123!',
        ])->assertOk();

        return [$admin, $login->json('data.access_token')];
    }
}
