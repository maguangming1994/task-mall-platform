<?php

namespace Tests\Feature\Course;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\Course\Models\Course;
use App\Modules\Operations\Models\FeatureFlag;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;
use Tests\TestCase;

class CourseAdminTest extends TestCase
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
        $this->tutor = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'nickname' => '审核测试导师',
            'phone' => '13900000301',
            'phone_hash' => hash('sha256', '13900000301'),
            'phone_verified_at' => now(),
            'campus_id' => $this->campus->id,
            'status' => 'active',
        ]);
    }

    public function test_course_review_requires_remark_when_rejected_and_approve_publishes(): void
    {
        [, $adminToken] = $this->loginAdmin();
        $course = $this->pendingCourse('待审课程');

        $this->withToken($adminToken)->getJson('/api/v1/admin/courses?status=pending')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);

        $this->withToken($adminToken)->postJson('/api/v1/admin/courses/'.$course->public_id.'/review', [
            'decision' => 'reject',
        ])->assertStatus(422);

        $this->withToken($adminToken)->postJson('/api/v1/admin/courses/'.$course->public_id.'/review', [
            'decision' => 'reject',
            'remark' => '封面与课程内容不符',
        ])->assertOk()->assertJsonPath('data.course.status', 'rejected');

        $this->withToken($adminToken)->postJson('/api/v1/admin/courses/'.$course->public_id.'/review', [
            'decision' => 'approve',
        ])->assertStatus(422);

        $another = $this->pendingCourse('通过课程');
        $this->withToken($adminToken)->postJson('/api/v1/admin/courses/'.$another->public_id.'/review', [
            'decision' => 'approve',
        ])->assertOk()->assertJsonPath('data.course.status', 'published');
    }

    public function test_course_categories_crud(): void
    {
        [, $adminToken] = $this->loginAdmin();

        $created = $this->withToken($adminToken)->postJson('/api/v1/admin/course/categories', [
            'name' => '考研考证',
            'sort_order' => 1,
        ])->assertCreated()->assertJsonPath('data.category.name', '考研考证');

        $categoryId = $created->json('data.category.id');

        $this->withToken($adminToken)->getJson('/api/v1/admin/course/categories')
            ->assertOk()->assertJsonPath('data.items.0.name', '考研考证');

        $this->withToken($adminToken)->putJson('/api/v1/admin/course/categories/'.$categoryId, [
            'status' => 'disabled',
        ])->assertOk()->assertJsonPath('data.category.status', 'disabled');

        $this->withToken($adminToken)->deleteJson('/api/v1/admin/course/categories/'.$categoryId)
            ->assertOk()->assertJsonPath('data.deleted', true);
    }

    private function pendingCourse(string $title): Course
    {
        return Course::query()->create([
            'campus_id' => $this->campus->id,
            'tutor_id' => $this->tutor->id,
            'type' => Course::TYPE_VIDEO,
            'title' => $title,
            'sale_type' => Course::SALE_FREE,
            'visible_scope' => Course::VISIBLE_CAMPUS,
            'status' => Course::STATUS_PENDING,
        ]);
    }

    /**
     * @return array{0: AdminUser, 1: string}
     */
    private function loginAdmin(): array
    {
        $admin = AdminUser::query()->create([
            'account' => 'course-admin-test',
            'display_name' => '课程测试管理员',
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));

        $login = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'course-admin-test',
            'password' => 'StrongPassword123!',
        ])->assertOk();

        return [$admin, $login->json('data.access_token')];
    }
}
