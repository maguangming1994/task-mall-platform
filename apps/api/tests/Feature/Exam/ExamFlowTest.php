<?php

namespace Tests\Feature\Exam;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Exam\Models\ExamAttempt;
use App\Modules\Exam\Models\ExamPaper;
use App\Modules\Exam\Models\ExamQualification;
use App\Modules\Exam\Models\ExamQuestion;
use App\Modules\Exam\Models\ExamRequirement;
use App\Modules\Exam\Services\ExamEligibilityService;
use App\Modules\Exam\Services\ExamTakingService;
use App\Modules\Legal\Http\Middleware\RequireLegalConsent;
use App\Modules\Operations\Models\FeatureFlag;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ExamFlowTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    private string $adminToken;

    private string $userToken;

    private User $student;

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
        $this->campus = Campus::query()->firstOrFail();
        $this->adminToken = $this->adminToken('exam-root-admin');
        [$this->student, $this->userToken] = $this->makeUser('13900001201');
    }

    public function test_admin_can_import_questions_run_exam_and_unlock_task_claim(): void
    {
        $single = $this->createQuestion([
            'type' => 'single',
            'stem' => '接单前需要先完成什么？',
            'options' => [
                ['key' => 'A', 'text' => '学习培训并通过考核'],
                ['key' => 'B', 'text' => '直接接单'],
            ],
            'answer' => ['A'],
            'analysis' => '必须先完成学习并通过考核。',
        ]);
        $judge = $this->createQuestion([
            'type' => 'judge',
            'stem' => '名额已满时仍然可以接单。',
            'answer' => ['F'],
        ]);
        $fill = $this->createQuestion([
            'type' => 'fill',
            'stem' => '考试及格分数为____分。',
            'answer' => ['60', '60分'],
        ]);

        $paper = $this->withToken($this->adminToken)->postJson('/api/v1/admin/exam/papers', [
            'title' => '新手接单考核',
            'description' => '完成学习后参加考试。',
            'pass_score' => 60,
            'max_attempts' => 3,
            'duration_minutes' => 30,
            'status' => 'published',
            'questions' => [
                ['id' => $single, 'score' => 40],
                ['id' => $judge, 'score' => 30],
                ['id' => $fill, 'score' => 30],
            ],
        ])->assertCreated()->json('data');

        $requirement = $this->withToken($this->adminToken)->postJson('/api/v1/admin/exam/requirements', [
            'category' => 'onboarding',
            'title' => '新手接单培训',
            'description' => '学习后考试，通过后接单。',
            'paper_id' => $paper['id'],
            'material_mode' => 'custom',
            'require_materials' => true,
            'validity_days' => 180,
            'status' => 'published',
            'materials' => [[
                'type' => 'article',
                'title' => '新手培训文本',
                'content' => '<p>请仔细阅读培训内容。</p>',
            ]],
        ])->assertCreated()->json('data');

        $detail = $this->withToken($this->userToken)
            ->getJson('/api/v1/exam/requirements/'.$requirement['id'])
            ->assertOk()
            ->assertJsonPath('data.status', 'learning')
            ->json('data');
        $materialId = $detail['materials'][0]['id'];

        $this->withToken($this->userToken)
            ->putJson('/api/v1/exam/materials/'.$materialId.'/progress', [
                'scroll_percent' => 100,
                'dwell_seconds' => 30,
            ])
            ->assertOk()
            ->assertJsonPath('data.completed', true);

        $eligibility = app(ExamEligibilityService::class);
        $user = $this->student;
        $before = $eligibility->check($user, 'onboarding', $this->campus->id);
        $this->assertTrue($before['required']);
        $this->assertFalse($before['passed']);

        $attempt = $this->withToken($this->userToken)
            ->postJson('/api/v1/exam/requirements/'.$requirement['id'].'/attempts')
            ->assertOk()
            ->json('data');
        $this->assertCount(3, $attempt['questions']);
        $this->assertArrayNotHasKey('answer', $attempt['questions'][0]);

        $this->withToken($this->userToken)->getJson('/api/v1/exam/attempts/'.$attempt['attempt_id'])
            ->assertOk()->assertJsonPath('data.requirement_id', $requirement['id']);

        $answers = [];
        foreach ($attempt['questions'] as $question) {
            $answers[$question['id']] = match ($question['type']) {
                'single' => 'A',
                'judge' => 'F',
                'fill' => '60',
            };
        }

        $this->withToken($this->userToken)
            ->postJson('/api/v1/exam/attempts/'.$attempt['attempt_id'].'/submit', ['answers' => $answers])
            ->assertOk()
            ->assertJsonPath('data.passed', true)
            ->assertJsonPath('data.score', 100);

        $this->withToken($this->userToken)->getJson('/api/v1/exam/attempts/'.$attempt['attempt_id'])
            ->assertOk()->assertJsonPath('data.requirement_id', $requirement['id'])
            ->assertJsonPath('data.score', 100);

        $this->withToken($this->userToken)->getJson('/api/v1/exam/requirements?history=1')
            ->assertOk()->assertJsonPath('data.items.0.history.0.id', $attempt['attempt_id'])
            ->assertJsonPath('data.items.0.history.0.score', 100);

        $after = app(ExamEligibilityService::class)->check($user, 'onboarding', $this->campus->id);
        $this->assertTrue($after['passed']);

        $this->withToken($this->userToken)
            ->getJson('/api/v1/exam/qualifications')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.score', 100);
    }

    public function test_csv_import_previews_errors_and_commits_valid_rows(): void
    {
        $csv = "题型,题干,选项A,选项B,选项C,选项D,正确答案,解析,分类\n"
            ."单选题,导入单选题,选项一,选项二,,,A,解析内容,导入\n"
            ."单选题,缺少选项的题,,,,,A,,导入\n";

        $preview = $this->withToken($this->adminToken)->post('/api/v1/admin/exam/questions/import', [
            'file' => UploadedFile::fake()->createWithContent('questions.csv', $csv),
            'dry_run' => 1,
        ])->assertOk()->json('data');

        $this->assertSame(2, $preview['summary']['row_count']);
        $this->assertSame(1, $preview['summary']['valid_count']);
        $this->assertSame(1, $preview['summary']['invalid_count']);
        $this->assertSame(0, ExamQuestion::query()->count());

        $this->withToken($this->adminToken)->post('/api/v1/admin/exam/questions/import', [
            'file' => UploadedFile::fake()->createWithContent('questions.csv', $csv),
            'dry_run' => 0,
        ])->assertOk()->assertJsonPath('data.summary.valid_count', 1);

        $this->assertSame(1, ExamQuestion::query()->count());
    }

    public function test_question_template_can_be_downloaded(): void
    {
        $this->withToken($this->adminToken)
            ->get('/api/v1/admin/exam/questions/template')
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_xlsx_import_is_supported(): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(['题型', '题干', '选项A', '选项B', '正确答案', '解析', '分类'], null, 'A1');
        $sheet->fromArray(['判断题', '接单前需要完成培训。', '', '', '正确', '培训是接单前置条件。', '导入'], null, 'A2');
        $path = tempnam(sys_get_temp_dir(), 'exam-xlsx-').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        $result = $this->withToken($this->adminToken)->post('/api/v1/admin/exam/questions/import', [
            'file' => new UploadedFile($path, 'questions.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'dry_run' => 0,
        ])->assertOk()->json('data');

        $this->assertSame(1, $result['summary']['valid_count']);
        $this->assertSame('judge', ExamQuestion::query()->firstOrFail()->type);
    }

    /** @param array<string, mixed> $payload */
    public function test_disabling_requirement_revokes_existing_qualification(): void
    {
        [$paperId, $requirementId] = $this->publishedSimpleRequirement('停用即作废试卷');
        $requirement = ExamRequirement::query()->where('public_id', $requirementId)->firstOrFail();
        ExamQualification::query()->create([
            'user_id' => $this->student->id, 'requirement_id' => $requirement->id,
            'paper_id' => ExamPaper::query()->where('public_id', $paperId)->value('id'),
            'score' => 90, 'status' => ExamQualification::STATUS_VALID, 'passed_at' => now(),
        ]);

        $this->withToken($this->adminToken)
            ->putJson('/api/v1/admin/exam/requirements/'.$requirementId, [
                'category' => 'onboarding', 'title' => $requirement->title, 'paper_id' => $paperId,
                'material_mode' => 'custom', 'require_materials' => false,
                'status' => 'disabled', 'sort_order' => 0, 'materials' => [],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'disabled');

        // 停用后旧资格不能继续生效，否则用户能带着旧资格接单。
        $this->assertDatabaseCount('exam_qualifications', 0);
        $this->assertDatabaseHas('notification_business_events', [
            'user_id' => $this->student->id, 'scene_code' => 'exam_requirement_updated',
        ]);
    }

    public function test_submitting_after_requirement_disabled_keeps_score_but_grants_no_qualification(): void
    {
        [, $requirementId] = $this->publishedSimpleRequirement('途中停用试卷');
        $requirement = ExamRequirement::query()->where('public_id', $requirementId)->firstOrFail();

        $attempt = $this->withToken($this->userToken)
            ->postJson('/api/v1/exam/requirements/'.$requirementId.'/attempts')
            ->assertOk()
            ->json('data');
        $answers = [];
        foreach ($attempt['questions'] as $question) {
            $answers[$question['id']] = 'A';
        }

        // 考试途中规则被后台停用。
        ExamRequirement::query()->whereKey($requirement->id)->update(['status' => ExamRequirement::STATUS_DISABLED]);

        $this->withToken($this->userToken)
            ->postJson('/api/v1/exam/attempts/'.$attempt['attempt_id'].'/submit', ['answers' => $answers])
            ->assertOk()
            ->assertJsonPath('data.passed', true)
            ->assertJsonPath('data.qualification_granted', false);
        $this->assertDatabaseCount('exam_qualifications', 0);
    }

    public function test_duplicate_submit_with_stale_attempt_does_not_overwrite_score(): void
    {
        [, $requirementId] = $this->publishedSimpleRequirement('重复交卷防护');

        $attempt = $this->withToken($this->userToken)
            ->postJson('/api/v1/exam/requirements/'.$requirementId.'/attempts')
            ->assertOk()
            ->json('data');
        $answers = [];
        foreach ($attempt['questions'] as $question) {
            $answers[$question['id']] = 'A'; // 正确答案 → 100 分通过
        }

        // 在首次交卷前加载一份“仍为进行中”的内存模型，模拟并发/弱网重试下的脏数据竞态。
        $staleAttempt = ExamAttempt::query()->where('public_id', $attempt['attempt_id'])->firstOrFail();
        $this->assertSame(ExamAttempt::STATUS_IN_PROGRESS, $staleAttempt->status);

        $service = app(ExamTakingService::class);
        $first = $service->submit($this->student, $staleAttempt, $answers);
        $this->assertTrue($first['passed']);
        $this->assertSame(100, $first['score']);

        // 用同一份未刷新的内存模型 + 错误答案再次交卷：必须返回原结果，不得覆盖分数或重复发资格。
        $wrongAnswers = [];
        foreach ($attempt['questions'] as $question) {
            $wrongAnswers[$question['id']] = 'B';
        }
        $second = $service->submit($this->student, $staleAttempt, $wrongAnswers);
        $this->assertSame($first['score'], $second['score']);
        $this->assertTrue($second['passed']);

        $staleAttempt->refresh();
        $this->assertSame(100, $staleAttempt->score);
        $this->assertNotSame(ExamAttempt::STATUS_IN_PROGRESS, $staleAttempt->status);
        $this->assertDatabaseCount('exam_qualifications', 1);
    }

    /** @return array{string,string} 试卷与考核规则的自增public_id */
    private function publishedSimpleRequirement(string $paperTitle): array
    {
        $question = $this->createQuestion([
            'type' => 'single',
            'stem' => '接单前需要先完成什么？',
            'options' => [['key' => 'A', 'text' => '学习并考核'], ['key' => 'B', 'text' => '直接接单']],
            'answer' => ['A'],
        ]);
        $paper = $this->withToken($this->adminToken)->postJson('/api/v1/admin/exam/papers', [
            'title' => $paperTitle, 'description' => '', 'pass_score' => 60, 'max_attempts' => 3,
            'duration_minutes' => 30, 'status' => 'published', 'questions' => [['id' => $question, 'score' => 100]],
        ])->assertCreated()->json('data');
        $requirement = $this->withToken($this->adminToken)->postJson('/api/v1/admin/exam/requirements', [
            'category' => 'onboarding', 'title' => $paperTitle.'考核', 'description' => '',
            'paper_id' => $paper['id'], 'material_mode' => 'custom', 'require_materials' => false,
            'status' => 'published', 'sort_order' => 0, 'materials' => [],
        ])->assertCreated()->json('data');

        return [$paper['id'], $requirement['id']];
    }

    private function createQuestion(array $payload): string
    {
        return $this->withToken($this->adminToken)
            ->postJson('/api/v1/admin/exam/questions', $payload)
            ->assertCreated()
            ->json('data.id');
    }

    private function adminToken(string $account): string
    {
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => '培训考核管理员',
            'password' => 'AdminPassword12345!',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));

        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account,
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
    }

    /** @return array{0: User, 1: string} */
    private function makeUser(string $phone): array
    {
        $user = new User;
        $user->forceFill([
            'public_id' => (string) Str::ulid(),
            'nickname' => '考核用户',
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
            'device_fingerprint_hash' => hash('sha256', 'exam-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'exam-refresh-'.$phone),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        return [$user, app(AccessTokenService::class)->issue($user, $session)['token']];
    }
}
