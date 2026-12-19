<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Circle\Models\Circle;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseChapter;
use App\Modules\Course\Models\CourseLesson;
use App\Modules\Operations\Models\FeatureFlag;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 圈内课程：列表 / 详情 / 报名进度 / 随堂笔记。
 */
class CircleCourseTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    private Circle $circle;

    private Course $course;

    private CourseLesson $lesson;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seed(DatabaseSeeder::class);
        foreach (['module_circle', 'module_course'] as $code) {
            FeatureFlag::query()->updateOrCreate(['code' => $code], ['mode' => 'enabled', 'rollout_percentage' => 100]);
        }

        $this->campus = Campus::query()->firstOrFail();
        [$tutor] = $this->makeUser('13900000301', '林小满');

        $this->circle = Circle::query()->create([
            'campus_id' => null,
            'access_mode' => Circle::ACCESS_CODE,
            'join_code' => 'COURSECIRCLE2026',
            'name' => '考研上岸自习室',
            'description' => '圈内课程测试。',
            'category' => 'study',
            'is_published' => true,
        ]);

        $this->course = Course::query()->create([
            'campus_id' => null,
            'tutor_id' => $tutor->id,
            'type' => Course::TYPE_VIDEO,
            'title' => '考研英语阅读精讲',
            'subtitle' => '系统讲解考研英语阅读核心方法。',
            'intro' => '本课程聚焦考研英语阅读，系统讲解阅读核心方法。',
            'sale_type' => Course::SALE_FREE,
            'visible_scope' => Course::VISIBLE_ALL,
            'status' => Course::STATUS_PUBLISHED,
            'published_at' => now(),
            'lesson_count' => 2,
        ]);
        $chapter = CourseChapter::query()->create([
            'course_id' => $this->course->id,
            'title' => '第 1 节 长难句拆解',
            'sort_order' => 0,
        ]);
        $this->lesson = CourseLesson::query()->create([
            'chapter_id' => $chapter->id,
            'type' => CourseLesson::TYPE_VIDEO,
            'title' => '1.1 长难句的常见结构',
            'media_url' => 'https://example.com/course.mp4',
            'duration_seconds' => 536,
            'sort_order' => 0,
        ]);
        CourseLesson::query()->create([
            'chapter_id' => $chapter->id,
            'type' => CourseLesson::TYPE_ARTICLE,
            'title' => '1.2 核心语法与识别方法',
            'content' => '核心语法讲解。',
            'duration_seconds' => 574,
            'sort_order' => 1,
        ]);
    }

    public function test_member_can_browse_circle_courses_and_read_detail(): void
    {
        [, $token] = $this->makeUser('13900000302', '圈内同学');
        $this->withToken($token)->postJson('/api/v1/circles/join-by-code', ['code' => 'COURSECIRCLE2026'])->assertOk();

        $this->withToken($token)
            ->withHeaders(['X-Circle-Id' => $this->circle->public_id])
            ->getJson("/api/v1/circles/{$this->circle->public_id}/courses")
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $this->course->public_id)
            ->assertJsonPath('data.items.0.tutor.name', '林小满')
            ->assertJsonPath('data.items.0.summary', '系统讲解考研英语阅读核心方法。')
            ->assertJsonPath('data.items.0.enrollment', null);

        $this->withToken($token)
            ->withHeaders(['X-Circle-Id' => $this->circle->public_id])
            ->getJson("/api/v1/circles/{$this->circle->public_id}/courses/{$this->course->public_id}")
            ->assertOk()
            ->assertJsonPath('data.course.title', '考研英语阅读精讲')
            ->assertJsonPath('data.course.chapters.0.title', '第 1 节 长难句拆解')
            ->assertJsonPath('data.course.chapters.0.lessons.0.id', $this->lesson->id)
            ->assertJsonPath('data.enrollment', null);
    }

    public function test_outsider_cannot_read_circle_courses(): void
    {
        [, $token] = $this->makeUser('13900000303', '圈外同学');

        $this->withToken($token)
            ->withHeaders(['X-Circle-Id' => $this->circle->public_id])
            ->getJson("/api/v1/circles/{$this->circle->public_id}/courses")
            ->assertStatus(403)
            ->assertJsonPath('code', 'CIRCLE_MEMBERSHIP_REQUIRED');

        $this->withToken($token)
            ->withHeaders(['X-Circle-Id' => $this->circle->public_id])
            ->getJson("/api/v1/circles/{$this->circle->public_id}/courses/{$this->course->public_id}")
            ->assertStatus(403);
    }

    public function test_learning_status_filter_and_lesson_notes(): void
    {
        [, $token] = $this->makeUser('13900000304', '学习同学');
        $this->withToken($token)->postJson('/api/v1/circles/join-by-code', ['code' => 'COURSECIRCLE2026'])->assertOk();

        // 未报名时「在学」筛选为空
        $this->withToken($token)
            ->withHeaders(['X-Circle-Id' => $this->circle->public_id])
            ->getJson("/api/v1/circles/{$this->circle->public_id}/courses?status=learning")
            ->assertOk()
            ->assertJsonPath('data.items', []);

        $enrollment = $this->withToken($token)
            ->withHeaders(['X-Circle-Id' => $this->circle->public_id, 'Idempotency-Key' => 'circle-course-enroll-01'])
            ->postJson("/api/v1/courses/{$this->course->public_id}/enrollments", [])
            ->assertCreated()
            ->json('data.enrollment');
        $this->assertSame('active', $enrollment['status']);

        $this->withToken($token)
            ->withHeaders(['X-Circle-Id' => $this->circle->public_id])
            ->getJson("/api/v1/circles/{$this->circle->public_id}/courses?status=learning")
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $this->course->public_id)
            ->assertJsonPath('data.items.0.enrollment.status', 'active');

        $detail = $this->withToken($token)
            ->withHeaders(['X-Circle-Id' => $this->circle->public_id])
            ->getJson("/api/v1/circles/{$this->circle->public_id}/courses/{$this->course->public_id}")
            ->assertOk()
            ->json('data');
        $this->assertSame($enrollment['id'], $detail['enrollment']['id']);

        // 随堂笔记：新增后可读回
        $noteUrl = "/api/v1/course-enrollments/{$enrollment['id']}/lessons/{$this->lesson->id}/notes";
        $this->withToken($token)
            ->postJson($noteUrl, ['content' => '长难句先找主干再拆修饰。'])
            ->assertOk()
            ->assertJsonPath('data.note.content', '长难句先找主干再拆修饰。');

        $this->withToken($token)
            ->getJson($noteUrl)
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.content', '长难句先找主干再拆修饰。');

        $base = "/api/v1/course-enrollments/{$enrollment['id']}";
        $progress = "{$base}/lessons/{$this->lesson->id}/progress";
        $this->withToken($token)->putJson($progress, ['position_seconds' => 123, 'duration_seconds' => 536])
            ->assertOk()->assertJsonPath('data.completed', false)->assertJsonPath('data.status', 'learning');
        $outline = $this->withToken($token)->getJson("{$base}/outline")->assertOk()
            ->assertJsonPath('data.enrollment.resume_lesson_id', $this->lesson->id)
            ->assertJsonPath('data.course.chapters.0.lessons.0.position_seconds', 123);
        $article = $outline->json('data.course.chapters.0.lessons.1.id');
        $this->withToken($token)->putJson($progress, ['position_seconds' => 530, 'duration_seconds' => 536])
            ->assertOk()->assertJsonPath('data.progress', 50);
        $this->withToken($token)->putJson($progress, ['position_seconds' => 10, 'duration_seconds' => 536])
            ->assertOk()->assertJsonPath('data.completed', true);
        $this->withToken($token)->putJson("{$base}/lessons/{$article}/progress", ['position_seconds' => 0, 'duration_seconds' => 0])
            ->assertOk()->assertJsonPath('data.progress', 100)->assertJsonPath('data.status', 'completed');
        $this->withToken($token)->getJson("/api/v1/circles/{$this->circle->public_id}/courses?status=completed")
            ->assertOk()->assertJsonPath('data.items.0.enrollment.status', 'completed');
        $this->withToken($token)->getJson("/api/v1/circles/{$this->circle->public_id}/courses?status=learning")
            ->assertOk()->assertJsonPath('data.items', []);
        $this->withToken($token)->getJson($noteUrl)->assertOk()->assertJsonCount(1, 'data.items');

        // 其他用户不能读别人的笔记
        [, $otherToken] = $this->makeUser('13900000305', '另一个同学');
        $this->withToken($otherToken)->getJson($noteUrl)->assertNotFound();
    }

    /**
     * @return array{0: User, 1: int}
     */
    private function makeUser(string $phone, string $nickname): array
    {
        $user = new User;
        $user->forceFill([
            'public_id' => (string) Str::ulid(),
            'nickname' => $nickname,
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
            'device_fingerprint_hash' => hash('sha256', 'circle-course-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'circle-course-refresh-'.$phone),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        return [$user, app(AccessTokenService::class)->issue($user, $session)['token']];
    }
}
