<?php

namespace Tests\Feature\Course;

use App\Models\User;
use App\Modules\Assets\Services\AssetLedgerService;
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

    private function makeUser(string $phone): array
    {
        $user = new User();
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
