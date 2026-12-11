<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskAppeal;
use App\Modules\Task\Models\TaskClaim;
use App\Modules\Task\Models\TaskRewardBudget;
use App\Modules\Task\Models\TaskRewardDelivery;
use App\Modules\Task\Models\TaskUserBlacklist;
use App\Modules\Task\Services\TaskAppealService;
use App\Modules\Task\Services\TaskBlacklistService;
use App\Modules\Task\Services\TaskClaimService;
use App\Modules\Task\Services\TaskRewardDeliveryService;
use App\Modules\Task\Services\TaskSubmissionService;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * 任务模块四个缺陷的回归测试：任务关闭终结申诉、申诉审核状态复查、奖励投递对账、黑名单并发唯一与全量撤销。
 */
class TaskModuleRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_closing_task_terminates_appealed_claim_and_its_appeal_without_compensation(): void
    {
        [$token, $task] = $this->publishedTask('close-appeal-no-comp');
        $reviewer = $this->admin('close-appeal-original', 'task_reviewer')[1];
        $user = $this->eligibleUser();
        [$claim, $appeal] = $this->appealedClaim($task, $user, 'close-appeal-no-comp', $reviewer);

        $this->assertSame('appealed', $claim->status);
        $this->assertSame(10, TaskRewardBudget::query()->where('task_id', $task->id)->value('reserved_amount'));

        $this->closeTask($token, $task, 'close-appeal-no-comp-key', 'terminate_without_compensation');

        $claim = $claim->fresh();
        $appeal = $appeal->fresh();
        $this->assertSame('cancelled', $claim->status);
        $this->assertSame('released', $claim->slot_status);
        $this->assertSame('terminated', $claim->execution_status);
        // 申诉单必须随任务关闭一起终结，不能继续悬挂在待处理队列。
        $this->assertSame('cancelled', $appeal->status);
        $this->assertSame('cancelled', $appeal->decision);
        $this->assertNotNull($appeal->reviewed_at);
        $this->assertNotNull($appeal->reviewer_admin_id);
        $this->assertStringContainsString('按策略结算在途领取', (string) $appeal->result_reason);
        $this->assertSame(0, TaskRewardBudget::query()->where('task_id', $task->id)->value('reserved_amount'));
        $this->assertDatabaseHas('task_reward_reservations', ['task_claim_id' => $claim->id, 'status' => 'released']);
    }

    public function test_closing_task_terminates_appealed_claim_with_compensation_and_issues_reward(): void
    {
        [$token, $task] = $this->publishedTask('close-appeal-comp');
        $reviewer = $this->admin('close-appeal-comp-original', 'task_reviewer')[1];
        $user = $this->eligibleUser();
        [$claim, $appeal] = $this->appealedClaim($task, $user, 'close-appeal-comp', $reviewer);

        $this->closeTask($token, $task, 'close-appeal-comp-key', 'terminate_with_compensation');

        $this->assertSame('approved', $claim->fresh()->status);
        $this->assertSame('consumed', $claim->fresh()->slot_status);
        $this->assertSame('cancelled', $appeal->fresh()->status);
        $this->assertDatabaseHas('task_reward_reservations', ['task_claim_id' => $claim->id, 'status' => 'issued']);
        $this->assertSame(10, (int) ($user->fresh()->assetAccount()->first()?->points_available ?? 0));
        $this->assertSame(0, TaskRewardBudget::query()->where('task_id', $task->id)->value('reserved_amount'));
    }

    public function test_closing_task_with_continue_policy_keeps_appeal_pending(): void
    {
        [$token, $task] = $this->publishedTask('close-appeal-continue');
        $reviewer = $this->admin('close-appeal-continue-original', 'task_reviewer')[1];
        $user = $this->eligibleUser();
        [$claim, $appeal] = $this->appealedClaim($task, $user, 'close-appeal-continue', $reviewer);

        $this->closeTask($token, $task, 'close-appeal-continue-key', 'continue');

        // 选择继续履约时申诉仍可被异人复核，不能被关闭动作提前终结。
        $this->assertSame('appealed', $claim->fresh()->status);
        $this->assertSame('submitted', $appeal->fresh()->status);
        $this->assertSame(10, TaskRewardBudget::query()->where('task_id', $task->id)->value('reserved_amount'));
    }

    public function test_appeal_review_rejects_claim_snapshot_that_was_settled_by_another_path(): void
    {
        [, $task] = $this->publishedTask('appeal-recheck');
        $original = $this->admin('appeal-recheck-original', 'task_reviewer')[1];
        $different = $this->admin('appeal-recheck-different', 'task_reviewer')[1];
        $user = $this->eligibleUser();
        [$claim, $appeal] = $this->appealedClaim($task, $user, 'appeal-recheck', $original);

        // 模拟其他路径（任务关闭结算 / 后台取消）在申诉提交后改写了领取记录。
        $claim->update([
            'status' => 'cancelled', 'execution_status' => 'terminated',
            'review_status' => 'voided', 'slot_status' => 'released', 'cancelled_at' => now(),
        ]);

        try {
            app(TaskAppealService::class)->review($different, $appeal, 'approve', '复核通过', 'appeal-recheck-review');
            $this->fail('领取记录状态已变更时申诉审核必须被拒绝。');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('appeal', $exception->errors());
        }

        $this->assertSame('cancelled', $claim->fresh()->status);
        $this->assertSame('submitted', $appeal->fresh()->status);
        $this->assertDatabaseMissing('task_reward_deliveries', ['task_claim_id' => $claim->id]);
        $this->assertSame(0, (int) ($user->fresh()->assetAccount()->first()?->points_available ?? 0));
    }

    public function test_retry_due_backfills_missing_reward_delivery_for_approved_claim(): void
    {
        [, $task] = $this->publishedTask('reward-backfill');
        $user = $this->eligibleUser();
        $claim = app(TaskClaimService::class)->claim($user, $task, 'reward-backfill-claim');
        $this->approveClaimWithoutDelivering($claim);

        $this->assertDatabaseCount('task_reward_deliveries', 0);

        $processed = app(TaskRewardDeliveryService::class)->retryDue();

        $this->assertSame(1, $processed);
        $this->assertDatabaseHas('task_reward_deliveries', ['task_claim_id' => $claim->id, 'status' => 'delivered']);
        $this->assertDatabaseHas('task_reward_reservations', ['task_claim_id' => $claim->id, 'status' => 'issued']);
        $this->assertSame('delivered', $claim->fresh()->reward_status);
        $this->assertSame(10, (int) ($user->fresh()->assetAccount()->first()?->points_available ?? 0));
        // 对账动作幂等：再跑一次没有可处理记录。
        $this->assertSame(0, app(TaskRewardDeliveryService::class)->retryDue());
        $this->assertDatabaseCount('task_reward_deliveries', 1);
    }

    public function test_retry_due_retries_pending_delivery_stuck_beyond_window(): void
    {
        [, $task] = $this->publishedTask('reward-stale-pending');
        $user = $this->eligibleUser();
        $claim = app(TaskClaimService::class)->claim($user, $task, 'reward-stale-pending-claim');
        $this->approveClaimWithoutDelivering($claim);

        $deliveries = app(TaskRewardDeliveryService::class);
        $deliveries->prepare($claim);
        $this->assertDatabaseHas('task_reward_deliveries', ['task_claim_id' => $claim->id, 'status' => 'pending']);

        // 未超过悬挂窗口时不重试，避免与正在投递的进程重复发奖。
        $this->assertSame(0, $deliveries->retryDue());

        TaskRewardDelivery::query()->where('task_claim_id', $claim->id)->update(['created_at' => now()->subMinutes(30)]);

        $this->assertSame(1, $deliveries->retryDue());
        $this->assertDatabaseHas('task_reward_deliveries', ['task_claim_id' => $claim->id, 'status' => 'delivered']);
        $this->assertSame('delivered', $claim->fresh()->reward_status);
    }

    public function test_blacklist_add_keeps_single_active_row_and_unique_index_blocks_duplicates(): void
    {
        $admin = $this->blacklistAdmin('task-blacklist-unique-admin');
        $user = $this->eligibleUser();
        $service = app(TaskBlacklistService::class);

        $first = $service->add($admin, $user, '恶意刷单，暂停接单权限。');
        $second = $service->add($admin, $user, '重复提交不应产生第二条生效记录。');

        $this->assertSame($first->public_id, $second->public_id);
        $this->assertDatabaseCount('task_user_blacklists', 1);
        $this->assertSame(TaskUserBlacklist::ACTIVE_DIMENSION_TASK, TaskUserBlacklist::query()->whereKey($first->id)->value('active_dimension'));

        try {
            // 绕过服务层直接写入第二条生效记录，验证数据库唯一键兜住并发重复。
            DB::table('task_user_blacklists')->insert([
                'public_id' => (string) Str::ulid(), 'user_id' => $user->id, 'status' => 'active',
                'active_dimension' => TaskUserBlacklist::ACTIVE_DIMENSION_TASK, 'reason' => '并发重复写入',
                'starts_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->fail('同一用户不应允许存在第二条生效黑名单记录。');
        } catch (QueryException) {
            $this->assertDatabaseCount('task_user_blacklists', 1);
        }
    }

    public function test_blacklist_revoke_clears_all_active_rows_for_the_user(): void
    {
        $admin = $this->blacklistAdmin('task-blacklist-revoke-admin');
        $user = $this->eligibleUser();
        $service = app(TaskBlacklistService::class);
        $entry = $service->add($admin, $user, '恶意刷单，暂停接单权限。');

        // 模拟迁移前的遗留重复数据（active_dimension 为空才能绕过唯一键）。
        DB::table('task_user_blacklists')->insert([
            'public_id' => (string) Str::ulid(), 'user_id' => $user->id, 'status' => 'active',
            'reason' => '历史遗留重复生效记录', 'starts_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertSame(2, TaskUserBlacklist::query()->where('user_id', $user->id)->where('status', 'active')->count());

        $revoked = $service->revoke($admin, $entry->fresh(), '核实无违规，恢复接单权限。');

        $this->assertSame('revoked', $revoked->status);
        $this->assertSame(0, TaskUserBlacklist::query()->where('user_id', $user->id)->where('status', 'active')->count());
        $this->assertSame(2, TaskUserBlacklist::query()->where('user_id', $user->id)->where('status', 'revoked')->count());
        $this->assertFalse($service->isBlacklisted($user->fresh()));
        $this->assertDatabaseHas('notification_business_events', [
            'user_id' => $user->id, 'scene_code' => 'task_blacklist_revoked',
        ]);
    }

    /** 造出「已通过但从未生成投递单」的领取记录，保留 claim 阶段预留的奖励预算。 */
    private function approveClaimWithoutDelivering(TaskClaim $claim): void
    {
        $claim->update([
            'status' => 'approved', 'execution_status' => 'completed', 'review_status' => 'approved',
            'slot_status' => 'consumed', 'approved_at' => now(), 'reward_status' => 'pending',
        ]);
    }

    /** @return array{0:TaskClaim,1:TaskAppeal} */
    private function appealedClaim(Task $task, User $user, string $key, AdminUser $reviewer): array
    {
        $claim = app(TaskClaimService::class)->claim($user, $task, $key.'-claim');
        $submission = app(TaskSubmissionService::class)->submit($user, $claim, ['text' => '已按步骤完成任务', 'fields' => []], [], $key.'-submit');
        app(TaskSubmissionService::class)->review($reviewer, $submission, 'reject', 'requirements_not_met', '材料不符合任务要求', $key.'-reject');
        $claim->update(['submission_count' => 3]);
        $appeal = app(TaskAppealService::class)->create($user, $claim->fresh(), '请求异人复核', [], $key.'-appeal');

        return [$claim->fresh(), $appeal->fresh()];
    }

    private function closeTask(string $token, Task $task, string $key, string $policy): void
    {
        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => $key])
            ->postJson('/api/v1/admin/tasks/'.$task->public_id.'/status', [
                'action' => 'close',
                'reason' => '任务提前结束，按策略结算在途领取。',
                'existing_claim_policy' => $policy,
            ])->assertOk()->assertJsonPath('data.status', 'closed');
    }

    private function blacklistAdmin(string $account): AdminUser
    {
        return AdminUser::query()->create(['account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!']);
    }

    /** @return array{string,Task} */
    private function publishedTask(string $key): array
    {
        [$token, $admin] = $this->admin($key.'-publisher', 'super_admin');
        $pool = $this->withToken($token)->withHeaders(['Idempotency-Key' => $key.'-pool-create'])->postJson('/api/v1/admin/reward-budget-pools', [
            'name' => $key.'积分池', 'asset_type' => 'points', 'total_amount' => 10000, 'reason' => '任务模块缺陷回归测试预算',
        ])->assertCreated()->json('data');
        $created = $this->withToken($token)->withHeaders(['Idempotency-Key' => $key.'-task-create'])->postJson('/api/v1/admin/tasks', [
            'visibility' => 'public', 'category' => 'campaign', 'task_type' => 'one_time', 'participation_mode' => 'claim_and_submit',
            'verification_mode' => 'manual', 'title' => '任务模块缺陷回归-'.$key,
            'description' => '验证任务关闭申诉终结、奖励对账与黑名单并发。',
            'rewards' => [['type' => 'points', 'points' => 10]],
            'reward_budgets' => [['reward_sequence' => 1, 'budget_pool_id' => $pool['id']]],
            'reward_quota_total' => 5, 'completion_window_hours' => 24, 'submission_limit' => 3,
            'review_deadline_hours' => 48, 'appeal_deadline_days' => 7, 'appeal_limit' => 1,
            'claim_starts_at' => now()->subMinute()->toIso8601String(), 'claim_ends_at' => now()->addDays(5)->toIso8601String(),
            'submit_ends_at' => now()->addDays(7)->toIso8601String(), 'rules' => [], 'steps' => [],
        ])->assertCreated();
        $this->withToken($token)->withHeaders(['Idempotency-Key' => $key.'-task-publish'])->postJson('/api/v1/admin/tasks/'.$created->json('data.id').'/status', [
            'action' => 'publish', 'reason' => '发布任务模块缺陷回归测试任务。',
        ])->assertOk()->assertJsonPath('data.status', 'published');

        return [$token, Task::query()->where('public_id', $created->json('data.id'))->firstOrFail()];
    }

    /** @return array{string,AdminUser} */
    private function admin(string $account, string $role): array
    {
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
        $admin = AdminUser::query()->create(['account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!']);
        $admin->roles()->attach(Role::query()->where('code', $role)->value('id'));
        $token = $this->postJson('/api/v1/admin/auth/login', ['account' => $account, 'password' => 'AdminPassword12345!'])->assertOk()->json('data.access_token');

        return [$token, $admin];
    }

    private function eligibleUser(): User
    {
        return User::factory()->create(['status' => 'active', 'phone_verified_at' => now()]);
    }
}
