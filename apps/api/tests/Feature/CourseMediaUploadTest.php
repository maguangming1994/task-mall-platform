<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseTutorProfile;
use App\Modules\Operations\Models\FeatureFlag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CourseMediaUploadTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->campus = Campus::query()->create([
            'public_id' => 'course-media-campus',
            'code' => 'CMC',
            'name' => '课程媒体测试大学',
            'catalog_type' => 'manual',
            'catalog_status' => 'listed',
            'status' => 'active',
        ]);
        FeatureFlag::query()->whereIn('code', ['module_course', 'module_course_tutor'])->update([
            'mode' => 'enabled',
            'rollout_percentage' => 100,
        ]);
    }

    public function test_only_approved_tutors_can_upload_course_media(): void
    {
        $user = User::factory()->create(['campus_id' => $this->campus->id]);

        $this->withToken($this->tokenFor($user))->post('/api/v1/course-tutor/media/assets/upload', [
            'file' => UploadedFile::fake()->image('cover.png', 800, 600),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('details.errors.tutor.0', '请先通过导师认证后再建课。');
    }

    public function test_course_media_upload_rejects_local_storage(): void
    {
        $user = User::factory()->create(['campus_id' => $this->campus->id]);
        CourseTutorProfile::query()->create([
            'user_id' => $user->id,
            'campus_id' => $this->campus->id,
            'status' => 'active',
        ]);

        $this->withToken($this->tokenFor($user))->post('/api/v1/course-tutor/media/assets/upload', [
            'file' => UploadedFile::fake()->image('cover.png', 800, 600),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('details.errors.file.0', '课程封面与视频需存放在云存储，请先在后台「存储管理」启用腾讯云 COS 或七牛 Kodo。');

        $this->assertDatabaseCount('media_assets', 0);
    }

    public function test_course_cover_rejects_local_storage_url(): void
    {
        $user = User::factory()->create(['campus_id' => $this->campus->id]);
        CourseTutorProfile::query()->create([
            'user_id' => $user->id,
            'campus_id' => $this->campus->id,
            'status' => 'active',
        ]);

        $this->withToken($this->tokenFor($user))->postJson('/api/v1/course-tutor/courses', [
            'title' => '本地封面课程',
            'cover' => '/storage/course/cover.png',
        ])->assertStatus(422)
            ->assertJsonPath('details.errors.cover.0', '课程封面与视频不能存放在本地，请重新上传到云存储。');
    }

    public function test_course_intro_is_sanitized_before_storage(): void
    {
        $user = User::factory()->create(['campus_id' => $this->campus->id]);
        CourseTutorProfile::query()->create([
            'user_id' => $user->id,
            'campus_id' => $this->campus->id,
            'status' => 'active',
        ]);

        $created = $this->withToken($this->tokenFor($user))->postJson('/api/v1/course-tutor/courses', [
            'title' => 'XSS 测试课程',
            'intro' => '<p>正常介绍</p><img src=x onerror="alert(1)"><script>alert(2)</script>',
        ])->assertCreated()->json('data.course');

        $course = Course::query()->where('public_id', $created['id'])->firstOrFail();
        $this->assertStringContainsString('<p>正常介绍</p>', (string) $course->intro);
        $this->assertStringNotContainsString('onerror', (string) $course->intro);
        $this->assertStringNotContainsString('<script', (string) $course->intro);
    }

    private function tokenFor(User $user): string
    {
        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_fingerprint_hash' => hash('sha256', 'course-media-'.$user->id),
            'client_platform' => 'h5_browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'course-media-refresh-'.$user->id),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        return app(AccessTokenService::class)->issue($user, $session)['token'];
    }
}
