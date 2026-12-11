<?php

namespace Tests\Unit\Course;

use App\Models\User;
use App\Modules\Account\Models\UserAssetAccount;
use App\Modules\Assets\Services\AssetLedgerService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseCategory;
use App\Modules\Course\Models\CourseChapter;
use App\Modules\Course\Models\CourseEnrollment;
use App\Modules\Course\Models\CourseLesson;
use App\Modules\Course\Models\CoursePackage;
use App\Modules\Course\Models\CoursePackageEnrollment;
use App\Modules\Course\Models\CoursePackageItem;
use App\Modules\Course\Services\CoursePackageAdminService;
use App\Modules\Course\Services\CoursePackageCatalogService;
use App\Modules\Course\Services\CoursePackageEnrollmentService;
use App\Modules\Payment\Models\Payment;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * 课程包服务层单元测试：直接调用 Service，覆盖报名、支付完成、取消退款与后台校验。
 */
class CoursePackageServiceTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    private User $tutor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->campus = Campus::query()->firstOrFail();
        $this->tutor = $this->makeUser('13900000501');
    }

    public function test_free_package_enrollment_is_idempotent_and_unlocks_courses_once(): void
    {
        $student = $this->makeUser('13900000502');
        $first = $this->course('课程包单元课程一');
        $second = $this->course('课程包单元课程二');
        $package = $this->package([], [$first, $second]);

        $service = app(CoursePackageEnrollmentService::class);
        $created = $service->enroll($student, $package, 'unit-package-free-key-1');
        $repeated = $service->enroll($student, $package, 'unit-package-free-key-1');

        $this->assertSame($created['enrollment']['id'], $repeated['enrollment']['id']);
        $this->assertSame('active', $created['enrollment']['status']);
        $this->assertSame(1, $this->packageEnrollments($student));
        $this->assertSame(2, CourseEnrollment::query()
            ->where('user_id', $student->id)
            ->where('source', CourseEnrollment::SOURCE_PACKAGE)
            ->count());
        $this->assertSame(1, (int) $package->fresh()->student_count);
        $this->assertSame(1, (int) $first->fresh()->student_count);
        $this->assertSame(1, (int) $second->fresh()->student_count);
    }

    public function test_points_package_deducts_points_and_cancel_refunds(): void
    {
        $student = $this->makeUser('13900000503');
        $course = $this->course('积分课程包课程');
        $package = $this->package([
            'access_type' => CoursePackage::ACCESS_PAID,
            'sale_type' => CoursePackage::SALE_POINTS,
            'points_price' => 80,
        ], [$course]);

        app(AssetLedgerService::class)->grantPoints($student, 100, 'test_grant', 'unit-package-test', '单元测试发放', 'unit-package-grant-1');

        $service = app(CoursePackageEnrollmentService::class);
        $created = $service->enroll($student, $package, 'unit-package-points-key-1');

        $this->assertSame('points', $created['enrollment']['source']);
        $this->assertSame(20, (int) $this->points($student));

        $enrollment = CoursePackageEnrollment::query()->where('public_id', $created['enrollment']['id'])->firstOrFail();
        $service->cancel($student, $enrollment);

        $this->assertSame(100, (int) $this->points($student));
        $this->assertSame(0, CourseEnrollment::query()
            ->where('user_id', $student->id)
            ->where('status', CourseEnrollment::STATUS_ACTIVE)
            ->count());
        $this->assertSame(0, (int) $package->fresh()->student_count);
    }

    public function test_permission_package_rejects_user_without_required_rule(): void
    {
        $student = $this->makeUser('13900000504');
        $package = $this->package([
            'access_type' => CoursePackage::ACCESS_PERMISSION,
            'access_rules' => ['real_name_verified'],
        ], [$this->course('权限课程包单元课程')]);

        try {
            app(CoursePackageEnrollmentService::class)->enroll($student, $package, 'unit-package-permission-key-1');
            $this->fail('未满足准入条件时不应创建课程包报名。');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('package', $exception->errors());
        }

        $this->assertSame(0, $this->packageEnrollments($student));
    }

    public function test_payment_completion_validates_amount_then_unlocks_courses(): void
    {
        $student = $this->makeUser('13900000505');
        $course = $this->course('待支付课程包课程');
        $package = $this->package([
            'access_type' => CoursePackage::ACCESS_PAID,
            'sale_type' => CoursePackage::SALE_CASH,
            'price_cents' => 12000,
        ], [$course]);

        $enrollment = CoursePackageEnrollment::query()->create([
            'campus_id' => $this->campus->id,
            'package_id' => $package->id,
            'user_id' => $student->id,
            'source' => CoursePackageEnrollment::SOURCE_CASH,
            'status' => CoursePackageEnrollment::STATUS_PENDING_PAYMENT,
            'price_cents' => 12000,
            'idempotency_key_hash' => hash('sha256', 'unit-package-pending-enrollment'),
        ]);

        $service = app(CoursePackageEnrollmentService::class);

        try {
            $service->markPaidInTransaction($enrollment, 'wechat', 10000);
            $this->fail('支付金额不一致时应拒绝入账。');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('payment', $exception->errors());
        }
        $this->assertSame(CoursePackageEnrollment::STATUS_PENDING_PAYMENT, $enrollment->fresh()->status);

        $paid = $service->markPaidInTransaction($enrollment, 'wechat', 12000);

        $this->assertSame(CoursePackageEnrollment::STATUS_ACTIVE, $paid->status);
        $this->assertSame(12000, (int) $paid->paid_amount_cents);
        $this->assertSame(1, (int) $package->fresh()->student_count);
        $this->assertSame(1, CourseEnrollment::query()
            ->where('package_enrollment_id', $paid->id)
            ->where('status', CourseEnrollment::STATUS_ACTIVE)
            ->count());
    }

    public function test_admin_store_rejects_unpublished_course(): void
    {
        $draft = $this->course('草稿课程', ['status' => Course::STATUS_DRAFT]);

        $this->expectException(ValidationException::class);

        app(CoursePackageAdminService::class)->store([
            'title' => '非法课程包',
            'access_type' => 'free',
            'course_ids' => [$draft->public_id],
        ]);
    }

    public function test_admin_update_access_requires_positive_cash_price(): void
    {
        $package = $this->package([], [$this->course('后台定价课程')]);

        $this->expectException(ValidationException::class);

        app(CoursePackageAdminService::class)->updateAccess($package, [
            'access_type' => 'paid',
            'sale_type' => 'cash',
            'price_cents' => 0,
        ]);
    }

    public function test_catalog_presents_package_metadata_and_uncategorized_group(): void
    {
        $package = $this->package([
            'title' => '权限组合包',
            'access_type' => CoursePackage::ACCESS_PERMISSION,
            'access_rules' => ['tutor'],
        ], [$this->course('目录展示课程')]);

        $catalog = app(CoursePackageCatalogService::class);
        $card = $catalog->presentCard($package->fresh(), null);

        $this->assertSame('权限课程', $card['access_label']);
        $this->assertFalse($card['access_granted']);
        $this->assertSame(['已通过导师认证'], $card['access_rule_labels']);
        $this->assertStringContainsString('报名需满足', $card['access_hint']);
        $this->assertSame(1, $card['course_count']);

        $tree = $catalog->catalog($this->campus->id, null);
        $uncategorized = collect($tree['groups'])->firstWhere('category.name', '未分类');

        $this->assertNotNull($uncategorized);
        $this->assertSame($package->public_id, $uncategorized['packages'][0]['id']);
    }

    public function test_find_visible_reports_enrollment_and_chapter_summaries(): void
    {
        $student = $this->makeUser('13900000506');
        $course = $this->course('章节课程');
        $chapter = CourseChapter::query()->create(['course_id' => $course->id, 'title' => '第一章', 'sort_order' => 1]);
        CourseLesson::query()->create(['chapter_id' => $chapter->id, 'type' => CourseLesson::TYPE_VIDEO, 'title' => '第一课']);
        $category = CourseCategory::query()->create(['name' => '单元分类', 'sort_order' => 1]);
        $package = $this->package(['category_id' => $category->id], [$course]);

        app(CoursePackageEnrollmentService::class)->enroll($student, $package, 'unit-package-detail-key-1');

        $detail = app(CoursePackageCatalogService::class)->findVisible($package->public_id, $this->campus->id, $student->id);

        $this->assertTrue($detail['package']['is_enrolled']);
        $this->assertSame('active', $detail['enrollment']['status']);
        $this->assertSame('单元分类', $detail['package']['category']['name']);
        $this->assertSame('第一章', $detail['package']['courses'][0]['chapters'][0]['title']);
        $this->assertSame(1, $detail['package']['courses'][0]['chapters'][0]['lesson_count']);
    }

    public function test_admin_store_requires_cross_campus_scope_without_campus_context(): void
    {
        $course = $this->course('校区校验课程');

        try {
            app(CoursePackageAdminService::class)->store([
                'title' => '仅本校课程包',
                'access_type' => 'free',
                'course_ids' => [$course->public_id],
            ]);
            $this->fail('无校区上下文时选择仅本校可见应被拒绝。');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('visible_scope', $exception->errors());
        }
    }

    public function test_cancel_is_rejected_while_payment_in_flight(): void
    {
        $student = $this->makeUser('13900000507');
        $package = $this->package([
            'access_type' => CoursePackage::ACCESS_PAID,
            'sale_type' => CoursePackage::SALE_CASH,
            'price_cents' => 5000,
        ], [$this->course('支付中课程包课程')]);

        $enrollment = CoursePackageEnrollment::query()->create([
            'campus_id' => $this->campus->id,
            'package_id' => $package->id,
            'user_id' => $student->id,
            'source' => CoursePackageEnrollment::SOURCE_CASH,
            'status' => CoursePackageEnrollment::STATUS_PENDING_PAYMENT,
            'price_cents' => 5000,
            'idempotency_key_hash' => hash('sha256', 'unit-package-in-flight-enrollment'),
        ]);
        Payment::query()->create([
            'payment_no' => 'P-UNIT-PACKAGE-1',
            'course_package_enrollment_id' => $enrollment->id,
            'user_id' => $student->id,
            'channel' => 'wechat',
            'scene' => 'wechat-mini',
            'cash_amount' => 5000,
            'status' => 'pending',
            'idempotency_key_hash' => hash('sha256', 'unit-package-payment-1'),
            'expires_at' => now()->addMinutes(15),
        ]);

        try {
            app(CoursePackageEnrollmentService::class)->cancel($student, $enrollment);
            $this->fail('存在进行中支付时不应允许取消。');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('enrollment', $exception->errors());
        }

        $this->assertSame(CoursePackageEnrollment::STATUS_PENDING_PAYMENT, $enrollment->fresh()->status);
    }

    public function test_admin_enrollments_list_summarizes_and_exposes_user(): void
    {
        $student = $this->makeUser('13900000508');
        $package = $this->package([], [$this->course('学员列表课程')]);
        app(CoursePackageEnrollmentService::class)->enroll($student, $package, 'unit-package-admin-list-key-1');

        $result = app(CoursePackageAdminService::class)->enrollments($package, ['page' => 1, 'page_size' => 10]);

        $this->assertSame(1, $result['pagination']['total']);
        $this->assertSame(1, $result['summary']['tab_counts']['active']);
        $this->assertSame($student->phone, $result['items'][0]['user']['phone']);
        $this->assertSame('free', $result['items'][0]['source']);
    }

    private function makeUser(string $phone): User
    {
        $user = new User;
        $user->forceFill([
            'public_id' => (string) Str::ulid(),
            'nickname' => '课程包单元用户'.$phone,
            'phone' => $phone,
            'phone_hash' => hash('sha256', $phone),
            'phone_verified_at' => now(),
            'campus_id' => $this->campus->id,
            'status' => 'active',
            'grade_year' => 2025,
            'major' => '计算机科学',
        ])->save();

        return $user;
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
            'title' => '课程包单元测试',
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

    private function packageEnrollments(User $user): int
    {
        return CoursePackageEnrollment::query()->where('user_id', $user->id)->count();
    }

    private function points(User $user): int
    {
        return (int) UserAssetAccount::query()->where('user_id', $user->id)->value('points_available');
    }
}
