<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Assets\Services\AssetLedgerService;
use App\Modules\Audit\Models\OperationLog;
use App\Modules\Operations\Models\FeatureFlag;
use App\Modules\Task\Models\PublisherDepositAccount;
use App\Modules\Task\Models\PublisherDepositTransaction;
use App\Modules\Task\Models\TalentPublisherApplication;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskPublishCharge;
use App\Modules\Task\Services\TaskClaimService;
use App\Modules\Task\Services\TaskSubmissionService;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TalentPublisherDepositFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
        FeatureFlag::query()->where('code', 'module_talent')->update([
            'mode' => 'enabled',
            'rollout_percentage' => 100,
        ]);
    }

    public function test_talent_publisher_endpoints_follow_talent_module_gate(): void
    {
        FeatureFlag::query()->where('code', 'module_talent')->update([
            'mode' => 'disabled',
            'rollout_percentage' => 0,
        ]);
        [, $userToken] = $this->phoneLogin('13800138200');
        $miniHeaders = ['X-Client-Platform' => 'wechat-mini'];

        $this->withToken($userToken)->withHeaders($miniHeaders)->getJson('/api/v1/me/talent-publisher')
            ->assertForbidden()
            ->assertJsonPath('code', 'MODULE_DISABLED')
            ->assertJsonPath('details.module', 'module_talent');
        $this->withToken($userToken)->withHeaders($miniHeaders)
            ->postJson('/api/v1/me/talent-publisher/applications', ['applicant_type' => 'individual', 'reason' => '申请发布达人任务。'])
            ->assertForbidden()
            ->assertJsonPath('code', 'MODULE_DISABLED')
            ->assertJsonPath('details.module', 'module_talent');

        FeatureFlag::query()->where('code', 'module_talent')->update([
            'mode' => 'enabled',
            'rollout_percentage' => 100,
        ]);
        $this->withToken($userToken)->withHeaders($miniHeaders)->getJson('/api/v1/me/talent-publisher')
            ->assertOk();
    }

    public function test_user_applies_and_task_reviewer_approves_talent_publisher(): void
    {
        [$user, $userToken] = $this->phoneLogin('13800138201');
        [$reviewerToken] = $this->adminLogin('talent-publisher-reviewer', 'task_reviewer');
        [$superToken] = $this->adminLogin('talent-publisher-super-pool', 'super_admin');

        $this->withToken($userToken)->getJson('/api/v1/me/talent-publisher')
            ->assertOk()
            ->assertJsonPath('data.can_publish_talent_tasks', false)
            ->assertJsonPath('data.application', null);

        $this->withToken($userToken)
            ->withHeaders(['Idempotency-Key' => 'talent-publisher-apply-0001'])
            ->postJson('/api/v1/me/talent-publisher/applications', ['applicant_type' => 'individual', 'reason' => '长期发布达人探店任务。'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.applicant_type', 'individual');

        $this->withToken($reviewerToken)->getJson('/api/v1/admin/talent-publisher-applications?status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.user.id', $user->public_id)
            ->assertJsonPath('data.items.0.status', 'pending');

        $applicationId = $this->withToken($reviewerToken)->getJson('/api/v1/admin/talent-publisher-applications?status=pending')
            ->json('data.items.0.id');
        $this->withToken($reviewerToken)
            ->postJson('/api/v1/admin/talent-publisher-applications/'.$applicationId.'/review', [
                'decision' => 'approve', 'note' => '资料与用途核验通过。',
            ])->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.applicant_type', 'individual');

        $this->withToken($userToken)->getJson('/api/v1/me/talent-publisher')
            ->assertOk()
            ->assertJsonPath('data.can_publish_talent_tasks', true)
            ->assertJsonPath('data.publisher_type', 'individual')
            ->assertJsonPath('data.application.status', 'approved');
        $this->withToken($userToken)->getJson('/api/v1/me')
            ->assertJsonPath('data.can_publish_talent_tasks', true);

        $publisherToken = $this->withToken($userToken)->postJson('/api/v1/me/task-publisher-session')
            ->assertCreated()
            ->assertJsonPath('data.publisher.can_publish', true)
            ->json('data.access_token');

        [$pool] = [$this->createPool($superToken, 'talent-publisher-points-pool')];
        $this->withToken($publisherToken)
            ->withHeaders(['Idempotency-Key' => 'talent-publisher-normal-task-01'])
            ->postJson('/api/v1/task-publisher/tasks', $this->taskPayload($pool['id'], false))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'TALENT_PUBLISHER_TALENT_ONLY');

        $this->withToken($publisherToken)
            ->withHeaders(['Idempotency-Key' => 'talent-publisher-talent-task-01'])
            ->postJson('/api/v1/task-publisher/tasks', $this->taskPayload($pool['id'], true))
            ->assertCreated()
            ->assertJsonPath('data.talent_only', true);
    }

    public function test_publishing_talent_task_charges_fee_and_holds_deposit_then_refunds_after_rewards_delivered(): void
    {
        [$user, $userToken] = $this->phoneLogin('13800138202');
        [$adminToken, $admin] = $this->adminLogin('talent-publisher-super', 'super_admin');
        $this->approvePublisher($user, $userToken, $adminToken);
        app(AssetLedgerService::class)->changeWallet($user->fresh(), 60000, '测试充值', 'talent-publisher-topup-01', null, 'recharge');

        $pool = $this->createPool($adminToken, 'talent-publisher-publish-pool');
        $publisherToken = $this->withToken($userToken)->postJson('/api/v1/me/task-publisher-session')
            ->assertCreated()->json('data.access_token');
        $taskId = $this->withToken($publisherToken)
            ->withHeaders(['Idempotency-Key' => 'talent-publisher-publish-task-01'])
            ->postJson('/api/v1/task-publisher/tasks', $this->taskPayload($pool['id'], true, 1))
            ->assertCreated()->json('data.id');

        $this->withToken($publisherToken)
            ->withHeaders(['Idempotency-Key' => 'talent-publisher-publish-action-01'])
            ->postJson('/api/v1/task-publisher/tasks/'.$taskId.'/status', ['action' => 'publish', 'reason' => '提交达人任务发布。'])
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        $task = Task::query()->where('public_id', $taskId)->firstOrFail();
        $charge = TaskPublishCharge::query()->where('task_id', $task->id)->firstOrFail();
        $this->assertSame('held', $charge->status);
        $this->assertSame(9900, $charge->fee_cents);
        $this->assertSame(50000, $charge->deposit_cents);
        $this->assertSame(100, $user->fresh()->assetAccount()->firstOrFail()->wallet_available_cents);
        $this->assertSame(50000, PublisherDepositAccount::query()->where('user_id', $user->id)->value('held_cents'));

        $talent = User::factory()->create(['status' => 'active', 'phone_verified_at' => now()]);
        $talent->forceFill(['is_talent' => true])->save();
        $claim = app(TaskClaimService::class)->claim($talent, $task, 'talent-publisher-claim-01');
        $submission = app(TaskSubmissionService::class)->submit($talent, $claim, ['text' => '完成达人任务', 'fields' => []], [], 'talent-publisher-submit-01');
        app(TaskSubmissionService::class)->review($admin, $submission, 'approve', null, '审核通过', 'talent-publisher-review-01');

        $this->assertSame('released', $charge->fresh()->status);
        $this->assertSame(0, PublisherDepositAccount::query()->where('user_id', $user->id)->value('held_cents'));
        $this->assertSame(50100, $user->fresh()->assetAccount()->firstOrFail()->wallet_available_cents);
        $this->withToken($publisherToken)->getJson('/api/v1/task-publisher/deposit-account')
            ->assertOk()
            ->assertJsonPath('data.held_cents', 0)
            ->assertJsonPath('data.total_released_cents', 50000);
    }

    public function test_deposit_exempt_talent_publisher_is_only_charged_service_fee(): void
    {
        [$user, $userToken] = $this->phoneLogin('13800138205');
        [$adminToken] = $this->adminLogin('talent-publisher-exempt-super', 'super_admin');
        $this->approvePublisher($user, $userToken, $adminToken);
        $application = TalentPublisherApplication::query()->where('user_id', $user->id)->firstOrFail();
        $exemptionPath = '/api/v1/admin/talent-publisher-applications/'.$application->public_id.'/deposit-exemption';

        $this->withToken($adminToken)->putJson($exemptionPath, ['exempt' => true])->assertUnprocessable();
        $this->withToken($adminToken)->putJson($exemptionPath, [
            'exempt' => true,
            'reason' => '平台核验为长期合作达人，免收发布保证金。',
        ])->assertOk()->assertJsonPath('data.deposit_exempt', true);

        $this->assertTrue($user->fresh()->talent_publish_deposit_exempt);
        $this->withToken($adminToken)->getJson('/api/v1/admin/talent-publisher-applications')
            ->assertOk()->assertJsonPath('data.items.0.deposit_exempt', true);
        $this->withToken($userToken)->getJson('/api/v1/me/talent-publisher')
            ->assertOk()
            ->assertJsonPath('data.deposit_exempt', true)
            ->assertJsonPath('data.application.deposit_exempt', true)
            ->assertJsonPath('data.deposit_account.deposit_exempt', true)
            ->assertJsonPath('data.deposit_account.configured_deposit_cents', 50000)
            ->assertJsonPath('data.deposit_account.deposit_cents', 0);
        $this->withToken($userToken)->getJson('/api/v1/me')
            ->assertOk()->assertJsonPath('data.talent_publish_deposit_exempt', true);
        $audit = OperationLog::query()->where('action', 'talent_publisher_application.deposit_exemption')->firstOrFail();
        $this->assertSame('平台核验为长期合作达人，免收发布保证金。', $audit->reason);

        app(AssetLedgerService::class)->changeWallet($user->fresh(), 10000, '测试充值', 'talent-publisher-topup-exempt', null, 'recharge');
        $pool = $this->createPool($adminToken, 'talent-publisher-exempt-pool');
        $publisherToken = $this->withToken($userToken)->postJson('/api/v1/me/task-publisher-session')
            ->assertCreated()->json('data.access_token');
        $taskId = $this->withToken($publisherToken)
            ->withHeaders(['Idempotency-Key' => 'talent-publisher-exempt-task-01'])
            ->postJson('/api/v1/task-publisher/tasks', $this->taskPayload($pool['id'], true, 1))
            ->assertCreated()->json('data.id');
        $this->withToken($publisherToken)
            ->withHeaders(['Idempotency-Key' => 'talent-publisher-exempt-publish-01'])
            ->postJson('/api/v1/task-publisher/tasks/'.$taskId.'/status', ['action' => 'publish', 'reason' => '免保证金发布达人任务。'])
            ->assertOk()->assertJsonPath('data.status', 'published');

        $task = Task::query()->where('public_id', $taskId)->firstOrFail();
        $charge = TaskPublishCharge::query()->where('task_id', $task->id)->firstOrFail();
        $this->assertSame(9900, $charge->fee_cents);
        $this->assertSame(0, $charge->deposit_cents);
        $this->assertSame(100, $user->fresh()->assetAccount()->firstOrFail()->wallet_available_cents);
        $this->assertSame(0, PublisherDepositAccount::query()->where('user_id', $user->id)->value('held_cents'));
        $this->assertSame(0, PublisherDepositTransaction::query()->where('user_id', $user->id)->count());
        $this->withToken($publisherToken)->getJson('/api/v1/task-publisher/deposit-account')
            ->assertOk()
            ->assertJsonPath('data.deposit_exempt', true)
            ->assertJsonPath('data.configured_deposit_cents', 50000)
            ->assertJsonPath('data.deposit_cents', 0)
            ->assertJsonCount(0, 'data.transactions');
    }

    public function test_publish_fails_without_enough_wallet_balance(): void
    {
        [$user, $userToken] = $this->phoneLogin('13800138203');
        [$adminToken] = $this->adminLogin('talent-publisher-no-balance-super', 'super_admin');
        $this->approvePublisher($user, $userToken, $adminToken);

        $pool = $this->createPool($adminToken, 'talent-publisher-no-balance-pool');
        $publisherToken = $this->withToken($userToken)->postJson('/api/v1/me/task-publisher-session')
            ->assertCreated()->json('data.access_token');
        $taskId = $this->withToken($publisherToken)
            ->withHeaders(['Idempotency-Key' => 'talent-publisher-no-balance-task'])
            ->postJson('/api/v1/task-publisher/tasks', $this->taskPayload($pool['id'], true, 1))
            ->assertCreated()->json('data.id');

        $this->withToken($publisherToken)
            ->withHeaders(['Idempotency-Key' => 'talent-publisher-no-balance-publish'])
            ->postJson('/api/v1/task-publisher/tasks/'.$taskId.'/status', ['action' => 'publish', 'reason' => '余额不足时尝试发布。'])
            ->assertUnprocessable();

        $this->assertSame('draft', Task::query()->where('public_id', $taskId)->firstOrFail()->status);
        $this->assertSame(0, TaskPublishCharge::query()->count());
    }

    public function test_closing_a_published_talent_task_refunds_held_deposit(): void
    {
        [$user, $userToken] = $this->phoneLogin('13800138204');
        [$adminToken] = $this->adminLogin('talent-publisher-close-super', 'super_admin');
        $this->approvePublisher($user, $userToken, $adminToken);
        app(AssetLedgerService::class)->changeWallet($user->fresh(), 60000, '测试充值', 'talent-publisher-topup-close', null, 'recharge');

        $pool = $this->createPool($adminToken, 'talent-publisher-close-pool');
        $publisherToken = $this->withToken($userToken)->postJson('/api/v1/me/task-publisher-session')
            ->assertCreated()->json('data.access_token');
        $taskId = $this->withToken($publisherToken)
            ->withHeaders(['Idempotency-Key' => 'talent-publisher-close-task-01'])
            ->postJson('/api/v1/task-publisher/tasks', $this->taskPayload($pool['id'], true, 1))
            ->assertCreated()->json('data.id');
        $this->withToken($publisherToken)
            ->withHeaders(['Idempotency-Key' => 'talent-publisher-close-publish-01'])
            ->postJson('/api/v1/task-publisher/tasks/'.$taskId.'/status', ['action' => 'publish', 'reason' => '发布达人任务。'])
            ->assertOk()->assertJsonPath('data.status', 'published');

        $task = Task::query()->where('public_id', $taskId)->firstOrFail();
        $charge = TaskPublishCharge::query()->where('task_id', $task->id)->firstOrFail();
        $this->assertSame('held', $charge->status);
        $this->assertSame(50000, PublisherDepositAccount::query()->where('user_id', $user->id)->value('held_cents'));

        // 后台以「终止不补偿」关闭任务，任务不会再自然走完，发布人保证金必须退还，避免资金锁死。
        $this->withToken($adminToken)
            ->withHeaders(['Idempotency-Key' => 'talent-publisher-close-action-01'])
            ->postJson('/api/v1/admin/tasks/'.$task->public_id.'/status', [
                'action' => 'close',
                'reason' => '运营关闭，退还保证金。',
                'existing_claim_policy' => 'terminate_without_compensation',
            ])->assertOk()->assertJsonPath('data.status', 'closed');

        $this->assertSame('released', $charge->fresh()->status);
        $this->assertSame(0, PublisherDepositAccount::query()->where('user_id', $user->id)->value('held_cents'));
        // 60000 - 9900 手续费(不退) - 50000 保证金冻结 + 50000 保证金退还 = 50100。
        $this->assertSame(50100, $user->fresh()->assetAccount()->firstOrFail()->wallet_available_cents);
    }

    private function approvePublisher(User $user, string $userToken, string $adminToken): void
    {
        $this->withToken($userToken)
            ->withHeaders(['Idempotency-Key' => 'talent-publisher-apply-'.$user->id])
            ->postJson('/api/v1/me/talent-publisher/applications', ['applicant_type' => 'individual', 'reason' => '申请发布达人任务。'])
            ->assertCreated();
        $applicationId = $this->withToken($adminToken)->getJson('/api/v1/admin/talent-publisher-applications?status=pending')
            ->assertOk()->json('data.items.0.id');
        $this->withToken($adminToken)
            ->postJson('/api/v1/admin/talent-publisher-applications/'.$applicationId.'/review', ['decision' => 'approve'])
            ->assertOk();
    }

    /** @return array<string, mixed> */
    private function createPool(string $token, string $key): array
    {
        return $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => $key.'-budget-key'])
            ->postJson('/api/v1/admin/reward-budget-pools', [
                'name' => $key,
                'asset_type' => 'points',
                'total_amount' => 10000,
                'reason' => '初始化达人任务发布测试预算池。',
            ])->assertCreated()->json('data');
    }

    /** @return array<string, mixed> */
    private function taskPayload(string $poolId, bool $talentOnly, int $quota = 10): array
    {
        return [
            'visibility' => 'public',
            'category' => 'campaign',
            'task_type' => 'one_time',
            'participation_mode' => 'claim_and_submit',
            'verification_mode' => 'manual',
            'title' => '达人任务发布测试',
            'description' => '达人专属任务发布与保证金流程验证。',
            'tags' => ['达人'],
            'talent_only' => $talentOnly,
            'talent_category_code' => $talentOnly ? 'fun' : null,
            'rewards' => [['type' => 'points', 'points' => 10]],
            'reward_budgets' => [['reward_sequence' => 1, 'budget_pool_id' => $poolId]],
            'reward_quota_total' => $quota,
            'completion_window_hours' => 24,
            'submission_limit' => 3,
            'review_deadline_hours' => 48,
            'appeal_deadline_days' => 7,
            'appeal_limit' => 1,
            'claim_starts_at' => now()->subMinute()->toIso8601String(),
            'claim_ends_at' => now()->addDays(5)->toIso8601String(),
            'submit_ends_at' => now()->addDays(7)->toIso8601String(),
            'rules' => [],
        ];
    }

    /** @return array{User, string} */
    private function phoneLogin(string $phone): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'talent-publisher-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();

        return [
            User::query()->where('public_id', $login->json('data.user.id'))->firstOrFail(),
            $login->json('data.access_token'),
        ];
    }

    /** @return array{string, AdminUser} */
    private function adminLogin(string $account, string $role): array
    {
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => $account,
            'password' => 'AdminPassword12345!',
        ]);
        $admin->roles()->attach(Role::query()->where('code', $role)->value('id'));
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account,
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');

        return [$token, $admin];
    }
}
