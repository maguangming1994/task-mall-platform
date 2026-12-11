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
use App\Modules\Identity\Models\UserIdentityVerification;
use App\Modules\Operations\Models\FeatureFlag;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;
use Tests\TestCase;

class CourseAccessTest extends TestCase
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
        [$this->tutor] = $this->makeUser('13900000201');
    }

    public function test_permission_course_blocks_user_without_required_identity(): void
    {
        [$student, $token] = $this->makeUser('13900000202');
        $course = $this->course([
            'access_type' => Course::ACCESS_PERMISSION,
            'access_rules' => ['real_name_verified'],
        ]);

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'course-permission-deny-key-1'])
            ->postJson('/api/v1/courses/'.$course->public_id.'/enrollments', [])
            ->assertStatus(422);

        $this->assertSame(0, CourseEnrollment::query()->where('user_id', $student->id)->count());
    }

    public function test_permission_course_allows_eligible_user(): void
    {
        [$student, $token] = $this->makeUser('13900000203');
        $course = $this->course([
            'access_type' => Course::ACCESS_PERMISSION,
            'access_rules' => ['real_name_verified'],
        ]);

        UserIdentityVerification::query()->create([
            'user_id' => $student->id,
            'provider' => 'manual',
            'status' => 'verified',
            'real_name_masked' => '张*',
            'identity_number_masked' => '110***********1234',
            'identity_number_hash' => hash('sha256', 'course-access-test-'.$student->id),
            'verified_at' => now(),
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/courses/'.$course->public_id)
            ->assertOk()
            ->assertJsonPath('data.course.access_type', 'permission')
            ->assertJsonPath('data.course.access_granted', true);

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'course-permission-allow-key-1'])
            ->postJson('/api/v1/courses/'.$course->public_id.'/enrollments', [])
            ->assertCreated()
            ->assertJsonPath('data.enrollment.status', 'active')
            ->assertJsonPath('data.enrollment.source', 'permission');

        $this->withToken($token)
            ->getJson('/api/v1/courses/'.$course->public_id)
            ->assertOk()
            ->assertJsonPath('data.enrollment.status', 'active');
    }

    public function test_course_list_can_filter_by_access_type(): void
    {
        [, $token] = $this->makeUser('13900000204');
        $permission = $this->course([
            'access_type' => Course::ACCESS_PERMISSION,
            'access_rules' => ['tutor'],
        ]);
        $this->course(['access_type' => Course::ACCESS_FREE]);

        $this->withToken($token)
            ->getJson('/api/v1/courses?access_type=permission')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $permission->public_id)
            ->assertJsonPath('data.items.0.access_label', '权限课程');
    }

    public function test_admin_can_configure_course_access(): void
    {
        [, $adminToken] = $this->loginAdmin();
        $course = $this->course(['access_type' => Course::ACCESS_FREE]);

        $this->withToken($adminToken)
            ->putJson('/api/v1/admin/courses/'.$course->public_id.'/access', [
                'access_type' => 'permission',
            ])
            ->assertStatus(422);

        $this->withToken($adminToken)
            ->putJson('/api/v1/admin/courses/'.$course->public_id.'/access', [
                'access_type' => 'permission',
                'access_rules' => ['real_name_verified', 'tutor'],
            ])
            ->assertOk()
            ->assertJsonPath('data.course.access_type', 'permission')
            ->assertJsonPath('data.course.access_rules', ['real_name_verified', 'tutor']);

        $this->withToken($adminToken)
            ->getJson('/api/v1/admin/courses?access_type=permission')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);
    }

    public function test_cash_course_defaults_to_paid_access_type(): void
    {
        $course = $this->course([
            'sale_type' => Course::SALE_CASH,
            'price_cents' => 9900,
        ]);

        $this->assertSame(Course::ACCESS_PAID, $course->fresh()->access_type);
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
            'device_fingerprint_hash' => hash('sha256', 'course-access-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'course-access-refresh-'.$phone),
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
            'title' => '权限课程测试',
            'visible_scope' => Course::VISIBLE_CAMPUS,
            'status' => Course::STATUS_PUBLISHED,
            'published_at' => now(),
        ], $overrides));
    }

    /**
     * @return array{0: AdminUser, 1: string}
     */
    private function loginAdmin(): array
    {
        $admin = AdminUser::query()->create([
            'account' => 'course-access-admin',
            'display_name' => '课程权限管理员',
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));

        $login = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'course-access-admin',
            'password' => 'StrongPassword123!',
        ])->assertOk();

        return [$admin, $login->json('data.access_token')];
    }
}
