<?php

namespace Tests\Feature\Course;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseEnrollment;
use App\Modules\Operations\Models\FeatureFlag;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;
use Tests\TestCase;

class CourseCrossCampusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seed(DatabaseSeeder::class);
        foreach (['module_course', 'module_course_apply', 'module_course_tutor'] as $code) {
            FeatureFlag::query()->updateOrCreate(['code' => $code], ['mode' => 'enabled', 'rollout_percentage' => 100]);
        }
    }

    public function test_cross_campus_course_is_visible_and_enrollment_belongs_to_student_campus(): void
    {
        $campusA = $this->campus('campus-a', 'A 大学');
        $campusB = $this->campus('campus-b', 'B 大学');

        [$tutor] = $this->makeUser('13900000001', $campusA);
        [$student, $studentToken] = $this->makeUser('13900000002', $campusB);

        $crossCourse = $this->course($campusA, $tutor, [
            'title' => '跨校公开课',
            'visible_scope' => Course::VISIBLE_ALL,
            'sale_type' => Course::SALE_FREE,
        ]);
        $localCourse = $this->course($campusA, $tutor, [
            'title' => '仅 A 校课程',
            'visible_scope' => Course::VISIBLE_CAMPUS,
            'sale_type' => Course::SALE_FREE,
        ]);

        $list = $this->withToken($studentToken)->getJson('/api/v1/courses')->assertOk();
        $ids = collect($list->json('data.items'))->pluck('id')->all();
        $this->assertContains($crossCourse->public_id, $ids);
        $this->assertNotContains($localCourse->public_id, $ids);

        $this->withToken($studentToken)->getJson('/api/v1/courses/'.$localCourse->public_id)->assertNotFound();

        $enrolled = $this->withToken($studentToken)
            ->withHeaders(['Idempotency-Key' => 'course-cross-campus-enroll-1'])
            ->postJson('/api/v1/courses/'.$crossCourse->public_id.'/enrollments', [])
            ->assertCreated()
            ->assertJsonPath('data.enrollment.status', 'active');

        $enrollment = CourseEnrollment::query()->where('public_id', $enrolled->json('data.enrollment.id'))->firstOrFail();
        $this->assertSame($campusB->id, (int) $enrollment->campus_id);
        $this->assertSame($student->id, (int) $enrollment->user_id);
        $password = Str::random(32);
        $admin = AdminUser::query()->create(['account' => 'enrollment-review', 'display_name' => '课程管理员', 'password' => $password, 'status' => 'active']);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));
        $token = $this->postJson('/api/v1/admin/auth/login', ['account' => $admin->account, 'password' => $password])
            ->assertOk()->json('data.access_token');
        $url = '/api/v1/admin/course-enrollments?course_campus=A&student_campus=B';
        $this->withToken($token)->getJson($url)->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.course_campus', 'A 大学')
            ->assertJsonPath('data.items.0.student_campus', 'B 大学')
            ->assertJsonMissingPath('data.items.0.user_id');
        $this->withToken($token)->getJson('/api/v1/admin/course-enrollments?student_campus=A')
            ->assertOk()->assertJsonCount(0, 'data.items');

    }

    private function campus(string $code, string $name): Campus
    {
        return Campus::query()->firstOrCreate(
            ['code' => $code],
            [
                'name' => $name,
                'status' => 'active',
                'catalog_type' => 'manual',
                'catalog_status' => 'manual',
            ],
        );
    }

    /**
     * @return array{0: User, 1: string}
     */
    private function makeUser(string $phone, Campus $campus): array
    {
        $user = new User;
        $user->forceFill([
            'public_id' => (string) Str::ulid(),
            'nickname' => '测试用户'.$phone,
            'phone' => $phone,
            'phone_hash' => hash('sha256', $phone),
            'phone_verified_at' => now(),
            'campus_id' => $campus->id,
            'status' => 'active',
            'grade_year' => 2025,
            'major' => '计算机科学',
        ])->save();

        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_fingerprint_hash' => hash('sha256', 'course-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'course-refresh-'.$phone),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        return [$user, app(AccessTokenService::class)->issue($user, $session)['token']];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function course(Campus $campus, User $tutor, array $overrides = []): Course
    {
        return Course::query()->create(array_merge([
            'campus_id' => $campus->id,
            'tutor_id' => $tutor->id,
            'type' => Course::TYPE_VIDEO,
            'title' => '测试课程',
            'sale_type' => Course::SALE_FREE,
            'visible_scope' => Course::VISIBLE_CAMPUS,
            'status' => Course::STATUS_PUBLISHED,
            'published_at' => now(),
        ], $overrides));
    }
}
