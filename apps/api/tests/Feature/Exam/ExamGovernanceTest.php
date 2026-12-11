<?php

namespace Tests\Feature\Exam;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Exam\Models\ExamQualification;
use App\Modules\Exam\Services\ExamEligibilityService;
use App\Modules\Legal\Http\Middleware\RequireLegalConsent;
use App\Modules\Operations\Models\FeatureFlag;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 培训考核闭环治理：试卷变更、作答快照、规则删除、成绩明细与校区隔离。
 */
class ExamGovernanceTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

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
        $this->campus = Campus::query()->firstOrFail();
        $this->adminToken = $this->adminToken('exam-governance-admin');
    }

    public function test_editing_published_paper_revokes_existing_qualifications(): void
    {
        $question = $this->createQuestion('single', '培训后才可以接单。', ['A'], [
            ['key' => 'A', 'text' => '正确'],
            ['key' => 'B', 'text' => '错误'],
        ]);
        $paper = $this->createPaper('接单资格试卷', [['id' => $question, 'score' => 100]]);
        $requirement = $this->createRequirement('onboarding', $paper, false);

        [$user, $token] = $this->makeUser('13900002201', $this->campus);
        $this->passExam($token, $requirement, ['A']);

        $this->assertSame(1, ExamQualification::query()->count());

        // 已发布试卷调整及格线后，旧资格必须失效。
        $this->withToken($this->adminToken)->putJson('/api/v1/admin/exam/papers/'.$paper, [
            'title' => '接单资格试卷',
            'description' => null,
            'pass_score' => 80,
            'max_attempts' => 3,
            'duration_minutes' => 30,
            'status' => 'published',
            'questions' => [['id' => $question, 'score' => 100]],
        ])->assertOk();

        $this->assertSame(0, ExamQualification::query()->count());
        $check = app(ExamEligibilityService::class)->check($user, 'onboarding', $this->campus->id);
        $this->assertFalse($check['passed']);
    }

    public function test_attempt_is_scored_by_snapshot_when_paper_changes_mid_exam(): void
    {
        $question = $this->createQuestion('single', '需要先完成培训再考试。', ['A'], [
            ['key' => 'A', 'text' => '正确'],
            ['key' => 'B', 'text' => '错误'],
        ]);
        $paper = $this->createPaper('快照试卷', [['id' => $question, 'score' => 100]]);
        $requirement = $this->createRequirement('onboarding', $paper, false);
        [, $token] = $this->makeUser('13900002202', $this->campus);

        $attempt = $this->withToken($token)
            ->postJson('/api/v1/exam/requirements/'.$requirement.'/attempts')
            ->assertOk()
            ->json('data');

        // 开考后管理员换掉整张试卷的题目与答案。
        $replacement = $this->createQuestion('judge', '换题后的题目。', ['T']);
        $this->withToken($this->adminToken)->putJson('/api/v1/admin/exam/papers/'.$paper, [
            'title' => '快照试卷',
            'description' => null,
            'pass_score' => 60,
            'max_attempts' => 3,
            'duration_minutes' => 30,
            'status' => 'published',
            'questions' => [['id' => $replacement, 'score' => 100]],
        ])->assertOk();

        $this->withToken($token)
            ->postJson('/api/v1/exam/attempts/'.$attempt['attempt_id'].'/submit', [
                'answers' => [$attempt['questions'][0]['id'] => 'A'],
            ])
            ->assertOk()
            ->assertJsonPath('data.score', 100)
            ->assertJsonPath('data.passed', true);
    }

    public function test_requirement_card_marks_ready_retry_after_failed_attempt(): void
    {
        $question = $this->createQuestion('judge', '未通过后可以再次考试。', ['T']);
        $paper = $this->createPaper('重考状态试卷', [['id' => $question, 'score' => 100]]);
        $requirement = $this->createRequirement('onboarding', $paper, false);
        [, $token] = $this->makeUser('13900002207', $this->campus);

        $attempt = $this->withToken($token)
            ->postJson('/api/v1/exam/requirements/'.$requirement.'/attempts')
            ->assertOk()
            ->json('data');
        $this->withToken($token)
            ->postJson('/api/v1/exam/attempts/'.$attempt['attempt_id'].'/submit', [
                'answers' => [$attempt['questions'][0]['id'] => 'F'],
            ])
            ->assertOk()
            ->assertJsonPath('data.passed', false);

        $this->withToken($token)
            ->getJson('/api/v1/exam/requirements')
            ->assertOk()
            ->assertJsonPath('data.items.0.status', 'ready_retry')
            ->assertJsonPath('data.items.0.attempts_left', 2);
    }

    public function test_requirement_with_records_cannot_be_deleted(): void
    {
        $question = $this->createQuestion('judge', '考核通过后可以接单。', ['T']);
        $paper = $this->createPaper('删除保护试卷', [['id' => $question, 'score' => 100]]);
        $requirement = $this->createRequirement('onboarding', $paper, false);
        [, $token] = $this->makeUser('13900002203', $this->campus);

        $this->passExam($token, $requirement, ['T']);

        $this->withToken($this->adminToken)
            ->deleteJson('/api/v1/admin/exam/requirements/'.$requirement)
            ->assertStatus(422);

        $this->assertDatabaseCount('exam_requirements', 1);
    }

    public function test_admin_can_view_attempt_detail_export_and_phone_is_masked(): void
    {
        $question = $this->createQuestion('judge', '成绩明细可以看到作答。', ['T']);
        $paper = $this->createPaper('明细试卷', [['id' => $question, 'score' => 100]]);
        $requirement = $this->createRequirement('onboarding', $paper, false);
        [, $token] = $this->makeUser('13900002204', $this->campus);
        $this->passExam($token, $requirement, ['T']);

        $list = $this->withToken($this->adminToken)
            ->getJson('/api/v1/admin/exam/attempts')
            ->assertOk()
            ->json('data.items.0');

        $this->assertStringContainsString('****', (string) $list['user']['phone']);

        $this->withToken($this->adminToken)
            ->getJson('/api/v1/admin/exam/attempts/'.$list['id'])
            ->assertOk()
            ->assertJsonPath('data.detail.0.stem', '成绩明细可以看到作答。')
            ->assertJsonPath('data.detail.0.correct', true);

        $export = $this->withToken($this->adminToken)->get('/api/v1/admin/exam/attempts/export');
        $export->assertOk();
        $this->assertStringContainsString('text/csv', (string) $export->headers->get('content-type'));
    }

    public function test_campus_agent_only_sees_own_campus_attempts(): void
    {
        $campusB = Campus::query()->create(['code' => 'exam-campus-b', 'name' => '考核隔离测试校', 'status' => 'active']);
        $question = $this->createQuestion('judge', '校区隔离校验题。', ['T']);
        $paper = $this->createPaper('校区隔离试卷', [['id' => $question, 'score' => 100]]);
        $requirement = $this->createRequirement('onboarding', $paper, false);

        [, $tokenA] = $this->makeUser('13900002205', $this->campus);
        [, $tokenB] = $this->makeUser('13900002206', $campusB);
        $this->passExam($tokenA, $requirement, ['T']);
        $this->passExam($tokenB, $requirement, ['T']);

        $allAttempts = $this->withToken($this->adminToken)->getJson('/api/v1/admin/exam/attempts')->assertOk()->json('data.items');
        $attemptIds = collect($allAttempts)->pluck('id')->all();
        $this->assertCount(2, $attemptIds);

        $agent = AdminUser::query()->create([
            'account' => 'exam-campus-agent',
            'display_name' => '考核校区代理',
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $agent->roles()->attach(Role::query()->where('code', 'campus_agent')->value('id'));
        $agent->campuses()->attach($campusB->id, ['is_primary' => true]);
        $agentToken = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'exam-campus-agent',
            'password' => 'StrongPassword123!',
        ])->assertOk()->json('data.access_token');

        $scoped = $this->withToken($agentToken)
            ->withHeader('X-Campus-Id', $campusB->public_id)
            ->getJson('/api/v1/admin/exam/attempts')
            ->assertOk()
            ->json('data.items');

        $this->assertCount(1, $scoped);

        // 校区代理访问其他校区答卷明细应 404。
        $otherAttempt = collect($attemptIds)->first(fn (string $id) => $id !== $scoped[0]['id']);
        $this->assertNotNull($otherAttempt);
        $this->withToken($agentToken)
            ->withHeader('X-Campus-Id', $campusB->public_id)
            ->getJson('/api/v1/admin/exam/attempts/'.$otherAttempt)
            ->assertNotFound();
    }

    /** @param array<int, string> $answers */
    private function passExam(string $token, string $requirementId, array $answers): void
    {
        $attempt = $this->withToken($token)
            ->postJson('/api/v1/exam/requirements/'.$requirementId.'/attempts')
            ->assertOk()
            ->json('data');

        $payload = [];
        $index = 0;
        foreach ($attempt['questions'] as $question) {
            $payload[$question['id']] = $answers[$index] ?? ($question['type'] === 'fill' ? '60' : 'A');
            $index++;
        }

        $this->withToken($token)
            ->postJson('/api/v1/exam/attempts/'.$attempt['attempt_id'].'/submit', ['answers' => $payload])
            ->assertOk()
            ->assertJsonPath('data.passed', true);
    }

    /**
     * @param  array<int, string>  $answer
     * @param  array<int, array{key: string, text: string}>|null  $options
     */
    private function createQuestion(string $type, string $stem, array $answer, ?array $options = null): string
    {
        $payload = ['type' => $type, 'stem' => $stem, 'answer' => $answer, 'status' => 'active'];
        if ($options !== null) {
            $payload['options'] = $options;
        }

        return $this->withToken($this->adminToken)
            ->postJson('/api/v1/admin/exam/questions', $payload)
            ->assertCreated()
            ->json('data.id');
    }

    /** @param array<int, array{id: string, score: int}> $questions */
    private function createPaper(string $title, array $questions): string
    {
        return $this->withToken($this->adminToken)->postJson('/api/v1/admin/exam/papers', [
            'title' => $title,
            'description' => null,
            'pass_score' => 60,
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
            'device_fingerprint_hash' => hash('sha256', 'exam-gov-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'exam-gov-refresh-'.$phone),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        return [$user, app(AccessTokenService::class)->issue($user, $session)['token']];
    }
}
