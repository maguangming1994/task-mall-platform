<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Audit\Models\OperationLog;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskMaterialBatch;
use App\Modules\Task\Models\TaskPublisher;
use App\Modules\Task\Models\TaskPublisherSession;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class UserTaskPublishingPermissionFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
    }

    public function test_grant_requires_rbac_reason_and_creates_a_non_login_service_principal(): void
    {
        [$user, $userToken] = $this->phoneLogin('13800138101');
        [$operationsToken] = $this->adminLogin('task-permission-operations', 'operations_admin');
        [$superToken] = $this->adminLogin('task-permission-super', 'super_admin');

        $this->withToken($userToken)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.can_publish_tasks', false);
        $this->withToken($userToken)->postJson('/api/v1/me/task-publisher-session')
            ->assertForbidden()
            ->assertJsonPath('code', 'PUBLISHER_PERMISSION_DENIED')
            ->assertJsonPath('message', '当前账号未获任务发布权限，请联系管理员开通。');

        $path = '/api/v1/admin/user-center/users/'.$user->public_id.'/task-publishing-permission';
        $this->withToken($operationsToken)->putJson($path, ['granted' => true, 'reason' => '核验用户发布用途合规。'])
            ->assertForbidden()
            ->assertJsonPath('code', 'ADMIN_PERMISSION_DENIED');
        $this->withToken($superToken)->putJson($path, ['granted' => true])
            ->assertUnprocessable();

        $grant = $this->withToken($superToken)->putJson($path, [
            'granted' => true,
            'reason' => '已核验用户身份及校园任务发布用途。',
        ])->assertOk()
            ->assertJsonPath('data.granted', true)
            ->assertJsonPath('data.status', 'granted');

        $publisher = TaskPublisher::query()->where('linked_user_id', $user->id)->firstOrFail();
        $proxy = $publisher->adminUser()->firstOrFail();
        $this->assertSame($publisher->public_id, $grant->json('data.publisher_id'));
        $this->assertTrue($proxy->is_service_account);
        $this->assertSame(0, $proxy->roles()->count());

        $this->withToken($userToken)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.can_publish_tasks', true);
        $this->withToken($superToken)->getJson('/api/v1/admin/user-center/users')
            ->assertOk()
            ->assertJsonPath('data.items.0.task_publishing_permission.granted', true)
            ->assertJsonPath('data.items.0.task_publishing_permission.publisher_id', $publisher->public_id);

        $proxy->update(['password' => 'KnownServicePassword123!']);
        $this->postJson('/api/v1/admin/auth/login', [
            'account' => $proxy->account,
            'password' => 'KnownServicePassword123!',
        ])->assertUnauthorized()->assertJsonPath('code', 'ADMIN_AUTH_INVALID_CREDENTIALS');
        $this->postJson('/api/v1/task-publisher/session', [
            'account' => $proxy->account,
            'password' => 'KnownServicePassword123!',
        ])->assertUnauthorized()->assertJsonPath('code', 'PUBLISHER_AUTH_INVALID');

        $audit = OperationLog::query()->where('action', 'user.task_publishing_permission_granted')->firstOrFail();
        $this->assertSame('已核验用户身份及校园任务发布用途。', $audit->reason);
        $this->assertSame($user->public_id, $audit->subject_id);
    }

    public function test_publisher_material_batch_ownership_and_capacity(): void
    {
        [$user, $userToken] = $this->phoneLogin('13800138102');
        [$superToken] = $this->adminLogin('task-owner-super', 'super_admin');
        $path = '/api/v1/admin/user-center/users/'.$user->public_id.'/task-publishing-permission';
        $this->withToken($superToken)->putJson($path, [
            'granted' => true,
            'reason' => '授权该用户发布校园活动任务。',
        ])->assertOk();

        $publisher = TaskPublisher::query()->where('linked_user_id', $user->id)->firstOrFail();
        $proxyId = $publisher->admin_user_id;
        $publisherToken = $this->withToken($userToken)->postJson('/api/v1/me/task-publisher-session')
            ->assertCreated()
            ->assertJsonPath('data.publisher.publisher_type', 'user')
            ->assertJsonPath('data.publisher.admin_display_name', $user->nickname)
            ->assertJsonPath('data.publisher.can_publish', true)
            ->json('data.access_token');

        $pool = $this->withToken($superToken)
            ->withHeaders(['Idempotency-Key' => 'user-publisher-points-pool-01'])
            ->postJson('/api/v1/admin/reward-budget-pools', [
                'name' => '用户发布专项积分池',
                'asset_type' => 'points',
                'total_amount' => 10000,
                'reason' => '初始化用户发布专项测试预算。',
            ])->assertCreated()->json('data');

        $batchId = $this->withToken($superToken)->postJson('/api/v1/admin/task-material-batches', [
            'name' => '专项测试素材', 'slot_definitions' => [['key' => 'photo', 'label' => '图片']],
            'release_policy' => 'usage_based',
        ])->assertCreated()->json('data.id');
        $this->withToken($superToken)->post("/api/v1/admin/task-material-batches/{$batchId}/sets", [
            'files' => ['photo' => [UploadedFile::fake()->image('sample.png', 57, 82)]],
        ])->assertCreated();
        $list = '/api/v1/task-publisher/material-batches';
        $this->withToken($publisherToken)->getJson($list)->assertOk()->assertJsonCount(0, 'data');
        $payload = $this->taskPayload($pool['id']);
        $payload['material_batch_id'] = $batchId;
        $payload['reward_quota_total'] = 1;
        $this->withToken($publisherToken)->withHeaders(['Idempotency-Key' => 'publisher-foreign-material'])
            ->postJson('/api/v1/task-publisher/tasks', $payload)->assertStatus(422);
        TaskMaterialBatch::where('public_id', $batchId)->update(['created_by_admin_id' => $proxyId]);
        $this->withToken($publisherToken)->getJson($list)->assertOk()->assertJsonPath('data.0.id', $batchId);
        $this->withToken($publisherToken)->withHeaders(['Idempotency-Key' => 'publisher-material-over-capacity'])
            ->postJson('/api/v1/task-publisher/tasks', ['reward_quota_total' => 2] + $payload)->assertStatus(422);
        $payload += ['batch_platform' => 'xiaohongshu', 'batch_limit' => 10, 'batch_followers' => 50];
        $response = $this->withToken($publisherToken)->withHeaders(['Idempotency-Key' => 'publisher-own-material'])
            ->postJson('/api/v1/task-publisher/tasks', $payload)->assertCreated()
            ->assertJsonPath('data.material_batch.id', $batchId)
            ->assertJsonPath('data.account_batch.platform', 'xiaohongshu')
            ->assertJsonPath('data.account_batch.limit', 10)
            ->assertJsonPath('data.account_batch.followers', 50);
        $this->withToken($publisherToken)->getJson('/api/v1/task-publisher/tasks/'.$response->json('data.id').'/batches')
            ->assertOk()->assertJsonCount(0, 'data.items');
    }

    public function test_authorized_user_can_exchange_session_create_tasks_and_regrant_reuses_ownership(): void
    {
        [$user, $userToken] = $this->phoneLogin('13800138102');
        [$superToken] = $this->adminLogin('task-owner-super', 'super_admin');
        $path = '/api/v1/admin/user-center/users/'.$user->public_id.'/task-publishing-permission';
        $this->withToken($superToken)->putJson($path, [
            'granted' => true,
            'reason' => '授权该用户发布校园活动任务。',
        ])->assertOk();

        $publisher = TaskPublisher::query()->where('linked_user_id', $user->id)->firstOrFail();
        $proxyId = $publisher->admin_user_id;
        $publisherToken = $this->withToken($userToken)->postJson('/api/v1/me/task-publisher-session')
            ->assertCreated()
            ->assertJsonPath('data.publisher.publisher_type', 'user')
            ->assertJsonPath('data.publisher.admin_display_name', $user->nickname)
            ->assertJsonPath('data.publisher.can_publish', true)
            ->json('data.access_token');

        $pool = $this->withToken($superToken)
            ->withHeaders(['Idempotency-Key' => 'user-publisher-points-pool-01'])
            ->postJson('/api/v1/admin/reward-budget-pools', [
                'name' => '用户发布专项积分池',
                'asset_type' => 'points',
                'total_amount' => 10000,
                'reason' => '初始化用户发布专项测试预算。',
            ])->assertCreated()->json('data');

        $created = $this->withToken($publisherToken)
            ->withHeaders(['Idempotency-Key' => 'authorized-user-task-0001'])
            ->postJson('/api/v1/task-publisher/tasks', $this->taskPayload($pool['id']))
            ->assertCreated()
            ->assertJsonPath('data.publisher.publisher_type', 'user')
            ->assertJsonPath('data.publisher.display_name', $user->nickname);
        $task = Task::query()->where('public_id', $created->json('data.id'))->firstOrFail();
        $this->assertSame($proxyId, $task->created_by_admin_id);

        [$otherUser, $otherUserToken] = $this->phoneLogin('13800138104');
        $this->withToken($superToken)->putJson(
            '/api/v1/admin/user-center/users/'.$otherUser->public_id.'/task-publishing-permission',
            ['granted' => true, 'reason' => '授权另一名用户验证任务所有权隔离。'],
        )->assertOk();
        $otherPublisherToken = $this->withToken($otherUserToken)->postJson('/api/v1/me/task-publisher-session')
            ->assertCreated()->json('data.access_token');
        $this->withToken($otherPublisherToken)->getJson('/api/v1/task-publisher/tasks/'.$task->public_id)
            ->assertNotFound();
        $this->withToken($otherPublisherToken)->getJson('/api/v1/task-publisher/tasks/'.$task->public_id.'/batches')
            ->assertNotFound();
        $this->withToken($otherPublisherToken)->getJson('/api/v1/task-publisher/tasks')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');

        $this->withToken($superToken)->putJson($path, [
            'granted' => false,
            'reason' => '用户申请暂停任务发布权限。',
        ])->assertOk()
            ->assertJsonPath('data.granted', false)
            ->assertJsonPath('data.status', 'revoked');
        $this->assertNotNull(TaskPublisherSession::query()->where('task_publisher_id', $publisher->id)->firstOrFail()->revoked_at);
        $this->assertSame(0, TaskPublisherSession::query()->where('task_publisher_id', $publisher->id)->whereNull('revoked_at')->count());
        $this->withToken($publisherToken)->getJson('/api/v1/task-publisher/profile')
            ->assertForbidden()
            ->assertJsonPath('code', 'PUBLISHER_PERMISSION_REVOKED');
        $this->withToken($publisherToken)->postJson('/api/v1/task-publisher/tasks', [])
            ->assertForbidden()
            ->assertJsonPath('code', 'PUBLISHER_PERMISSION_REVOKED');
        $this->withToken($userToken)->getJson('/api/v1/me')->assertJsonPath('data.can_publish_tasks', false);
        $this->withToken($userToken)->postJson('/api/v1/me/task-publisher-session')
            ->assertForbidden()
            ->assertJsonPath('code', 'PUBLISHER_PERMISSION_DENIED');

        $this->withToken($superToken)->putJson($path, [
            'granted' => true,
            'reason' => '复核通过，恢复校园任务发布权限。',
        ])->assertOk()->assertJsonPath('data.publisher_id', $publisher->public_id);
        $regranted = TaskPublisher::query()->where('linked_user_id', $user->id)->firstOrFail();
        $this->assertSame($publisher->id, $regranted->id);
        $this->assertSame($proxyId, $regranted->admin_user_id);

        $newToken = $this->withToken($userToken)->postJson('/api/v1/me/task-publisher-session')
            ->assertCreated()->json('data.access_token');
        $this->withToken($newToken)->getJson('/api/v1/task-publisher/tasks')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $task->public_id);
    }

    public function test_inactive_user_cannot_be_granted_and_disabling_a_granted_user_revokes_effective_access(): void
    {
        [$user, $userToken] = $this->phoneLogin('13800138103');
        [$superToken] = $this->adminLogin('inactive-user-super', 'super_admin');
        $path = '/api/v1/admin/user-center/users/'.$user->public_id.'/task-publishing-permission';

        $user->update(['status' => 'disabled']);
        $this->withToken($superToken)->putJson($path, [
            'granted' => true,
            'reason' => '尝试向停用用户授权发布权限。',
        ])->assertUnprocessable();
        $this->assertFalse($user->fresh()->can_publish_tasks);

        $user->update(['status' => 'active']);
        $this->withToken($superToken)->putJson($path, [
            'granted' => true,
            'reason' => '用户恢复正常后完成授权复核。',
        ])->assertOk();
        $publisherToken = $this->withToken($userToken)->postJson('/api/v1/me/task-publisher-session')
            ->assertCreated()->json('data.access_token');

        $user->update(['status' => 'disabled']);
        $this->withToken($publisherToken)->getJson('/api/v1/task-publisher/profile')
            ->assertForbidden()
            ->assertJsonPath('code', 'PUBLISHER_PERMISSION_REVOKED');
    }

    public function test_task_publish_options_can_be_managed_and_only_enabled_items_are_exposed(): void
    {
        [$adminToken, $admin] = $this->adminLogin('task-publish-option-admin', 'platform_admin');
        $publisherToken = $this->postJson('/api/v1/task-publisher/session', [
            'account' => $admin->account,
            'password' => 'AdminPassword12345!',
        ])->assertCreated()->json('data.access_token');

        $adminOptions = $this->withToken($adminToken)->getJson('/api/v1/admin/task-publish-options')
            ->assertOk()->json('data');
        $talentScenario = collect($adminOptions['scenarios'])->firstWhere('code', 'talent_task');
        $this->assertNotNull($talentScenario);
        $this->assertTrue($talentScenario['talent_only']);
        $this->assertArrayHasKey('id', $talentScenario);
        $this->assertArrayHasKey('description', $talentScenario);
        $this->assertArrayHasKey('sort', $talentScenario);
        $this->assertArrayHasKey('enabled', $talentScenario);
        $publisherOptions = $this->withToken($publisherToken)->getJson('/api/v1/task-publisher/options')
            ->assertOk()->json('data');
        $this->assertContains('talent_task', array_column($publisherOptions['scenarios'], 'code'));
        $this->assertContains('校园活动', array_column($publisherOptions['tags'], 'name'));

        $scenarioId = $this->withToken($adminToken)->postJson('/api/v1/admin/task-publish-options/scenarios', [
            'code' => 'campus_popup',
            'name' => '校园快闪',
            'description' => '校园线下快闪活动。',
            'talent_only' => false,
            'sort' => 55,
            'enabled' => true,
        ])->assertCreated()->assertJsonPath('data.scenario.code', 'campus_popup')->json('data.scenario.id');
        $tagId = $this->withToken($adminToken)->postJson('/api/v1/admin/task-publish-options/tags', [
            'name' => '线下打卡',
            'sort' => 55,
            'enabled' => true,
        ])->assertCreated()->assertJsonPath('data.tag.name', '线下打卡')->json('data.tag.id');

        $this->withToken($adminToken)->putJson('/api/v1/admin/task-publish-options/scenarios/'.$scenarioId, [
            'code' => 'campus_popup_changed',
            'name' => '校园快闪活动',
            'description' => '更新后的校园快闪活动。',
            'talent_only' => false,
            'sort' => 5,
            'enabled' => true,
        ])->assertOk()
            ->assertJsonPath('data.scenario.code', 'campus_popup')
            ->assertJsonPath('data.scenario.name', '校园快闪活动')
            ->assertJsonPath('data.scenario.sort', 5);
        $this->withToken($adminToken)->putJson('/api/v1/admin/task-publish-options/tags/'.$tagId, [
            'name' => '校园打卡',
            'sort' => 5,
            'enabled' => true,
        ])->assertOk()->assertJsonPath('data.tag.name', '校园打卡');

        $publisherOptions = $this->withToken($publisherToken)->getJson('/api/v1/task-publisher/options')
            ->assertOk()->json('data');
        $this->assertContains('campus_popup', array_column($publisherOptions['scenarios'], 'code'));
        $this->assertContains('校园打卡', array_column($publisherOptions['tags'], 'name'));
        $this->assertNotContains('线下打卡', array_column($publisherOptions['tags'], 'name'));

        $this->withToken($adminToken)->putJson('/api/v1/admin/task-publish-options/scenarios/'.$scenarioId, [
            'code' => 'campus_popup', 'name' => '校园快闪活动', 'talent_only' => false, 'sort' => 5, 'enabled' => false,
        ])->assertOk()->assertJsonPath('data.scenario.enabled', false);
        $this->withToken($adminToken)->putJson('/api/v1/admin/task-publish-options/tags/'.$tagId, [
            'name' => '校园打卡', 'sort' => 5, 'enabled' => false,
        ])->assertOk()->assertJsonPath('data.tag.enabled', false);
        $publisherOptions = $this->withToken($publisherToken)->getJson('/api/v1/task-publisher/options')
            ->assertOk()->json('data');
        $this->assertNotContains('campus_popup', array_column($publisherOptions['scenarios'], 'code'));
        $this->assertNotContains('校园打卡', array_column($publisherOptions['tags'], 'name'));
        $this->assertTrue(OperationLog::query()->where('action', 'task_publish_option.scenario.create')->exists());
        $this->assertTrue(OperationLog::query()->where('action', 'task_publish_option.tag.update')->exists());
    }

    public function test_user_frontend_keeps_latest_two_drafts_and_talent_scenario_forces_talent_only(): void
    {
        [$adminToken, $admin] = $this->adminLogin('task-draft-retention-admin', 'super_admin');
        $admin->roles()->attach(Role::query()->where('code', 'platform_admin')->value('id'));
        $publisherToken = $this->postJson('/api/v1/task-publisher/session', [
            'account' => $admin->account,
            'password' => 'AdminPassword12345!',
        ])->assertCreated()->json('data.access_token');
        $pool = $this->withToken($adminToken)
            ->withHeaders(['Idempotency-Key' => 'task-draft-retention-pool-01'])
            ->postJson('/api/v1/admin/reward-budget-pools', [
                'name' => '用户端草稿保留测试预算池',
                'asset_type' => 'points',
                'total_amount' => 10000,
                'reason' => '初始化用户端草稿保留测试预算。',
            ])->assertCreated()->json('data');

        $taskIds = [];
        foreach ([1, 2, 3] as $sequence) {
            $payload = $this->taskPayload($pool['id']);
            if ($sequence === 3) {
                $payload['business_scenario'] = 'talent_task';
                $payload['talent_only'] = false;
                $payload['talent_category_code'] = 'fun';
            }
            $response = $this->withToken($publisherToken)
                ->withHeaders(['Idempotency-Key' => 'task-draft-retention-task-0'.$sequence])
                ->postJson('/api/v1/task-publisher/tasks', $payload)
                ->assertCreated();
            if ($sequence === 3) {
                $response->assertJsonPath('data.business_scenario', 'talent_task')
                    ->assertJsonPath('data.talent_only', true);
            }
            $taskIds[] = $response->json('data.id');
        }

        $oldest = Task::query()->where('public_id', $taskIds[0])->firstOrFail();
        $this->assertSame('archived', $oldest->status);
        $this->assertNotNull($oldest->closed_at);
        $this->assertSame(2, $oldest->lock_version);
        $this->assertSame('draft', Task::query()->where('public_id', $taskIds[1])->value('status'));
        $this->assertSame('draft', Task::query()->where('public_id', $taskIds[2])->value('status'));

        $items = $this->withToken($publisherToken)->getJson('/api/v1/task-publisher/tasks')
            ->assertOk()->assertJsonCount(2, 'data.items')->json('data.items');
        $this->assertSame([$taskIds[2], $taskIds[1]], array_column($items, 'id'));
        $this->assertNotContains($taskIds[0], array_column($items, 'id'));
        $this->assertSame('talent_task', $items[0]['business_scenario']);
        $this->assertTrue($items[0]['talent_only']);
    }

    public function test_talent_task_requires_talent_category(): void
    {
        [$adminToken, $admin] = $this->adminLogin('talent-category-required-admin', 'super_admin');
        $admin->roles()->attach(Role::query()->where('code', 'platform_admin')->value('id'));
        $publisherToken = $this->postJson('/api/v1/task-publisher/session', [
            'account' => $admin->account,
            'password' => 'AdminPassword12345!',
        ])->assertCreated()->json('data.access_token');
        $pool = $this->withToken($adminToken)
            ->withHeaders(['Idempotency-Key' => 'talent-category-required-pool-01'])
            ->postJson('/api/v1/admin/reward-budget-pools', [
                'name' => '达人任务类目必填测试预算池',
                'asset_type' => 'points',
                'total_amount' => 10000,
                'reason' => '初始化达人任务类目必填测试预算。',
            ])->assertCreated()->json('data');

        $payload = $this->taskPayload($pool['id']);
        $payload['business_scenario'] = 'talent_task';
        $payload['talent_category_code'] = null;

        $this->withToken($publisherToken)
            ->withHeaders(['Idempotency-Key' => 'talent-category-required-task-01'])
            ->postJson('/api/v1/task-publisher/tasks', $payload)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_FAILED')
            ->assertJsonPath('details.errors.talent_category_code.0', '达人任务必须选择达人任务类目。');

        $payload['talent_category_code'] = 'fun';
        $this->withToken($publisherToken)
            ->withHeaders(['Idempotency-Key' => 'talent-category-required-task-02'])
            ->postJson('/api/v1/task-publisher/tasks', $payload)
            ->assertCreated()
            ->assertJsonPath('data.talent_category_code', 'fun');
    }

    public function test_legacy_platform_admin_publisher_login_still_works(): void
    {
        $admin = AdminUser::query()->create([
            'account' => 'legacy-front-publisher',
            'display_name' => '原后台发布管理员',
            'password' => 'AdminPassword12345!',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'platform_admin')->value('id'));

        $token = $this->postJson('/api/v1/task-publisher/session', [
            'account' => $admin->account,
            'password' => 'AdminPassword12345!',
        ])->assertCreated()
            ->assertJsonPath('data.publisher.publisher_type', 'platform_admin')
            ->assertJsonPath('data.publisher.can_publish', true)
            ->json('data.access_token');

        $this->withToken($token)->getJson('/api/v1/task-publisher/profile')
            ->assertOk()
            ->assertJsonPath('data.publisher_type', 'platform_admin');
    }

    /** @return array{User, string} */
    private function phoneLogin(string $phone): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'publisher-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', [
            'phone' => $phone,
            'purpose' => 'login',
        ], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', [
            'phone' => $phone,
            'verification_code' => '246810',
        ], $headers)->assertOk();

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

    /** @return array<string, mixed> */
    private function taskPayload(string $poolId): array
    {
        return [
            'visibility' => 'public',
            'category' => 'campaign',
            'task_type' => 'one_time',
            'participation_mode' => 'claim_and_submit',
            'verification_mode' => 'manual',
            'title' => '用户授权发布测试任务',
            'description' => '提交真实材料后由平台审核。',
            'tags' => ['校园活动'],
            'rewards' => [['type' => 'points', 'points' => 10]],
            'reward_budgets' => [['reward_sequence' => 1, 'budget_pool_id' => $poolId]],
            'reward_quota_total' => 10,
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
}
