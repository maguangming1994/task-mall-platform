<?php

namespace Tests\Feature\Course;

use App\Models\User;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseChapter;
use App\Modules\Course\Models\CourseEnrollment;
use App\Modules\Course\Models\CourseLesson;
use App\Modules\Course\Models\CourseQuiz;
use App\Modules\Operations\Models\FeatureFlag;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;
use Tests\TestCase;

class CourseLearningTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    private User $tutor;

    private Course $course;

    private CourseLesson $videoLesson;

    private CourseLesson $articleLesson;

    private CourseLesson $quizLesson;

    private CourseQuiz $quiz;

    private CourseEnrollment $enrollment;

    private string $token;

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

        $this->course = Course::query()->create([
            'campus_id' => $this->campus->id,
            'tutor_id' => $this->tutor->id,
            'type' => Course::TYPE_VIDEO,
            'title' => '学习进度测试课',
            'sale_type' => Course::SALE_FREE,
            'visible_scope' => Course::VISIBLE_CAMPUS,
            'status' => Course::STATUS_PUBLISHED,
            'published_at' => now(),
            'lesson_count' => 3,
        ]);
        $chapter = CourseChapter::query()->create([
            'course_id' => $this->course->id,
            'title' => '第一章',
            'sort_order' => 0,
        ]);
        $this->videoLesson = CourseLesson::query()->create([
            'chapter_id' => $chapter->id,
            'type' => CourseLesson::TYPE_VIDEO,
            'title' => '视频课时',
            'media_url' => 'https://example.com/video.mp4',
            'duration_seconds' => 100,
            'sort_order' => 0,
        ]);
        $this->articleLesson = CourseLesson::query()->create([
            'chapter_id' => $chapter->id,
            'type' => CourseLesson::TYPE_ARTICLE,
            'title' => '图文课时',
            'content' => '<p>图文内容</p>',
            'sort_order' => 1,
        ]);
        $this->quizLesson = CourseLesson::query()->create([
            'chapter_id' => $chapter->id,
            'type' => CourseLesson::TYPE_QUIZ,
            'title' => '随堂测验',
            'sort_order' => 2,
        ]);
        $this->quiz = CourseQuiz::query()->create([
            'lesson_id' => $this->quizLesson->id,
            'pass_score' => 60,
            'max_attempts' => 2,
            'questions' => [
                ['question' => '1 + 1 = ?', 'options' => ['1', '2'], 'answer' => 1, 'explain' => '基础算术'],
                ['question' => '2 + 2 = ?', 'options' => ['3', '4'], 'answer' => 1, 'explain' => '基础算术'],
            ],
        ]);

        [$student, $this->token] = $this->makeUser('13900000202');
        $this->enrollment = CourseEnrollment::query()->create([
            'campus_id' => $this->campus->id,
            'course_id' => $this->course->id,
            'user_id' => $student->id,
            'source' => CourseEnrollment::SOURCE_FREE,
            'status' => CourseEnrollment::STATUS_ACTIVE,
            'payment_method' => 'free',
            'paid_at' => now(),
        ]);
    }

    public function test_progress_and_quiz_together_complete_the_course(): void
    {
        $this->withToken($this->token)
            ->putJson($this->progressUrl($this->videoLesson->id), ['position_seconds' => 95, 'duration_seconds' => 100])
            ->assertOk()
            ->assertJsonPath('data.completed', true);

        $this->withToken($this->token)
            ->putJson($this->progressUrl($this->articleLesson->id), ['position_seconds' => 0, 'duration_seconds' => 0])
            ->assertOk()
            ->assertJsonPath('data.completed', true);

        $this->withToken($this->token)
            ->postJson($this->quizUrl(), ['answers' => [1, 1]])
            ->assertOk()
            ->assertJsonPath('data.score', 100)
            ->assertJsonPath('data.status', 'passed');

        $this->assertSame(CourseEnrollment::STATUS_COMPLETED, $this->enrollment->fresh()->status);
        $this->assertSame(100, (int) $this->enrollment->fresh()->progress);
    }

    public function test_quiz_attempt_limit_is_enforced(): void
    {
        $this->withToken($this->token)->postJson($this->quizUrl(), ['answers' => [0, 0]])
            ->assertOk()->assertJsonPath('data.status', 'failed');
        $this->withToken($this->token)->postJson($this->quizUrl(), ['answers' => [0, 0]])
            ->assertOk()->assertJsonPath('data.status', 'failed');
        $this->withToken($this->token)->postJson($this->quizUrl(), ['answers' => [1, 1]])
            ->assertStatus(422);
    }

    private function progressUrl(int $lessonId): string
    {
        return '/api/v1/course-enrollments/'.$this->enrollment->public_id.'/lessons/'.$lessonId.'/progress';
    }

    private function quizUrl(): string
    {
        return '/api/v1/course-enrollments/'.$this->enrollment->public_id.'/quizzes/'.$this->quiz->id.'/attempts';
    }

    /**
     * @return array{0: User, 1: string}
     */
    private function makeUser(string $phone): array
    {
        $user = new User();
        $user->forceFill([
            'public_id' => (string) Str::ulid(),
            'nickname' => '学习用户'.$phone,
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
            'device_fingerprint_hash' => hash('sha256', 'course-learn-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'course-learn-refresh-'.$phone),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        return [$user, app(AccessTokenService::class)->issue($user, $session)['token']];
    }
}
