<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Assets\Models\WalletWithdrawal;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Operations\Models\FeatureFlag;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskRewardBudget;
use App\Modules\Task\Services\TaskClaimService;
use App\Modules\Task\Services\TaskDefinitionService;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class TaskHallAndClaimFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_hall_only_exposes_published_tasks_and_claim_atomically_reserves_all_rewards_idempotently(): void
    {
        [$token, $task] = $this->publishedTask(2, 'hall-claim-root');
        $draftPools = [$this->pool($token, '草稿积分池', 'points', 1000, 'draft-points-pool-01'), $this->pool($token, '草稿余额池', 'wallet_cash', 10000, 'draft-wallet-pool-01')];
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'draft-task-hidden-001'])->postJson('/api/v1/admin/tasks', $this->task([$draftPools[0]['id'], $draftPools[1]['id']], 2))->assertCreated();

        // 公开大厅为匿名访问，清理 withToken 残留的管理员默认头
        $this->flushHeaders();
        $hall = $this->getJson('/api/v1/tasks')->assertOk()->assertJsonCount(1, 'data.items');
        $this->assertSame($task->public_id, $hall->json('data.items.0.id'));
        $this->assertSame(2, $hall->json('data.items.0.remaining_reward_slots'));
        $this->assertSame(0, $hall->json('data.items.0.view_count'));
        $this->assertSame(0, $hall->json('data.items.0.completed_user_count'));
        $this->assertNull($hall->json('data.items.0.average_completion_minutes'));
        $this->assertNull($hall->json('data.items.0.average_review_minutes'));

        $user = $this->eligibleUser();
        $service = app(TaskClaimService::class);
        $claim = $service->claim($user, $task, 'claim-all-rewards-001');
        $same = $service->claim($user, $task, 'claim-all-rewards-001');
        $this->assertSame($claim->public_id, $same->public_id);
        $this->assertDatabaseCount('task_claims', 1);
        $this->assertDatabaseCount('task_reward_reservations', 2);
        $this->assertDatabaseCount('task_claim_status_changes', 1);
        $this->assertSame([10, 100], TaskRewardBudget::query()->where('task_id', $task->id)->orderBy('reward_sequence')->pluck('reserved_amount')->all());
        $this->getJson('/api/v1/tasks/'.$task->public_id)
            ->assertOk()
            ->assertJsonPath('data.remaining_reward_slots', 1)
            ->assertJsonPath('data.view_count', 1);
    }

    public function test_hall_exposes_privacy_masked_completed_withdrawal_notices(): void
    {
        $user = User::factory()->create(['nickname' => '测试用户', 'phone' => '18612348045']);
        WalletWithdrawal::query()->create([
            'withdrawal_no' => 'WD20260805000001',
            'user_id' => $user->id,
            'requested_amount_cents' => 6000,
            'fee_rate_ppm' => 6000,
            'fee_amount_cents' => 36,
            'received_amount_cents' => 5964,
            'channel' => 'wechat',
            'status' => 'completed',
            'idempotency_key_hash' => hash('sha256', 'withdrawal-notice-test'),
            'completed_at' => now(),
        ]);

        $this->getJson('/api/v1/tasks')
            ->assertOk()
            ->assertJsonPath('data.withdrawal_notices.0.user_masked', '186****8045')
            ->assertJsonPath('data.withdrawal_notices.0.withdrawal_amount', 6000);
    }

    #[TestWith(['campaign'])]
    #[TestWith(['lost_found'])]
    #[TestWith(['errand'])]
    public function test_cancel_releases_every_reservation_but_same_cycle_cannot_be_claimed_again(string $category): void
    {
        [, $task] = $this->publishedTask(1, 'claim-cancel-root', extra: ['category' => $category]);
        $this->flushHeaders();
        $this->getJson('/api/v1/tasks?category='.$category)->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.category', $category);
        $other = $category === 'errand' ? 'lost_found' : 'errand';
        $this->getJson('/api/v1/tasks?category='.$other)->assertOk()->assertJsonCount(0, 'data.items');
        $user = $this->eligibleUser();
        $service = app(TaskClaimService::class);
        $claim = $service->claim($user, $task, 'claim-cancel-create-1');
        $cancelled = $service->cancel($user, $claim, '用户尚未开始，主动取消。', 'claim-cancel-action-1');
        $same = $service->cancel($user, $claim, '重复取消。', 'claim-cancel-action-1');
        $this->assertSame('cancelled', $cancelled->status);
        $this->assertSame($cancelled->public_id, $same->public_id);
        $this->assertSame([0, 0], TaskRewardBudget::query()->where('task_id', $task->id)->orderBy('reward_sequence')->pluck('reserved_amount')->all());
        $this->assertDatabaseMissing('task_reward_reservations', ['status' => 'reserved']);

        $this->expectException(ValidationException::class);
        $service->claim($user, $task, 'claim-cancel-reclaim-1');
    }

    public function test_pause_resume_and_close_preserve_existing_snapshot_and_reservations(): void
    {
        [, $task] = $this->publishedTask(3, 'claim-transition-root');
        $admin = AdminUser::query()->where('account', 'claim-transition-root')->sole();
        $definitions = app(TaskDefinitionService::class);
        $claims = app(TaskClaimService::class);
        $first = $claims->claim($this->eligibleUser(), $task, 'transition-first');
        $snapshot = $first->fresh()->task_snapshot;
        foreach (['pause', 'resume', 'close'] as $action) {
            $task = $definitions->transition($admin, $task, $action, '验证在途任务继续执行', 'transition-'.$action);
            if ($action === 'resume') {
                $claims->claim($this->eligibleUser(), $task, 'transition-second');
            } else {
                try {
                    $claims->claim($this->eligibleUser(), $task, 'blocked-'.$action);
                    $this->fail('Unexpected claim after '.$action);
                } catch (ValidationException) {
                    $this->assertDatabaseCount('task_claims', $action === 'pause' ? 1 : 2);
                }
            }
            $this->assertSame($snapshot, $first->fresh()->task_snapshot);
            $this->assertSame($first->status, $first->fresh()->status);
            $this->assertSame($action === 'pause' ? [10, 100] : [20, 200],
                TaskRewardBudget::query()->where('task_id', $task->id)->orderBy('reward_sequence')->pluck('reserved_amount')->all());
        }
        $this->assertDatabaseCount('task_reward_reservations', 4);
    }

    public function test_full_quota_rejects_next_user_without_partial_reservation(): void
    {
        [, $task] = $this->publishedTask(1, 'claim-full-root');
        $service = app(TaskClaimService::class);
        $service->claim($this->eligibleUser(), $task, 'claim-full-first-01');
        try {
            $service->claim($this->eligibleUser(), $task, 'claim-full-second-1');
            $this->fail('Expected full quota validation error.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('task_claims', 1);
            $this->assertDatabaseCount('task_reward_reservations', 2);
            $this->assertSame([10, 100], TaskRewardBudget::query()->where('task_id', $task->id)->orderBy('reward_sequence')->pluck('reserved_amount')->all());
        }
    }

    public function test_claim_deadline_matches_earliest_window_global_or_cycle_limit(): void
    {
        $this->travelTo(now()->setTime(23, 50));
        foreach (['window' => 1440, 'global' => 5, 'cycle' => 10] as $case => $minutes) {
            $end = $case === 'global' ? now()->addMinutes(5) : now()->addDays(7);
            [, $task] = $this->publishedTask(2, 'deadline-'.$case, extra: [
                'task_type' => $case === 'cycle' ? 'daily' : 'one_time',
                'reward_quota_per_cycle' => $case === 'cycle' ? 2 : null,
                'claim_ends_at' => $end->copy()->subMinute()->toIso8601String(),
                'submit_ends_at' => $end->toIso8601String(),
            ]);
            $this->flushHeaders();
            $detail = $this->getJson('/api/v1/tasks/'.$task->public_id)->assertOk()->json('data');
            $expected = $case === 'cycle' ? now()->endOfDay() : now()->addMinutes($minutes);
            $this->assertSame(24, $detail['completion_window_hours']);
            $this->assertSame($end->timestamp, strtotime($detail['submit_ends_at']));
            if ($case === 'cycle') {
                $this->assertSame($expected->timestamp, strtotime($detail['current_cycle']['ends_at']));
            }
            $campus = Campus::query()->create([
                'code' => 'deadline-'.$case, 'name' => '测试学校'.$case, 'province' => '江西省',
                'city' => '南昌市', 'district' => '青山湖区', 'status' => 'active',
            ]);
            $user = $this->eligibleUser();
            $user->forceFill(['campus_id' => $campus->id, 'grade_year' => 2025, 'major' => '数学'])->save();
            $token = $this->userToken($user);
            $pending = $this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=task')->assertOk()->json('data');
            foreach ($pending as $index => $document) {
                $this->withHeaders(['Idempotency-Key' => 'deadline-consent-'.$case.'-'.$index, 'X-Client-Platform' => 'h5-browser'])
                    ->postJson('/api/v1/me/legal-consents', [
                        'legal_document_version_id' => $document['id'], 'action' => 'accept',
                        'acknowledge_service_restriction' => false,
                    ])->assertCreated();
            }
            $user->forceFill(['status' => 'disabled'])->save();
            $this->withHeaders(['Idempotency-Key' => 'disabled-claim-'.$case])
                ->postJson('/api/v1/tasks/'.$task->public_id.'/claims')->assertUnauthorized();
            $this->assertDatabaseMissing('task_claims', ['user_id' => $user->id]);
            $user->forceFill(['status' => 'active'])->save();
            $this->withHeaders(['Idempotency-Key' => 'deadline-claim-'.$case])
                ->postJson('/api/v1/tasks/'.$task->public_id.'/claims')
                ->assertCreated()->assertJsonPath('data.completion_deadline_at', $expected->toIso8601String());
        }
    }

    #[TestWith(['campaign'])]
    #[TestWith(['lost_found'])]
    #[TestWith(['errand'])]
    public function test_due_claim_expiry_releases_slots_idempotently(string $category): void
    {
        [, $task] = $this->publishedTask(1, 'claim-expire-root', extra: ['category' => $category]);
        $service = app(TaskClaimService::class);
        $claim = $service->claim($this->eligibleUser(), $task, 'claim-expire-create-1');
        $claim->update(['completion_deadline_at' => now()->subMinute()]);
        $this->artisan('tasks:expire-claims')->assertSuccessful();
        $this->artisan('tasks:expire-claims')->assertSuccessful();
        $this->assertSame('expired', $claim->fresh()->status);
        $this->assertSame([0, 0], TaskRewardBudget::query()->where('task_id', $task->id)->orderBy('reward_sequence')->pluck('reserved_amount')->all());
        $this->assertDatabaseCount('task_claim_status_changes', 2);
    }

    public function test_participation_mode_controls_submission_actions(): void
    {
        $service = app(TaskClaimService::class);
        foreach (['claim_and_submit', 'claim_and_auto_verify', 'auto_enroll'] as $i => $mode) {
            [, $task] = $this->publishedTask(1, 'mode-test-'.$i, $mode);
            $source = $mode === 'auto_enroll' ? 'system' : 'user';
            $claim = $service->claim($this->eligibleUser(), $task, 'mode-claim-test-'.$i, $source);
            $data = $service->presentClaim($claim);
            $this->assertSame($mode, $data['participation_mode']);
            $workflow = $data['workflow'];
            $manual = $mode === 'claim_and_submit';
            $this->assertSame($manual, in_array('submit', $workflow['allowed_actions'], true));
            $this->assertSame($manual ? 'submit' : 'wait', $workflow['primary_action']['code']);
            if (! $manual) {
                $this->assertSame([], $workflow['editable_step_ids']);
                $this->assertStringContainsString('无需上传材料', $workflow['message']);
            }
        }
    }

    public function test_auto_enroll_requires_system_source_and_still_reserves_every_reward(): void
    {
        [, $task] = $this->publishedTask(1, 'auto-enroll-root', 'auto_enroll');
        $service = app(TaskClaimService::class);
        $user = $this->eligibleUser();
        try {
            $service->claim($user, $task, 'auto-enroll-user-attempt');
            $this->fail('Expected user claim to be rejected for auto-enroll tasks.');
        } catch (ValidationException) {
            $claim = $service->claim($user, $task, 'auto-enroll-system-event', 'system');
            $this->assertSame('system', $claim->enrollment_source);
            $this->assertDatabaseCount('task_reward_reservations', 2);
            $this->flushHeaders();
            $this->assertFalse($this->getJson('/api/v1/tasks/'.$task->public_id)->json('data.can_claim'));
        }
    }

    public function test_talent_only_visibility_follows_talent_status_and_module(): void
    {
        FeatureFlag::query()->where('code', 'module_talent')->update(['mode' => 'enabled', 'rollout_percentage' => 100]);
        [, $task] = $this->publishedTask(2, 'talent-only-root', 'claim_and_submit', true);
        $nonTalent = $this->eligibleUser();
        $talent = $this->eligibleUser();
        $talent->forceFill(['is_talent' => true])->save();
        $suspended = $this->eligibleUser();
        TalentProfile::query()->create([
            'user_id' => $suspended->id, 'source' => 'application', 'display_name' => '停用达人',
            'gender' => 'unknown', 'primary_platform_code' => 'douyin', 'status' => TalentProfile::STATUS_SUSPENDED,
        ]);
        $service = app(TaskClaimService::class);

        // 任务大厅已与达人任务分流：游客在大厅看不到达人专属任务。
        $this->flushHeaders();
        $this->getJson('/api/v1/tasks')->assertOk()->assertJsonCount(0, 'data.items');

        // 详情直达不受列表分流影响：游客仍可访问，但锁定并提示需要达人认证。
        $this->getJson('/api/v1/tasks/'.$task->public_id)->assertOk()
            ->assertJsonPath('data.talent_only', true)
            ->assertJsonPath('data.can_claim', false)
            ->assertJsonPath('data.claim_unavailable_reason', 'talent_required')
            ->assertJsonPath('data.requires_talent', true);

        // 停用达人：达人专属任务在大厅不展示、详情 404、领取被拒。
        $suspendedToken = $this->userToken($suspended);
        $this->withToken($suspendedToken)->getJson('/api/v1/tasks')->assertOk()->assertJsonCount(0, 'data.items');
        $this->withToken($suspendedToken)->getJson('/api/v1/tasks/'.$task->public_id)->assertNotFound();
        try {
            $service->claim($suspended->fresh(), $task, 'talent-suspended-claim');
            $this->fail('Expected suspended talent claim to be rejected.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('task_claims', 0);
        }

        // 非达人：大厅不展示，领取被拒。
        $nonTalentToken = $this->userToken($nonTalent);
        $this->withToken($nonTalentToken)->getJson('/api/v1/tasks')->assertOk()->assertJsonCount(0, 'data.items');
        try {
            $service->claim($nonTalent, $task, 'talent-only-claim-denied');
            $this->fail('Expected non-talent claim to be rejected.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('task_claims', 0);
        }

        $profile = TalentProfile::create([
            'user_id' => $talent->id, 'source' => 'application', 'display_name' => '核验达人',
            'gender' => 'unknown', 'primary_platform_code' => 'douyin', 'status' => TalentProfile::STATUS_ACTIVE,
        ]);
        foreach (['certification_expires_at', 'authorization_invalidated_at', 'cooperation_terminated_at'] as $field) {
            $profile->forceFill([$field => now()->subMinute()])->save();
            try {
                $service->claim($talent->fresh(), $task, 'blocked-'.$field);
                $this->fail('Expected blocked claim for '.$field);
            } catch (ValidationException) {
                $this->assertDatabaseCount('task_claims', 0);
                $this->assertDatabaseCount('task_reward_reservations', 0);
            }
            $profile->forceFill([$field => null])->save();
        }

        // 达人专属任务只在达人中心链路返回：正常达人可领取。
        $exclusive = $service->talentExclusiveTasks($talent->fresh());
        $this->assertCount(1, $exclusive);
        $this->assertSame($task->public_id, $exclusive[0]['id']);
        $this->assertTrue($exclusive[0]['can_claim']);
        $claim = $service->claim($talent->fresh(), $task, 'talent-only-claim-allowed');
        $this->assertTrue($service->presentClaim($claim)['talent_only']);
        $this->assertSame('claimed', $claim->status);
    }

    public function test_talent_scope_hall_returns_only_talent_tasks(): void
    {
        FeatureFlag::query()->where('code', 'module_talent')->update(['mode' => 'enabled', 'rollout_percentage' => 100]);
        [, $normalTask] = $this->publishedTask(2, 'scope-normal', 'claim_and_submit', false);
        [, $talentTask] = $this->publishedTask(2, 'scope-talent', 'claim_and_submit', true);

        // 默认大厅：只返回普通任务，不混入达人专属任务，达人任务类目为空。
        $this->flushHeaders();
        $this->getJson('/api/v1/tasks')->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $normalTask->public_id)
            ->assertJsonPath('data.task_categories', []);

        // 达人任务大厅：scope=talent 只返回达人专属任务。
        $this->getJson('/api/v1/tasks?scope=talent')->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $talentTask->public_id)
            ->assertJsonPath('data.items.0.talent_only', true);
    }

    public function test_task_min_level_blocks_lower_talent(): void
    {
        FeatureFlag::query()->where('code', 'module_talent')->update(['mode' => 'enabled', 'rollout_percentage' => 100]);
        [, $task] = $this->publishedTask(2, 'min-level-root', 'claim_and_submit', true, ['min_level_code' => 'L3']);

        $user = $this->eligibleUser();
        $user->forceFill(['is_talent' => true])->save();
        TalentProfile::query()->create([
            'user_id' => $user->id,
            'display_name' => '等级测试达人',
            'primary_platform_code' => 'douyin',
            'status' => TalentProfile::STATUS_ACTIVE,
            'level_code' => 'L2',
            'growth_score' => 500,
        ]);

        // 达人任务已分流，不在任务大厅展示。
        $this->flushHeaders();
        $this->getJson('/api/v1/tasks')->assertOk()->assertJsonCount(0, 'data.items');

        // Lv.2 达人在达人中心可见该任务，但因等级门槛无法领取。
        $service = app(TaskClaimService::class);
        $exclusive = $service->talentExclusiveTasks($user->fresh());
        $this->assertCount(1, $exclusive);
        $this->assertSame('L3', $exclusive[0]['min_level_code']);
        $this->assertFalse($exclusive[0]['can_claim']);
        $this->assertSame('level_required', $exclusive[0]['claim_unavailable_reason']);

        try {
            $service->claim($user, $task, 'min-level-claim-l2');
            $this->fail('Expected Lv.2 talent claim to be rejected.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('task_claims', 0);
        }

        TalentProfile::query()->where('user_id', $user->id)->update(['level_code' => 'L3', 'growth_score' => 1500]);
        // 用新实例读取，避免复用上面缓存的 Lv.2 等级。
        $claim = app(TaskClaimService::class)->claim($user->fresh(), $task, 'min-level-claim-l3');
        $this->assertSame('claimed', $claim->status);
    }

    public function test_talent_only_task_is_hidden_when_talent_module_disabled(): void
    {
        FeatureFlag::query()->where('code', 'module_talent')->update(['mode' => 'disabled', 'rollout_percentage' => 0]);
        [, $task] = $this->publishedTask(1, 'talent-module-off', 'claim_and_submit', true);
        $talent = $this->eligibleUser();
        $talent->forceFill(['is_talent' => true])->save();

        $this->flushHeaders();
        $this->getJson('/api/v1/tasks')->assertOk()->assertJsonCount(0, 'data.items');
        $this->withToken($this->userToken($talent))->getJson('/api/v1/tasks/'.$task->public_id)->assertNotFound();
    }

    public function test_can_claim_reflects_login_account_phone_and_cycle_state(): void
    {
        [, $task] = $this->publishedTask(2, 'claim-eligibility-root');
        $verified = $this->eligibleUser();
        $phoneMissing = User::factory()->create(['status' => 'active', 'phone_verified_at' => null]);
        $disabled = User::factory()->create(['status' => 'suspended', 'phone_verified_at' => now()]);

        $this->flushHeaders();
        $this->getJson('/api/v1/tasks/'.$task->public_id)->assertOk()
            ->assertJsonPath('data.claim_unavailable_reason', 'login_required');

        $this->withToken($this->userToken($phoneMissing))->getJson('/api/v1/tasks/'.$task->public_id)
            ->assertJsonPath('data.claim_unavailable_reason', 'phone_unverified');
        // 停用账号本身无法通过鉴权，直接经服务判定，确保列表/详情口径仍为 account_disabled。
        $presented = app(TaskClaimService::class)->publicTask($task->fresh(), false, $disabled);
        $this->assertSame('account_disabled', $presented['claim_unavailable_reason']);
        $this->assertFalse($presented['can_claim']);

        $verifiedToken = $this->userToken($verified);
        $this->withToken($verifiedToken)->getJson('/api/v1/tasks/'.$task->public_id)
            ->assertJsonPath('data.can_claim', true)
            ->assertJsonPath('data.claim_unavailable_reason', null);

        app(TaskClaimService::class)->claim($verified, $task, 'eligibility-claim-01');
        $this->withToken($verifiedToken)->getJson('/api/v1/tasks/'.$task->public_id)
            ->assertJsonPath('data.can_claim', false)
            ->assertJsonPath('data.claim_unavailable_reason', 'already_claimed_cycle');
    }

    public function test_unclaimed_task_detail_hides_publisher_and_material_pack(): void
    {
        [, $task] = $this->publishedTask(2, 'stage-control-root', 'claim_and_submit', false, [
            'publisher_alias' => '某知名奶茶',
            'hide_material_pack_before_claim' => true,
            'steps' => [[
                'id' => 'step-1', 'title' => '按示例拍摄', 'description' => '按示例素材完成拍摄',
                'input_type' => 'text_image', 'required' => true,
                'example_image_url' => 'https://example.com/example.jpg',
                'example_video_url' => 'https://example.com/example.mp4',
                'link_url' => 'https://example.com/guide',
                'copy_text' => '暗号-123',
            ]],
        ]);

        $user = $this->eligibleUser();
        $token = $this->userToken($user);

        // 游客与未接单用户都只能看到模糊代称，真实发布人、头像、认证标识不下发。
        $this->flushHeaders();
        $this->getJson('/api/v1/tasks/'.$task->public_id)
            ->assertOk()
            ->assertJsonPath('data.viewer_stage', 'guest')
            ->assertJsonPath('data.publisher.display_name', '某知名奶茶')
            ->assertJsonPath('data.publisher.masked', true)
            ->assertJsonPath('data.publisher.avatar_url', null)
            ->assertJsonPath('data.publisher.publisher_badge', null)
            ->assertJsonPath('data.publisher.id', null)
            ->assertJsonPath('data.publisher_hidden', true);

        $this->withToken($token)->getJson('/api/v1/tasks/'.$task->public_id)
            ->assertOk()
            ->assertJsonPath('data.viewer_stage', 'unclaimed')
            ->assertJsonPath('data.publisher.display_name', '某知名奶茶')
            ->assertJsonPath('data.publisher.masked', true)
            ->assertJsonPath('data.key_info_visible', false)
            ->assertJsonPath('data.publisher_hidden', true)
            ->assertJsonPath('data.material_pack_hidden', true)
            ->assertJsonPath('data.steps.0.example_image_url', null)
            ->assertJsonPath('data.steps.0.example_video_url', null)
            ->assertJsonPath('data.steps.0.link_url', null)
            ->assertJsonPath('data.steps.0.copy_text', null);

        app(TaskClaimService::class)->claim($user, $task, 'stage-control-claim-01');

        $this->withToken($token)->getJson('/api/v1/tasks/'.$task->public_id)
            ->assertOk()
            ->assertJsonPath('data.viewer_stage', 'claimed')
            ->assertJsonPath('data.key_info_visible', true)
            ->assertJsonPath('data.publisher_hidden', false)
            ->assertJsonPath('data.material_pack_hidden', false)
            ->assertJsonPath('data.publisher.display_name', '平台任务运营')
            ->assertJsonPath('data.publisher.masked', false)
            ->assertJsonPath('data.publisher.publisher_badge', '平台发布')
            ->assertJsonPath('data.steps.0.example_image_url', 'https://example.com/example.jpg')
            ->assertJsonPath('data.steps.0.link_url', 'https://example.com/guide')
            ->assertJsonPath('data.steps.0.copy_text', '暗号-123');

        // 未开启素材包隐藏的普通任务：发布人仍模糊展示，但素材包照常展示。
        [, $openTask] = $this->publishedTask(1, 'stage-control-open');
        $this->flushHeaders();
        $this->getJson('/api/v1/tasks/'.$openTask->public_id)
            ->assertOk()
            ->assertJsonPath('data.publisher_hidden', true)
            ->assertJsonPath('data.material_pack_hidden', false)
            ->assertJsonPath('data.publisher.display_name', '某知名品牌方')
            ->assertJsonPath('data.publisher.masked', true);
    }

    /** @return array{string,Task} */
    private function publishedTask(int $quota, string $account, string $participationMode = 'claim_and_submit', bool $talentOnly = false, array $extra = []): array
    {
        $token = $this->adminToken($account);
        $points = $this->pool($token, $account.'积分池', 'points', 10000, $account.'-points-pool');
        $wallet = $this->pool($token, $account.'余额池', 'wallet_cash', 100000, $account.'-wallet-pool');
        $payload = array_merge($this->task([$points['id'], $wallet['id']], $quota, $participationMode, $talentOnly), $extra);
        $created = $this->withToken($token)->withHeaders(['Idempotency-Key' => $account.'-task-create'])->postJson('/api/v1/admin/tasks', $payload)->assertCreated();
        $this->withToken($token)->withHeaders(['Idempotency-Key' => $account.'-task-publish'])->postJson('/api/v1/admin/tasks/'.$created->json('data.id').'/status', [
            'action' => 'publish', 'reason' => '发布领取专项测试任务。',
        ])->assertOk()->assertJsonPath('data.status', 'published');

        return [$token, Task::query()->where('public_id', $created->json('data.id'))->firstOrFail()];
    }

    /** @return array<string,mixed> */
    private function pool(string $token, string $name, string $type, int $amount, string $key): array
    {
        return $this->withToken($token)->withHeaders(['Idempotency-Key' => $key])->postJson('/api/v1/admin/reward-budget-pools', [
            'name' => $name, 'asset_type' => $type, 'total_amount' => $amount, 'reason' => '初始化领取测试预算池。',
        ])->assertCreated()->json('data');
    }

    /** @return array<string,mixed> */
    private function task(array $poolIds, int $quota, string $participationMode = 'claim_and_submit', bool $talentOnly = false): array
    {
        return [
            'visibility' => 'public', 'category' => 'campaign', 'task_type' => 'one_time',
            'participation_mode' => $participationMode, 'verification_mode' => $participationMode === 'claim_and_submit' ? 'manual' : 'automatic', 'title' => '任务大厅领取测试',
            'description' => '领取时必须同时预留积分和余额奖励。', 'tags' => ['领取'], 'talent_only' => $talentOnly,
            'rewards' => [['type' => 'points', 'points' => 10], ['type' => 'wallet_balance', 'balance_amount' => 100]],
            'reward_budgets' => [['reward_sequence' => 1, 'budget_pool_id' => $poolIds[0]], ['reward_sequence' => 2, 'budget_pool_id' => $poolIds[1]]],
            'reward_quota_total' => $quota, 'completion_window_hours' => 24, 'submission_limit' => 3,
            'review_deadline_hours' => 48, 'appeal_deadline_days' => 7, 'appeal_limit' => 1,
            'claim_starts_at' => now()->subMinute()->toIso8601String(), 'claim_ends_at' => now()->addDays(5)->toIso8601String(),
            'submit_ends_at' => now()->addDays(7)->toIso8601String(), 'rules' => [],
        ];
    }

    private function eligibleUser(): User
    {
        return User::factory()->create(['status' => 'active', 'phone_verified_at' => now()]);
    }

    private function userToken(User $user): string
    {
        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_fingerprint_hash' => hash('sha256', 'task-talent-device-'.$user->id),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'task-talent-refresh-'.Str::ulid()),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        return app(AccessTokenService::class)->issue($user, $session)['token'];
    }

    private function adminToken(string $account): string
    {
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
        $admin = AdminUser::query()->create(['account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!']);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));

        return $this->postJson('/api/v1/admin/auth/login', ['account' => $account, 'password' => 'AdminPassword12345!'])->assertOk()->json('data.access_token');
    }
}
