<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseChapter;
use App\Modules\Course\Models\CourseLesson;
use App\Modules\Exam\Models\ExamAttempt;
use App\Modules\Exam\Models\ExamMaterialProgress;
use App\Modules\Exam\Models\ExamPaper;
use App\Modules\Exam\Models\ExamPaperQuestion;
use App\Modules\Exam\Models\ExamQualification;
use App\Modules\Exam\Models\ExamQuestion;
use App\Modules\Exam\Models\ExamRequirement;
use App\Modules\Exam\Services\ExamTakingService;
use App\Modules\Operations\Services\ModuleGateService;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Services\TaskClaimService;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TaskCategoryQualificationFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_associate_course_package_and_exam_paper_with_a_task_category(): void
    {
        [$token, , $task, $course, $paper] = $this->scenario('qualification-save');

        $this->withToken($token)
            ->get('/api/v1/admin/task-categories/qualification-options')
            ->assertOk()
            ->assertJsonPath('data.courses.0.id', $course->public_id)
            ->assertJsonPath('data.papers.0.id', $paper->public_id);

        $this->withToken($token)
            ->putJson('/api/v1/admin/task-categories/campaign/qualification', [
                'course_id' => $course->public_id, 'paper_id' => $paper->public_id, 'validity_days' => 365,
            ])
            ->assertOk()
            ->assertJsonPath('data.category', 'campaign')
            ->assertJsonPath('data.requirement.course.id', $course->public_id)
            ->assertJsonPath('data.requirement.paper.id', $paper->public_id)
            ->assertJsonPath('data.requirement.material_count', 2)
            ->assertJsonPath('data.requirement.scope', 'platform')
            ->assertJsonPath('data.requirement.status', 'published');

        $requirement = ExamRequirement::query()->where('category', 'campaign')->firstOrFail();
        $this->assertSame($course->id, $requirement->course_id);
        $this->assertSame(365, $requirement->validity_days);
        $this->assertSame(2, $requirement->materials()->count());

        $this->withToken($token)
            ->get('/api/v1/admin/task-categories/qualifications')
            ->assertOk()
            ->assertJsonPath('data.items.0.category', 'onboarding')
            ->assertJsonFragment(['category' => 'campaign', 'label' => '活动']);
    }

    public function test_user_must_finish_course_and_pass_exam_before_claiming_a_configured_category(): void
    {
        [$token, , $task, $course, $paper] = $this->scenario('qualification-claim');
        $this->withToken($token)
            ->putJson('/api/v1/admin/task-categories/campaign/qualification', [
                'course_id' => $course->public_id, 'paper_id' => $paper->public_id,
            ])
            ->assertOk();

        $this->mock(ModuleGateService::class, function ($mock): void {
            $mock->shouldReceive('effectiveForRequest')->andReturn(true);
        });

        $user = $this->eligibleUser();
        $blocked = $this->claimBlocked($user, $task);
        $this->assertNotNull($blocked);
        // 提示需要同时说明「学什么课程」与「考什么试卷」，不能只让用户猜。
        $message = (string) ($blocked?->errors()['exam'][0] ?? '');
        $this->assertStringContainsString('接单培训课程包', $message);
        $this->assertStringContainsString('考试', $message);
        $this->assertDatabaseCount('task_claims', 0);

        // 模拟用户完成学习并考试通过后获得资格，即可正常接单。
        $requirement = ExamRequirement::query()->where('category', 'campaign')->firstOrFail();
        ExamQualification::query()->create([
            'user_id' => $user->id, 'requirement_id' => $requirement->id, 'paper_id' => $paper->id,
            'score' => 90, 'status' => ExamQualification::STATUS_VALID, 'passed_at' => now(),
        ]);
        $claim = app(TaskClaimService::class)->claim($user, $task, 'qualification-claim-allowed');
        $this->assertSame('claimed', $claim->status);
    }

    public function test_admin_can_remove_the_association_and_tasks_become_claimable_again(): void
    {
        [$token, , $task, $course, $paper] = $this->scenario('qualification-remove');
        $this->withToken($token)
            ->putJson('/api/v1/admin/task-categories/campaign/qualification', [
                'course_id' => $course->public_id, 'paper_id' => $paper->public_id,
            ])
            ->assertOk();

        $this->withToken($token)
            ->deleteJson('/api/v1/admin/task-categories/campaign/qualification')
            ->assertOk();

        $this->assertDatabaseCount('exam_requirements', 0);
        $this->assertDatabaseCount('exam_materials', 0);
        $this->mock(ModuleGateService::class, function ($mock): void {
            $mock->shouldReceive('effectiveForRequest')->andReturn(true);
        });
        $claim = app(TaskClaimService::class)->claim($this->eligibleUser(), $task, 'qualification-remove-claim');
        $this->assertSame('claimed', $claim->status);
    }

    public function test_exam_side_edit_keeps_all_course_lessons_and_invalidates_qualifications(): void
    {
        [$token, , , $course, $paper] = $this->scenario('qualification-exam-edit');
        $this->withToken($token)
            ->putJson('/api/v1/admin/task-categories/campaign/qualification', [
                'course_id' => $course->public_id, 'paper_id' => $paper->public_id,
            ])
            ->assertOk();

        $requirement = ExamRequirement::query()->where('category', 'campaign')->firstOrFail();
        $user = $this->eligibleUser();
        ExamQualification::query()->create([
            'user_id' => $user->id, 'requirement_id' => $requirement->id, 'paper_id' => $paper->id,
            'score' => 90, 'status' => ExamQualification::STATUS_VALID, 'passed_at' => now(),
        ]);
        $firstLesson = $requirement->materials()->orderBy('sort_order')->firstOrFail();
        // 考试端换成另一张试卷：必须作废旧资格，且课程包课时仍被补齐。
        $secondPaper = ExamPaper::query()->create([
            'title' => '新版接单资格试卷', 'pass_score' => 60, 'max_attempts' => 3,
            'duration_minutes' => 30, 'total_score' => 100, 'status' => ExamPaper::STATUS_PUBLISHED,
        ]);
        ExamPaperQuestion::query()->create([
            'paper_id' => $secondPaper->id, 'question_id' => $requirement->paper->questions()->first()->question_id,
            'score' => 100, 'sort_order' => 1,
        ]);

        // 考试端只提交一个课时：服务端应补齐课程包全部课时，并作废旧资格。
        $this->withToken($token)
            ->putJson('/api/v1/admin/exam/requirements/'.$requirement->public_id, [
                'category' => 'campaign', 'title' => $requirement->title, 'paper_id' => $secondPaper->public_id,
                'material_mode' => 'course', 'require_materials' => true, 'status' => 'published', 'sort_order' => 0,
                'materials' => [['type' => 'course_lesson', 'course_lesson_id' => $firstLesson->course_lesson_id]],
            ])
            ->assertOk()
            ->assertJsonPath('data.material_count', 2)
            ->assertJsonPath('data.paper.id', $secondPaper->public_id);

        $this->assertSame(2, $requirement->materials()->whereNotNull('course_lesson_id')->count());
        $this->assertDatabaseCount('exam_qualifications', 0);
    }

    public function test_expired_qualification_keeps_one_retake_chance(): void
    {
        [$token, , , $course, $paper] = $this->scenario('qualification-retake');
        $paper->forceFill(['max_attempts' => 1])->save();
        $this->withToken($token)
            ->putJson('/api/v1/admin/task-categories/campaign/qualification', [
                'course_id' => $course->public_id, 'paper_id' => $paper->public_id,
            ])
            ->assertOk();

        $requirement = ExamRequirement::query()->where('category', 'campaign')->firstOrFail();
        $user = $this->eligibleUser();
        $passed = ExamAttempt::query()->create([
            'paper_id' => $paper->id, 'requirement_id' => $requirement->id, 'user_id' => $user->id,
            'status' => ExamAttempt::STATUS_PASSED, 'score' => 90, 'answers' => [],
            'started_at' => now()->subDays(40), 'submitted_at' => now()->subDays(40),
        ]);
        ExamQualification::query()->create([
            'user_id' => $user->id, 'requirement_id' => $requirement->id, 'paper_id' => $paper->id,
            'attempt_id' => $passed->id, 'score' => 90, 'status' => ExamQualification::STATUS_VALID,
            'passed_at' => now()->subDays(40), 'expires_at' => now()->subDay(),
        ]);
        foreach ($requirement->materials as $material) {
            ExamMaterialProgress::query()->create([
                'material_id' => $material->id, 'user_id' => $user->id,
                'scroll_percent' => 100, 'dwell_seconds' => 60, 'completed_at' => now(),
            ]);
        }

        $service = app(ExamTakingService::class);
        $detail = $service->requirementDetail($user, $requirement);
        $this->assertSame(1, $detail['attempts_left'], '资格过期后应至少保留一次续考机会');
        $this->assertTrue($detail['can_start']);

        $service->start($user, $requirement);
        $this->assertSame(2, ExamAttempt::query()->where('user_id', $user->id)->count());
        $this->assertSame(0, $service->requirementDetail($user, $requirement->fresh())['attempts_left'], '续考机会只补一次');
    }

    public function test_exam_side_rule_can_bind_course_package_and_notifies_revoked_users(): void
    {
        [$token, , , $course, $paper] = $this->scenario('qualification-exam-course');
        $this->withToken($token)->get('/api/v1/admin/exam/courses')
            ->assertOk()
            ->assertJsonFragment(['id' => $course->public_id, 'lesson_count' => 2]);

        // 考试端直接绑定课程包：即使只提交部分课时，也必须补齐全部课时。
        $user = $this->eligibleUser();
        $created = $this->withToken($token)->postJson('/api/v1/admin/exam/requirements', [
            'category' => 'campaign', 'title' => '活动接单培训', 'paper_id' => $paper->public_id,
            'course_id' => $course->public_id, 'material_mode' => 'course',
            'require_materials' => true, 'status' => 'published', 'sort_order' => 0,
            'materials' => [],
        ])->assertCreated()->json('data');
        $this->assertSame($course->public_id, $created['course']['id']);
        $this->assertSame(2, $created['material_count']);
        // 新增生效的考核要主动通知到范围内用户。
        $this->assertDatabaseHas('notification_business_events', [
            'user_id' => $user->id, 'scene_code' => 'exam_requirement_published',
        ]);

        $requirement = ExamRequirement::query()->where('public_id', $created['id'])->firstOrFail();
        ExamQualification::query()->create([
            'user_id' => $user->id, 'requirement_id' => $requirement->id, 'paper_id' => $paper->id,
            'score' => 90, 'status' => ExamQualification::STATUS_VALID, 'passed_at' => now(),
        ]);

        $secondPaper = ExamPaper::query()->create([
            'title' => '新版活动资格试卷', 'pass_score' => 60, 'max_attempts' => 3,
            'duration_minutes' => 30, 'total_score' => 100, 'status' => ExamPaper::STATUS_PUBLISHED,
        ]);
        $this->withToken($token)
            ->putJson('/api/v1/admin/exam/requirements/'.$requirement->public_id, [
                'category' => 'campaign', 'title' => $requirement->title, 'paper_id' => $secondPaper->public_id,
                'course_id' => $course->public_id, 'material_mode' => 'course',
                'require_materials' => true, 'status' => 'published', 'sort_order' => 0, 'materials' => [],
            ])
            ->assertOk()
            ->assertJsonPath('data.material_count', 2);

        $this->assertDatabaseCount('exam_qualifications', 0);
        $this->assertDatabaseHas('notification_business_events', [
            'user_id' => $user->id, 'scene_code' => 'exam_requirement_updated',
        ]);
    }

    /** @return array{string,AdminUser,Task,Course,ExamPaper} */
    private function scenario(string $key): array
    {
        [$token, $admin] = $this->admin($key);
        $course = Course::query()->create([
            'tutor_id' => User::factory()->create()->id,
            'title' => '接单培训课程包', 'type' => Course::TYPE_VIDEO, 'sale_type' => Course::SALE_FREE,
            'access_type' => Course::ACCESS_FREE, 'status' => Course::STATUS_PUBLISHED,
            'lesson_count' => 2, 'published_at' => now(), 'visible_scope' => Course::VISIBLE_ALL,
        ]);
        foreach ([1, 2] as $sort) {
            $chapter = CourseChapter::query()->create(['course_id' => $course->id, 'title' => '章节'.$sort, 'sort_order' => $sort]);
            CourseLesson::query()->create([
                'chapter_id' => $chapter->id, 'type' => CourseLesson::TYPE_ARTICLE, 'title' => '课时'.$sort,
                'content' => '学习内容'.$sort, 'duration_seconds' => 600, 'sort_order' => $sort,
            ]);
        }
        $paper = ExamPaper::query()->create([
            'title' => '接单资格试卷', 'pass_score' => 60, 'max_attempts' => 3,
            'duration_minutes' => 30, 'total_score' => 100, 'status' => ExamPaper::STATUS_PUBLISHED,
        ]);
        $question = ExamQuestion::query()->create([
            'type' => ExamQuestion::TYPE_JUDGE, 'stem' => '认真完成任务是正确做法。',
            'options' => [['key' => 'T', 'text' => '正确'], ['key' => 'F', 'text' => '错误']],
            'answer' => ['T'], 'status' => 'published', 'content_hash' => hash('sha256', 'judge-question'),
        ]);
        ExamPaperQuestion::query()->create(['paper_id' => $paper->id, 'question_id' => $question->id, 'score' => 100, 'sort_order' => 1]);

        $created = $this->withToken($token)->withHeaders(['Idempotency-Key' => $key.'-task'])->postJson('/api/v1/admin/tasks', [
            'visibility' => 'public', 'category' => 'campaign', 'task_type' => 'one_time', 'participation_mode' => 'claim_and_submit',
            'verification_mode' => 'manual', 'title' => '分类接单门槛-'.$key, 'description' => '验证任务分类关联课程包与试题后接单门槛。',
            'rewards' => [['type' => 'points', 'points' => 10]], 'reward_budgets' => [['reward_sequence' => 1, 'budget_pool_id' => $this->pool($token, $key)]],
            'reward_quota_total' => 5, 'completion_window_hours' => 24, 'submission_limit' => 3, 'review_deadline_hours' => 48,
            'claim_starts_at' => now()->subMinute()->toIso8601String(), 'claim_ends_at' => now()->addDays(5)->toIso8601String(),
            'submit_ends_at' => now()->addDays(7)->toIso8601String(), 'rules' => [], 'steps' => [],
        ])->assertCreated();
        $this->withToken($token)->withHeaders(['Idempotency-Key' => $key.'-publish'])->postJson('/api/v1/admin/tasks/'.$created->json('data.id').'/status', [
            'action' => 'publish', 'reason' => '发布分类接单门槛测试任务。',
        ])->assertOk();

        return [$token, $admin, Task::query()->where('public_id', $created->json('data.id'))->firstOrFail(), $course, $paper];
    }

    private function claimBlocked(User $user, Task $task): ?ValidationException
    {
        try {
            app(TaskClaimService::class)->claim($user, $task, 'claim-'.uniqid());
        } catch (ValidationException $exception) {
            return $exception;
        }

        return null;
    }

    private function pool(string $token, string $key): string
    {
        return $this->withToken($token)->withHeaders(['Idempotency-Key' => $key.'-budget'])->postJson('/api/v1/admin/reward-budget-pools', [
            'name' => $key, 'asset_type' => 'points', 'total_amount' => 10000, 'reason' => '初始化测试预算池。',
        ])->assertCreated()->json('data.id');
    }

    /** @return array{string,AdminUser} */
    private function admin(string $account): array
    {
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
        $admin = AdminUser::query()->create(['account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!']);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));
        $token = $this->postJson('/api/v1/admin/auth/login', ['account' => $account, 'password' => 'AdminPassword12345!'])->assertOk()->json('data.access_token');

        return [$token, $admin];
    }

    private function eligibleUser(): User
    {
        return User::factory()->create(['status' => 'active', 'phone_verified_at' => now()]);
    }
}
