<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskMaterialBatch;
use App\Modules\Task\Models\TaskMaterialSet;
use App\Modules\Task\Models\TaskRewardBudget;
use App\Modules\Task\Services\TaskClaimService;
use App\Modules\Task\Services\TaskSubmissionService;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TaskAdminCancelAndBlacklistFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_cancel_a_submitted_claim_and_release_reserved_rewards(): void
    {
        [$token, , $task] = $this->publishedTask('admin-cancel', [['type' => 'points', 'points' => 10]]);
        $user = $this->eligibleUser();
        $claim = app(TaskClaimService::class)->claim($user, $task, 'admin-cancel-claim');
        app(TaskSubmissionService::class)->submit($user, $claim, ['text' => '已按步骤完成任务', 'fields' => []], [], 'admin-cancel-submit');

        $this->withToken($token)
            ->get('/api/v1/admin/task-claims?task_id='.$task->public_id)
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.status', 'submitted')
            ->assertJsonPath('data.items.0.cancellable', true)
            ->assertJsonPath('data.items.0.latest_submission.status', 'submitted');

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'admin-cancel-action-key'])
            ->postJson('/api/v1/admin/task-claims/'.$claim->public_id.'/cancel', ['reason' => '用户材料与任务要求不符，后台取消。'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.slot_status', 'released')
            ->assertJsonPath('data.cancellable', false);

        $this->assertSame('cancelled', $claim->fresh()->status);
        $this->assertSame('released', $claim->fresh()->slot_status);
        $this->assertSame('terminated', $claim->fresh()->execution_status);
        $this->assertDatabaseCount('task_submissions', 1);
        // 后台取消的提交用 cancelled，与用户主动撤回（withdrawn）区分，用户端不会显示「已撤回」。
        $this->assertDatabaseHas('task_submissions', ['task_claim_id' => $claim->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('notification_business_events', [
            'user_id' => $user->id, 'scene_code' => 'task_claim_cancelled_by_platform',
        ]);
        $this->assertSame(0, TaskRewardBudget::query()->where('task_id', $task->id)->value('reserved_amount'));
        $this->assertDatabaseHas('task_reward_reservations', ['task_claim_id' => $claim->id, 'status' => 'released']);
        $this->assertDatabaseHas('task_claim_status_changes', ['task_claim_id' => $claim->id, 'action' => 'admin_cancel', 'actor_type' => 'admin']);

        // 同一幂等键重复提交不会再次变更状态。
        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'admin-cancel-action-key'])
            ->postJson('/api/v1/admin/task-claims/'.$claim->public_id.'/cancel', ['reason' => '重复请求。'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        // 已取消的领取记录不允许再次取消。
        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'admin-cancel-action-key-2'])
            ->postJson('/api/v1/admin/task-claims/'.$claim->public_id.'/cancel', ['reason' => '重复取消。'])
            ->assertStatus(422);
    }

    public function test_campus_agent_cannot_blacklist_user_from_another_campus(): void
    {
        $this->seed(RbacSeeder::class);
        $campusA = Campus::query()->create(['code' => 'blacklist-campus-a', 'name' => 'A 校', 'status' => 'active']);
        $campusB = Campus::query()->create(['code' => 'blacklist-campus-b', 'name' => 'B 校', 'status' => 'active']);
        $target = User::factory()->create(['campus_id' => $campusA->id, 'status' => 'active']);

        $agent = AdminUser::query()->create([
            'account' => 'blacklist-campus-agent',
            'display_name' => '黑名单校区代理',
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $agent->roles()->attach(Role::query()->where('code', 'campus_agent')->value('id'));
        $agent->campuses()->attach($campusB->id, ['is_primary' => true]);
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'blacklist-campus-agent',
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');

        $response = $this->withToken($token)
            ->withHeader('X-Campus-Id', $campusB->public_id)
            ->postJson('/api/v1/admin/task-blacklist', [
                'user_id' => $target->public_id,
                'reason' => '跨校区黑名单测试。',
            ]);
        // 严格校区上下文下会由 User 全局作用域直接返回 404，非严格上下文下由控制器返回 403。
        $this->assertContains($response->status(), [403, 404]);

        $this->assertDatabaseCount('task_user_blacklists', 0);
    }

    public function test_blacklisted_user_cannot_claim_until_admin_revokes_the_block(): void
    {
        [$token, , $task] = $this->publishedTask('blacklist', [['type' => 'points', 'points' => 10]]);
        $user = $this->eligibleUser();

        $this->withToken($token)
            ->postJson('/api/v1/admin/task-blacklist', ['user_id' => $user->public_id, 'reason' => '恶意刷单，暂停接单权限。'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.user_id', $user->public_id);

        $this->withToken($token)
            ->get('/api/v1/admin/task-blacklist?status=active')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.user_nickname', $user->nickname);
        // 限制与解除都要主动通知到用户。
        $this->assertDatabaseHas('notification_business_events', [
            'user_id' => $user->id, 'scene_code' => 'task_blacklist_added',
        ]);

        try {
            app(TaskClaimService::class)->claim($user, $task, 'blacklist-claim-blocked');
            $this->fail('Expected blacklisted user claim to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('user', $exception->errors());
        }
        $this->assertDatabaseCount('task_claims', 0);

        $entryId = $this->withToken($token)->get('/api/v1/admin/task-blacklist?status=active')->json('data.items.0.id');
        $this->withToken($token)
            ->postJson('/api/v1/admin/task-blacklist/'.$entryId.'/revoke', ['reason' => '申诉核实无违规，恢复接单权限。'])
            ->assertOk()
            ->assertJsonPath('data.status', 'revoked');
        $this->assertDatabaseHas('notification_business_events', [
            'user_id' => $user->id, 'scene_code' => 'task_blacklist_revoked',
        ]);

        $claim = app(TaskClaimService::class)->claim($user, $task, 'blacklist-claim-allowed');
        $this->assertSame('claimed', $claim->status);
    }

    public function test_pausing_and_closing_a_task_notifies_in_flight_claimants(): void
    {
        [$token, , $task] = $this->publishedTask('task-status-notify', [['type' => 'points', 'points' => 5]]);
        $user = $this->eligibleUser();
        app(TaskClaimService::class)->claim($user, $task, 'status-notify-claim');

        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'status-notify-pause'])
            ->postJson('/api/v1/admin/tasks/'.$task->public_id.'/status', [
                'action' => 'pause', 'reason' => '内容复核中，暂停新参与。',
            ])->assertOk()->assertJsonPath('data.status', 'paused');
        $this->assertDatabaseHas('notification_business_events', ['user_id' => $user->id, 'scene_code' => 'task_paused']);

        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'status-notify-close'])
            ->postJson('/api/v1/admin/tasks/'.$task->public_id.'/status', [
                'action' => 'close', 'reason' => '任务提前结束。', 'existing_claim_policy' => 'continue',
            ])->assertOk()->assertJsonPath('data.status', 'closed');
        $this->assertDatabaseHas('notification_business_events', ['user_id' => $user->id, 'scene_code' => 'task_closed']);
    }

    public function test_closing_task_with_terminate_without_compensation_cancels_in_flight_claims_and_releases_budget(): void
    {
        [$token, , $task] = $this->publishedTask('close-term-no-comp', [['type' => 'points', 'points' => 10]]);
        $user = $this->eligibleUser();
        $claim = app(TaskClaimService::class)->claim($user, $task, 'close-term-no-comp-claim');
        app(TaskSubmissionService::class)->submit($user, $claim, ['text' => '已按步骤完成任务', 'fields' => []], [], 'close-term-no-comp-submit');

        $this->assertSame('submitted', $claim->fresh()->status);
        $this->assertSame(10, TaskRewardBudget::query()->where('task_id', $task->id)->value('reserved_amount'));

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'close-term-no-comp-key'])
            ->postJson('/api/v1/admin/tasks/'.$task->public_id.'/status', [
                'action' => 'close',
                'reason' => '活动提前结束，终止在途领取且不补偿。',
                'existing_claim_policy' => 'terminate_without_compensation',
            ])->assertOk()->assertJsonPath('data.status', 'closed');

        // 在途领取被终止，奖励预留释放，提交移出审核队列，不再是死单。
        $this->assertSame('cancelled', $claim->fresh()->status);
        $this->assertSame('released', $claim->fresh()->slot_status);
        $this->assertSame('terminated', $claim->fresh()->execution_status);
        $this->assertDatabaseHas('task_submissions', ['task_claim_id' => $claim->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('task_reward_reservations', ['task_claim_id' => $claim->id, 'status' => 'released']);
        $this->assertSame(0, TaskRewardBudget::query()->where('task_id', $task->id)->value('reserved_amount'));
        $this->assertDatabaseHas('notification_business_events', ['user_id' => $user->id, 'scene_code' => 'task_closed']);
    }

    public function test_closing_task_with_terminate_with_compensation_approves_claim_and_issues_reward(): void
    {
        [$token, , $task] = $this->publishedTask('close-term-comp', [['type' => 'points', 'points' => 10]]);
        $user = $this->eligibleUser();
        $claim = app(TaskClaimService::class)->claim($user, $task, 'close-term-comp-claim');

        $before = (int) ($user->assetAccount()->first()?->points_available ?? 0);
        $this->assertSame('claimed', $claim->fresh()->status);

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'close-term-comp-key'])
            ->postJson('/api/v1/admin/tasks/'.$task->public_id.'/status', [
                'action' => 'close',
                'reason' => '活动提前结束，终止在途领取并补偿。',
                'existing_claim_policy' => 'terminate_with_compensation',
            ])->assertOk()->assertJsonPath('data.status', 'closed');

        // 在途领取视为通过并发放预留奖励作为补偿。
        $this->assertSame('approved', $claim->fresh()->status);
        $this->assertSame('consumed', $claim->fresh()->slot_status);
        $this->assertDatabaseHas('task_reward_reservations', ['task_claim_id' => $claim->id, 'status' => 'issued']);
        $this->assertSame(0, TaskRewardBudget::query()->where('task_id', $task->id)->value('reserved_amount'));
        $this->assertSame($before + 10, (int) ($user->fresh()->assetAccount()->first()?->points_available ?? 0));
    }

    public function test_claim_list_and_export_expose_material_set_numbers(): void
    {
        [$token, $admin, $task] = $this->publishedTask('material-export', [['type' => 'points', 'points' => 10]]);
        $user = $this->eligibleUser();
        $claim = app(TaskClaimService::class)->claim($user, $task, 'material-export-claim');
        $batch = TaskMaterialBatch::query()->create([
            'public_id' => (string) Str::ulid(), 'name' => '素材对照导出', 'slot_definitions' => [['key' => 'storefront', 'label' => '门头图']],
            'set_count' => 1, 'status' => 'ready', 'snapshot_hash' => hash('sha256', 'material-export'),
            'release_policy' => 'usage_based', 'task_id' => $task->id, 'created_by_admin_id' => $admin->id,
        ]);
        TaskMaterialSet::query()->create([
            'public_id' => (string) Str::ulid(), 'task_material_batch_id' => $batch->id, 'set_no' => 7, 'status' => 'allocated',
            'allocated_task_claim_id' => $claim->id, 'allocated_user_id' => $user->id, 'allocated_at' => now(),
        ]);

        $this->withToken($token)
            ->get('/api/v1/admin/task-claims?task_id='.$task->public_id)
            ->assertOk()
            ->assertJsonPath('data.items.0.material_set.set_no', 7);

        $response = $this->withToken($token)->get('/api/v1/admin/task-claims/export?task_id='.$task->public_id);
        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('素材组号', $csv);
        $this->assertStringContainsString((string) $claim->public_id, $csv);
        $this->assertStringContainsString(',7,', $csv);
    }

    private function publishedTask(string $key, array $rewards): array
    {
        [$token, $admin] = $this->admin($key);
        $poolIds = [];
        foreach ($rewards as $index => $reward) {
            $poolIds[] = $this->pool($token, $key.'-pool-'.$index, $reward['type'] === 'wallet_balance' ? 'wallet_cash' : $reward['type'], 10000)['id'];
        }
        $bindings = array_map(fn (string $poolId, int $index): array => ['reward_sequence' => $index + 1, 'budget_pool_id' => $poolId], $poolIds, array_keys($poolIds));
        $created = $this->withToken($token)->withHeaders(['Idempotency-Key' => $key.'-task-create'])->postJson('/api/v1/admin/tasks', [
            'visibility' => 'public', 'category' => 'campaign', 'task_type' => 'one_time', 'participation_mode' => 'claim_and_submit',
            'verification_mode' => 'manual', 'title' => '后台取消与黑名单-'.$key,
            'description' => '验证后台取消用户任务与任务黑名单闭环。', 'rewards' => $rewards,
            'reward_budgets' => $bindings, 'reward_quota_total' => 5, 'completion_window_hours' => 24, 'submission_limit' => 3,
            'review_deadline_hours' => 48, 'claim_starts_at' => now()->subMinute()->toIso8601String(),
            'claim_ends_at' => now()->addDays(5)->toIso8601String(), 'submit_ends_at' => now()->addDays(7)->toIso8601String(),
            'rules' => [], 'steps' => [],
        ])->assertCreated();
        $this->withToken($token)->withHeaders(['Idempotency-Key' => $key.'-task-publish'])->postJson('/api/v1/admin/tasks/'.$created->json('data.id').'/status', [
            'action' => 'publish', 'reason' => '发布后台取消与黑名单测试任务。',
        ])->assertOk()->assertJsonPath('data.status', 'published');

        return [$token, $admin, Task::query()->where('public_id', $created->json('data.id'))->firstOrFail()];
    }

    private function pool(string $token, string $key, string $type, int $amount): array
    {
        return $this->withToken($token)->withHeaders(['Idempotency-Key' => $key.'-budget-key'])->postJson('/api/v1/admin/reward-budget-pools', [
            'name' => $key, 'asset_type' => $type, 'total_amount' => $amount, 'reason' => '初始化测试预算池。',
        ])->assertCreated()->json('data');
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
