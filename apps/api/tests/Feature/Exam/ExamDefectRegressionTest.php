<?php

namespace Tests\Feature\Exam;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Permission;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Campus\Models\RegionAssignment;
use App\Modules\Exam\Console\ExpireExamAttempts;
use App\Modules\Exam\Models\ExamAttempt;
use App\Modules\Exam\Models\ExamPaper;
use App\Modules\Exam\Models\ExamQualification;
use App\Modules\Exam\Models\ExamRequirement;
use App\Modules\Exam\Services\ExamTakingService;
use App\Modules\Legal\Http\Middleware\RequireLegalConsent;
use App\Modules\Operations\Models\FeatureFlag;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 考试模块 6 个已确认缺陷的回归测试：
 * 区域规则归属、及格分快照、断点续考答案、内容变更失效资格、删除并发与规则唯一性、超时答卷结算。
 */
class ExamDefectRegressionTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campusA;

    private Campus $campusB;

    private Campus $campusOutOfRegion;

    private string $adminToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([ThrottleRequests::class, RequireLegalConsent::class]);
        $this->seed(DatabaseSeeder::class);
        $this->seed(RbacSeeder::class);
        FeatureFlag::query()->updateOrCreate(
            ['code' => 'module_exam'],
            ['name' => '培训考核', 'mode' => 'enabled', 'rollout_percentage' => 100, 'platform_modes' => ['h5' => 'enabled']],
        );

        $this->campusA = $this->makeCampus('exam-region-a', '区域 A 校', '广东省', '广州市');
        $this->campusB = $this->makeCampus('exam-region-b', '区域 B 校', '广东省', '广州市');
        $this->campusOutOfRegion = $this->makeCampus('exam-region-c', '区域外 C 校', '湖南省', '长沙市');
        $this->adminToken = $this->adminToken('exam-regression-admin', ['super_admin']);
    }

    /** 缺陷 1：区域管理员创建区域级规则时不得被强制绑定到第一所学校。 */
    public function test_region_admin_requirement_stays_region_level_instead_of_first_campus(): void
    {
        $paper = $this->createSimplePaper('区域规则试卷');
        $regionToken = $this->regionAgentToken('exam-region-admin');

        $created = $this->withToken($regionToken)->postJson('/api/v1/admin/exam/requirements', [
            'category' => 'onboarding',
            'title' => '区域级新手考核',
            'paper_id' => $paper,
            'material_mode' => 'custom',
            'require_materials' => false,
            'status' => 'published',
            'sort_order' => 0,
            'materials' => [],
        ])->assertCreated()->json('data');
        $this->assertNull($created['campus_id'], '区域规则不应被强制绑定到第一所学校');

        // 显式选择区域内的学校时仍然允许绑定到该校。
        $campusBound = $this->withToken($regionToken)->postJson('/api/v1/admin/exam/requirements', [
            'category' => 'daily',
            'title' => '本校日常考核',
            'campus_id' => $this->campusB->id,
            'paper_id' => $paper,
            'material_mode' => 'custom',
            'require_materials' => false,
            'status' => 'published',
            'sort_order' => 0,
            'materials' => [],
        ])->assertCreated()->json('data');
        $this->assertSame($this->campusB->id, $campusBound['campus_id']);

        // 超出权限范围的学校必须被拒绝，避免越权把规则挂到别人的校区。
        $this->withToken($regionToken)->postJson('/api/v1/admin/exam/requirements', [
            'category' => 'community',
            'title' => '越权社区考核',
            'campus_id' => $this->campusOutOfRegion->id,
            'paper_id' => $paper,
            'material_mode' => 'custom',
            'require_materials' => false,
            'status' => 'published',
            'sort_order' => 0,
            'materials' => [],
        ])->assertStatus(422)->assertJsonPath('details.errors.campus_id.0', '只能选择自己管理范围内的学校。');
    }

    /** 缺陷 1（回归保护）：单校区管理员不填校区时仍然落到自己的校区。 */
    public function test_single_campus_admin_requirement_still_binds_own_campus(): void
    {
        $paper = $this->createSimplePaper('单校规则试卷');
        $campusToken = $this->campusAgentToken('exam-campus-admin', $this->campusA);

        $created = $this->withToken($campusToken)->postJson('/api/v1/admin/exam/requirements', [
            'category' => 'onboarding',
            'title' => '单校新手考核',
            'paper_id' => $paper,
            'material_mode' => 'custom',
            'require_materials' => false,
            'status' => 'published',
            'sort_order' => 0,
            'materials' => [],
        ])->assertCreated()->json('data');

        $this->assertSame($this->campusA->id, $created['campus_id']);
    }

    /** 缺陷 2：及格线随答卷冻结，管理员中途改卷不影响已开考答卷的判定。 */
    public function test_pass_score_is_frozen_in_attempt_snapshot(): void
    {
        $first = $this->createQuestion('single', '及格线快照第一题。', ['A']);
        $second = $this->createQuestion('single', '及格线快照第二题。', ['A']);
        $paper = $this->createPaper('及格线快照试卷', [['id' => $first, 'score' => 50], ['id' => $second, 'score' => 50]], 40);
        $requirement = $this->createRequirement('onboarding', $paper, false);
        [, $token] = $this->makeUser('13900003301', $this->campusA);

        $attempt = $this->withToken($token)
            ->postJson('/api/v1/exam/requirements/'.$requirement.'/attempts')
            ->assertOk()
            ->json('data');

        $record = ExamAttempt::query()->where('public_id', $attempt['attempt_id'])->firstOrFail();
        $this->assertSame(40, $record->pass_score, '开考时必须把及格线写入答卷');
        $this->assertSame(40, $attempt['paper']['pass_score']);

        // 开考后管理员把及格线抬高到 90。
        $this->withToken($this->adminToken)->putJson('/api/v1/admin/exam/papers/'.$paper, [
            'title' => '及格线快照试卷',
            'description' => null,
            'pass_score' => 90,
            'max_attempts' => 3,
            'duration_minutes' => 30,
            'status' => 'published',
            'questions' => [['id' => $first, 'score' => 50], ['id' => $second, 'score' => 50]],
        ])->assertOk();

        // 只得 50 分：按开考时冻结的 40 分及格线应判通过。
        $this->withToken($token)
            ->postJson('/api/v1/exam/attempts/'.$attempt['attempt_id'].'/submit', [
                'answers' => [$attempt['questions'][0]['id'] => 'A', $attempt['questions'][1]['id'] => 'B'],
            ])
            ->assertOk()
            ->assertJsonPath('data.score', 50)
            ->assertJsonPath('data.passed', true)
            ->assertJsonPath('data.pass_score', 40)
            ->assertJsonPath('data.qualification_granted', true);
    }

    /** 缺陷 3：断点续考必须回传已保存的作答。 */
    public function test_resume_returns_persisted_answers(): void
    {
        $question = $this->createQuestion('judge', '断点续考答案回传题。', ['T']);
        $paper = $this->createPaper('断点续考试卷', [['id' => $question, 'score' => 100]], 60);
        $requirement = $this->createRequirement('onboarding', $paper, false);
        [$student, $token] = $this->makeUser('13900003302', $this->campusA);

        $attempt = $this->withToken($token)
            ->postJson('/api/v1/exam/requirements/'.$requirement.'/attempts')
            ->assertOk()
            ->json('data');

        // 已持久化的作答（弱网下答题后离开页面）。
        ExamAttempt::query()->where('public_id', $attempt['attempt_id'])->update(['answers' => [$question => 'T']]);

        $this->withToken($token)
            ->getJson('/api/v1/exam/attempts/'.$attempt['attempt_id'])
            ->assertOk()
            ->assertJsonPath('data.answers.'.$question, 'T');

        // 重新开考命中进行中答卷时同样要带回作答。
        $resumed = app(ExamTakingService::class)->start($student, ExamRequirement::query()->where('public_id', $requirement)->firstOrFail());
        $this->assertSame($attempt['attempt_id'], $resumed['attempt_id']);
        $this->assertSame('T', $resumed['answers'][$question]);
    }

    /** 缺陷 3 补充：答题草稿接口必须真正落库，且只接受本卷题目。 */
    public function test_answer_draft_endpoint_persists_and_resumes(): void
    {
        $question = $this->createQuestion('judge', '草稿保存题。', ['T']);
        $paper = $this->createPaper('草稿保存试卷', [['id' => $question, 'score' => 100]], 60);
        $requirement = $this->createRequirement('onboarding', $paper, false);
        [, $token] = $this->makeUser('13900003303', $this->campusA);

        $attempt = $this->withToken($token)
            ->postJson('/api/v1/exam/requirements/'.$requirement.'/attempts')
            ->assertOk()
            ->json('data');

        $this->withToken($token)
            ->putJson('/api/v1/exam/attempts/'.$attempt['attempt_id'].'/answers', [
                'answers' => [$question => 'T', 'not-in-paper' => 'X'],
            ])
            ->assertOk()
            ->assertJsonPath('data.answered', 1);

        $this->withToken($token)
            ->getJson('/api/v1/exam/attempts/'.$attempt['attempt_id'])
            ->assertOk()
            ->assertJsonPath('data.answers.'.$question, 'T')
            ->assertJsonMissingPath('data.answers.not-in-paper');
    }

    /** 缺陷 4：分类、覆盖校区、学习门槛变化都必须让旧资格失效。 */
    public function test_requirement_content_changes_revoke_existing_qualifications(): void
    {
        $question = $this->createQuestion('judge', '规则内容变更失效资格题。', ['T']);
        $paper = $this->createPaper('内容变更试卷', [['id' => $question, 'score' => 100]], 60);
        [$student] = $this->makeUser('13900003303', $this->campusA);

        $created = $this->withToken($this->adminToken)->postJson('/api/v1/admin/exam/requirements', [
            'category' => 'onboarding',
            'title' => '内容变更考核',
            'paper_id' => $paper,
            'material_mode' => 'custom',
            'require_materials' => true,
            'status' => 'published',
            'sort_order' => 0,
            'materials' => [['type' => 'article', 'title' => '培训文本', 'content' => '<p>培训正文</p>']],
        ])->assertCreated()->json('data');
        $requirementId = $created['id'];
        $material = ['id' => $created['materials'][0]['id'], 'type' => 'article', 'title' => '培训文本', 'content' => '<p>培训正文</p>'];
        $base = [
            'category' => 'onboarding',
            'title' => '内容变更考核',
            'paper_id' => $paper,
            'material_mode' => 'custom',
            'sort_order' => 0,
            'materials' => [$material],
        ];

        // 只改学习门槛：资料指纹不变，资格仍必须失效。
        $this->qualify($student, $requirementId, $paper);
        $this->withToken($this->adminToken)
            ->putJson('/api/v1/admin/exam/requirements/'.$requirementId, [...$base, 'require_materials' => false])
            ->assertOk();
        $this->assertSame(0, ExamQualification::query()->count(), '学习门槛变化后旧资格必须失效');

        // 只改覆盖校区。
        $this->qualify($student, $requirementId, $paper);
        $this->withToken($this->adminToken)
            ->putJson('/api/v1/admin/exam/requirements/'.$requirementId, [
                ...$base, 'require_materials' => false, 'campus_id' => $this->campusA->id,
            ])
            ->assertOk();
        $this->assertSame(0, ExamQualification::query()->count(), '覆盖校区变化后旧资格必须失效');

        // 只改任务分类。
        $this->qualify($student, $requirementId, $paper);
        $this->withToken($this->adminToken)
            ->putJson('/api/v1/admin/exam/requirements/'.$requirementId, [
                ...$base, 'require_materials' => false, 'campus_id' => $this->campusA->id, 'category' => 'daily',
            ])
            ->assertOk();
        $this->assertSame(0, ExamQualification::query()->count(), '任务分类变化后旧资格必须失效');
    }

    /** 缺陷 5：规则唯一性由数据库约束兜底，区域级规则（campus_id 为空）同样被约束住。 */
    public function test_requirement_unique_index_covers_region_level_rules(): void
    {
        $paper = $this->createSimplePaper('唯一约束试卷');
        $payload = [
            'category' => 'onboarding',
            'title' => '唯一性考核',
            'paper_id' => $paper,
            'material_mode' => 'custom',
            'require_materials' => false,
            'status' => 'published',
            'sort_order' => 0,
            'materials' => [],
        ];

        $created = $this->withToken($this->adminToken)->postJson('/api/v1/admin/exam/requirements', $payload)->assertCreated()->json('data');
        $this->assertDatabaseHas('exam_requirements', ['public_id' => $created['id'], 'campus_key' => 0]);

        // 应用层先拦住重复的区域级规则。
        $this->withToken($this->adminToken)->postJson('/api/v1/admin/exam/requirements', $payload)->assertStatus(422);

        // 同一分类绑定到具体校区是允许的，campus_key 由模型 saving 钩子维护。
        $campusRule = $this->withToken($this->adminToken)->postJson('/api/v1/admin/exam/requirements', [
            ...$payload, 'campus_id' => $this->campusA->id,
        ])->assertCreated()->json('data');
        $this->assertDatabaseHas('exam_requirements', ['public_id' => $campusRule['id'], 'campus_key' => $this->campusA->id]);

        // 绕过应用层直接写库时，数据库唯一约束必须拦住（MySQL 把 NULL 视为互不相同，故用 campus_key）。
        $duplicate = [
            'public_id' => (string) Str::ulid(),
            'category' => 'onboarding',
            'campus_id' => null,
            'campus_key' => 0,
            'title' => '重复区域规则',
            'description' => null,
            'paper_id' => ExamPaper::query()->where('public_id', $paper)->value('id'),
            'course_id' => null,
            'material_mode' => 'custom',
            'require_materials' => false,
            'validity_days' => null,
            'status' => ExamRequirement::STATUS_PUBLISHED,
            'sort_order' => 0,
            'created_by_admin_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        try {
            DB::table('exam_requirements')->insert($duplicate);
            $this->fail('region 级规则重复写入未被数据库唯一约束拦截');
        } catch (QueryException) {
            $this->assertDatabaseCount('exam_requirements', 2);
        }
    }

    /** 缺陷 5：单题删除放进事务并加锁，被试卷引用时不得删除。 */
    public function test_destroy_question_is_blocked_for_referenced_question(): void
    {
        $referenced = $this->createQuestion('judge', '被试卷引用的题目。', ['T']);
        $this->createPaper('题目删除保护试卷', [['id' => $referenced, 'score' => 100]], 60);

        $this->withToken($this->adminToken)
            ->deleteJson('/api/v1/admin/exam/questions/'.$referenced)
            ->assertStatus(422);
        $this->assertDatabaseHas('exam_questions', ['public_id' => $referenced]);

        $orphan = $this->createQuestion('judge', '未被引用的题目。', ['F']);
        $this->withToken($this->adminToken)
            ->deleteJson('/api/v1/admin/exam/questions/'.$orphan)
            ->assertOk();
        $this->assertDatabaseMissing('exam_questions', ['public_id' => $orphan]);
    }

    /** 缺陷 6：超时未提交的答卷由定时命令结算，不再长期停留在 in_progress。 */
    public function test_expire_attempts_command_settles_overdue_attempts(): void
    {
        $question = $this->createQuestion('judge', '超时结算题目。', ['T']);
        $paperId = ExamPaper::query()->where('public_id', $this->createPaper('超时结算试卷', [['id' => $question, 'score' => 100]], 60))->value('id');
        [$student] = $this->makeUser('13900003304', $this->campusA);

        $overdue = ExamAttempt::query()->create([
            'paper_id' => $paperId,
            'user_id' => $student->id,
            'status' => ExamAttempt::STATUS_IN_PROGRESS,
            'answers' => [],
            'started_at' => now()->subHours(2),
            'expires_at' => now()->subHour(),
        ]);
        $running = ExamAttempt::query()->create([
            'paper_id' => $paperId,
            'user_id' => $student->id,
            'status' => ExamAttempt::STATUS_IN_PROGRESS,
            'answers' => [],
            'started_at' => now(),
            'expires_at' => now()->addHour(),
        ]);
        $settled = ExamAttempt::query()->create([
            'paper_id' => $paperId,
            'user_id' => $student->id,
            'status' => ExamAttempt::STATUS_FAILED,
            'answers' => [],
            'score' => 20,
            'started_at' => now()->subHours(3),
            'expires_at' => now()->subHours(2),
            'submitted_at' => now()->subHours(2),
        ]);

        $this->app->make(ConsoleKernel::class)->registerCommand(new ExpireExamAttempts);
        $this->artisan('exam:expire-attempts')->assertSuccessful();

        $this->assertSame(ExamAttempt::STATUS_EXPIRED, $overdue->fresh()->status);
        $this->assertSame(ExamAttempt::STATUS_IN_PROGRESS, $running->fresh()->status);
        $this->assertSame(ExamAttempt::STATUS_FAILED, $settled->fresh()->status, '已结算的答卷不应被覆盖');

        // 命令只做注册前的类实现，调度需由 console.php 接入。
        $this->assertSame('exam:expire-attempts', (new ExpireExamAttempts)->getName());
    }

    private function qualify(User $user, string $requirementId, string $paperId): void
    {
        ExamQualification::query()->updateOrCreate(
            ['user_id' => $user->id, 'requirement_id' => ExamRequirement::query()->where('public_id', $requirementId)->value('id')],
            [
                'paper_id' => ExamPaper::query()->where('public_id', $paperId)->value('id'),
                'score' => 90,
                'status' => ExamQualification::STATUS_VALID,
                'passed_at' => now(),
            ],
        );
    }

    private function makeCampus(string $code, string $name, ?string $province = null, ?string $city = null): Campus
    {
        return Campus::query()->create([
            'public_id' => (string) Str::ulid(),
            'code' => $code,
            'name' => $name,
            'catalog_type' => 'manual',
            'catalog_status' => 'listed',
            'province' => $province,
            'city' => $city,
            'status' => 'active',
        ]);
    }

    private function createQuestion(string $type, string $stem, array $answer): string
    {
        $payload = ['type' => $type, 'stem' => $stem, 'answer' => $answer, 'status' => 'active'];
        if ($type === 'single') {
            $payload['options'] = [['key' => 'A', 'text' => '正确选项'], ['key' => 'B', 'text' => '错误选项']];
        }

        return $this->withToken($this->adminToken)
            ->postJson('/api/v1/admin/exam/questions', $payload)
            ->assertCreated()
            ->json('data.id');
    }

    /** 已发布且含一道 100 分题的试卷，供只关心规则元数据的用例使用。 */
    private function createSimplePaper(string $title): string
    {
        $question = $this->createQuestion('judge', $title.'题目。', ['T']);

        return $this->createPaper($title, [['id' => $question, 'score' => 100]], 60);
    }

    /** @param array<int, array{id: string, score: int}> $questions */
    private function createPaper(string $title, array $questions, int $passScore): string
    {
        return $this->withToken($this->adminToken)->postJson('/api/v1/admin/exam/papers', [
            'title' => $title,
            'description' => null,
            'pass_score' => $passScore,
            'max_attempts' => 3,
            'duration_minutes' => 30,
            'status' => 'published',
            'questions' => $questions,
        ])->assertCreated()->json('data.id');
    }

    private function createRequirement(string $category, string $paperId, bool $requireMaterials): string
    {
        return $this->withToken($this->adminToken)->postJson('/api/v1/admin/exam/requirements', [
            'category' => $category,
            'title' => '接单前置培训',
            'description' => null,
            'paper_id' => $paperId,
            'material_mode' => 'custom',
            'require_materials' => $requireMaterials,
            'status' => 'published',
            'materials' => [],
        ])->assertCreated()->json('data.id');
    }

    private function adminToken(string $account, array $roleCodes): string
    {
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => '考试回归管理员',
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->whereIn('code', $roleCodes)->pluck('id'));

        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account,
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
    }

    private function regionAgentToken(string $account): string
    {
        $role = Role::query()->create([
            'code' => 'exam_regression_region_agent',
            'name' => '考试回归区域管理员',
            'scope' => Role::SCOPE_REGION,
            'system_role' => false,
        ]);
        $role->permissions()->sync(Permission::query()->whereIn('code', [
            'exam.view', 'exam.question_manage', 'exam.paper_manage', 'exam.requirement_manage',
        ])->pluck('id'));

        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => '考试回归区域管理员',
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $admin->roles()->attach($role->id);
        RegionAssignment::query()->create([
            'admin_user_id' => $admin->id,
            'level' => 'city',
            'province' => '广东省',
            'city' => '广州市',
        ]);

        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account,
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
    }

    private function campusAgentToken(string $account, Campus $campus): string
    {
        $role = Role::query()->create([
            'code' => 'exam_regression_campus_agent_'.$campus->id,
            'name' => '考试回归单校管理员',
            'scope' => Role::SCOPE_CAMPUS,
            'system_role' => false,
        ]);
        $role->permissions()->sync(Permission::query()->whereIn('code', [
            'exam.view', 'exam.question_manage', 'exam.paper_manage', 'exam.requirement_manage',
        ])->pluck('id'));

        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => '考试回归单校管理员',
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $admin->roles()->attach($role->id);
        $admin->campuses()->attach($campus->id, ['is_primary' => true]);

        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account,
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
    }

    /** @return array{0: User, 1: string} */
    private function makeUser(string $phone, Campus $campus): array
    {
        $user = new User;
        $user->forceFill([
            'public_id' => (string) Str::ulid(),
            'nickname' => '考核用户'.substr($phone, -2),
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
            'device_fingerprint_hash' => hash('sha256', 'exam-regression-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'exam-regression-refresh-'.$phone),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        return [$user, app(AccessTokenService::class)->issue($user, $session)['token']];
    }
}
