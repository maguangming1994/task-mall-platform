<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Notification\Models\NotificationBusinessEvent;
use App\Modules\Notification\Services\BusinessNotificationService;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskClaim;
use App\Modules\Task\Models\TaskMaterialAsset;
use App\Modules\Task\Models\TaskMaterialBatch;
use App\Modules\Task\Models\TaskMaterialSet;
use App\Modules\Task\Models\TaskRewardBudget;
use App\Modules\Task\Services\AccountBatchService;
use App\Modules\Task\Services\PerceptualHashService;
use App\Modules\Task\Services\TaskClaimService;
use App\Modules\Task\Services\TaskMaterialBatchService;
use App\Modules\Task\Services\TaskSubmissionService;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TaskMaterialBatchFlowTest extends TestCase
{
    use RefreshDatabase;

    private bool $seeded = false;

    public function test_batch_claim_shows_cycle_capacity_to_other_users(): void
    {
        $token = $this->adminToken('cycle-admin');
        $batch = $this->batch($token, '周期素材', [['key' => 'photo', 'label' => '图片']]);
        $this->uploadSets($token, $batch, ['photo' => 4], 0);
        $pool = $this->pool($token, '周期积分', 1000, 'cycle-points-pool');
        $id = $this->createPublishedTask($token, $pool['id'], 4, $batch, 'usage_based', [
            'batch_platform' => 'xiaohongshu', 'batch_limit' => 4, 'task_type' => 'daily', 'reward_quota_per_cycle' => 3,
        ]);
        $task = Task::where('public_id', $id)->firstOrFail();
        $claims = app(TaskClaimService::class);
        $viewer = $this->eligibleUser();
        $this->assertSame(3, $claims->publicTask($task, false, $viewer)['remaining_reward_slots']);
        $user = $this->eligibleUser();
        $db = DB::class;
        $account = (string) Str::ulid();
        $db::table('user_identity_verifications')->insert(['public_id' => (string) Str::ulid(), 'user_id' => $user->id,
            'provider' => 'test', 'status' => 'verified', 'real_name_masked' => '测*', 'identity_number_masked' => '***', 'identity_number_hash' => hash('sha256', 'cycle')]);
        $db::table('task_platform_accounts')->insert(['public_id' => $account, 'user_id' => $user->id, 'handle' => 'cycle', 'nickname' => '周期', 'homepage' => 'https://example.org', 'platform' => 'xiaohongshu', 'status' => 'approved']);
        $ids = [$account];
        foreach ([2, 3] as $number) {
            $ids[] = $next = (string) Str::ulid();
            $db::table('task_platform_accounts')->insert(['public_id' => $next, 'user_id' => $user->id, 'handle' => 'cycle'.$number, 'nickname' => '周期'.$number, 'homepage' => 'https://example.org', 'platform' => 'xiaohongshu', 'status' => 'approved']);
        }
        $service = app(AccountBatchService::class);
        $batch = $service->claim($user, $task, $ids, 'cycle-claim-one', $claims);
        $rows = TaskClaim::where('batch_ref', $batch['id'])->orderBy('id')->get();
        $budget = TaskRewardBudget::where('task_id', $task->id)->sole();
        $this->assertSame(30, $budget->reserved_amount);
        $this->assertSame(0, $claims->publicTask($task, false, $viewer)['remaining_reward_slots']);
        $claims->cancel($user, $rows[0], '未查看素材取消本份', 'cycle-cancel-one');
        $this->assertSame(20, $budget->fresh()->reserved_amount);
        $this->assertSame(1, $claims->publicTask($task, false, $viewer)['remaining_reward_slots']);
        $claims->markMaterialViewed($user, $rows[1]);
        $rows[1]->update(['completion_deadline_at' => now()->subMinute()]);
        $this->assertSame(1, $claims->expireDue());
        $this->assertSame(0, $claims->expireDue());
        $this->assertSame(10, $budget->fresh()->reserved_amount);
        $this->assertSame(2, $claims->publicTask($task, false, $viewer)['remaining_reward_slots']);
        $orders = $service->progress($task->id)['items']->sole()['orders'];
        $this->assertSame(['已取消', '已超时', '待交单'], $orders->pluck('status')->all());
        $this->assertSame(['素材已回收', '素材已作废', '素材已分配'], $orders->pluck('material')->all());
        $this->assertSame(['名额已释放', '名额已释放', '待结算'], $orders->pluck('reward')->all());
        $this->assertSame('reserved', $rows[2]->fresh()->slot_status);
        $due = fn () => $db::table('notification_business_events')->where('scene_code', 'task_batch_due_soon');
        $rows[0]->update(['completion_deadline_at' => now()->addMinutes(10)]);
        $rows[2]->update(['completion_deadline_at' => now()->addMinutes(65)]);
        $this->artisan('tasks:remind-batch-deadlines')->assertSuccessful();
        $this->assertSame(0, $due()->count());
        $this->travel(5)->minutes();
        $this->artisan('tasks:remind-batch-deadlines')->assertSuccessful();
        $this->artisan('tasks:remind-batch-deadlines')->assertSuccessful();
        $event = NotificationBusinessEvent::findOrFail($due()->sole()->id);
        $this->assertSame(3, $event->data['batch_position']);
        $this->assertSame($rows[2]->public_id, $event->data['task_claim_id']);
        $this->assertSame(1, $db::table('notifications')->where('scene_code', 'task_batch_due_soon')->count());
        $rows[2]->update(['completion_deadline_at' => now()->addMinutes(15)]);
        $dispatcher = app(BusinessNotificationService::class);
        $this->assertNull($dispatcher->dispatch($event));
        $this->artisan('tasks:remind-batch-deadlines')->assertSuccessful();
        $this->assertSame(2, $due()->count());
        $this->travel(15)->minutes();
        $this->artisan('tasks:remind-batch-deadlines')->assertSuccessful();
        $this->assertSame(2, $due()->count());
        $this->assertSame(1, $claims->expireDue());
        $this->assertSame(0, $budget->fresh()->reserved_amount);
        $this->travelBack();
    }

    public function test_batch_claim_allocates_ten_distinct_sets_and_replays_once(): void
    {
        $token = $this->adminToken('multi-admin');
        $batch = $this->batch($token, '十个账号', [['key' => 'photo', 'label' => '图片']]);
        $this->uploadSets($token, $batch, ['photo' => 10], 0);
        $pool = $this->pool($token, '十份积分', 1000, 'multi-points-pool');
        $id = $this->createPublishedTask($token, $pool['id'], 10, $batch, 'usage_based', ['batch_platform' => 'xiaohongshu', 'batch_limit' => 10]);
        $task = Task::query()->where('public_id', $id)->firstOrFail();
        $user = $this->eligibleUser();
        $db = DB::class;
        $db::table('user_identity_verifications')->insert(['public_id' => (string) Str::ulid(), 'user_id' => $user->id,
            'provider' => 'test', 'status' => 'verified', 'real_name_masked' => '测*', 'identity_number_masked' => '***', 'identity_number_hash' => hash('sha256', 'example')]);
        $userToken = $this->userToken($user);
        $url = '/api/v1/task-accounts';
        $registration = ['platform' => 'xiaohongshu', 'handle' => 'demo10', 'nickname' => '第十号', 'homepage' => 'https://www.xiaohongshu.com/user/profile/demo10', 'followers' => 500];
        $accountId = $this->withToken($userToken)->postJson($url, $registration)->assertCreated()->json('data.id');
        $this->withToken($userToken)->postJson($url, $registration)->assertUnprocessable();
        $this->withToken($token)->getJson('/api/v1/admin/task-accounts')->assertOk()->assertJsonPath('data.items.0.id', $accountId);
        $reviewUrl = '/api/v1/admin/task-accounts/'.$accountId.'/review';
        $this->withToken($token)->postJson($reviewUrl, ['status' => 'rejected', 'note' => '粉丝数需要修正'])->assertOk();
        $registration['followers'] = 450;
        $registration['revision'] = $accountId;
        $accountId = $this->withToken($userToken)->postJson($url, $registration)->assertCreated()->json('data.id');
        $this->assertNotSame($registration['revision'], $accountId);
        $this->withToken($userToken)->postJson($url, $registration)->assertStatus(409);
        $this->withToken($token)->postJson($reviewUrl, ['status' => 'approved', 'note' => '旧页面'])->assertStatus(409);
        $this->withToken($token)->postJson('/api/v1/admin/task-accounts/'.$accountId.'/review', ['status' => 'approved', 'note' => '已核对'])->assertOk();
        $this->withToken($userToken)->getJson($url)->assertOk()->assertJsonPath('data.items.0.status', 'approved');
        $ids = [$accountId];
        foreach (range(1, 9) as $i) {
            $ids[] = $account = (string) Str::ulid();
            $db::table('task_platform_accounts')->insert(['public_id' => $account, 'user_id' => $user->id, 'handle' => 'demo'.$i, 'nickname' => '账号'.$i, 'homepage' => 'https://example.org', 'platform' => 'xiaohongshu', 'status' => 'approved']);
        }
        $service = app(AccountBatchService::class);
        $claims = app(TaskClaimService::class);
        $budget = TaskRewardBudget::where('task_id', $task->id)->firstOrFail();
        $budget->update(['reserved_amount' => 10]);
        try {
            $service->claim($user, $task, $ids, 'batch-failure-test', $claims);
            $this->fail('Insufficient budget must roll back the batch');
        } catch (ValidationException) {
            $this->assertDatabaseCount('task_claims', 0);
            $this->assertDatabaseCount('task_claim_batches', 0);
            $this->assertDatabaseCount('task_reward_reservations', 0);
        }
        $budget->update(['reserved_amount' => 0]);
        $result = $service->claim($user, $task, $ids, 'batch-claim-test', $claims);
        $this->assertSame($result['id'], $service->claim($user, $task, $ids, 'batch-claim-test', $claims)['id']);
        $rows = TaskClaim::where('batch_ref', $result['id'])->get();
        $this->assertCount(10, $rows);
        $this->withToken($userToken)->getJson('/api/v1/task-batches/'.$result['id'])->assertOk()->assertJsonCount(10, 'data.items');
        $this->withToken($this->userToken($this->eligibleUser()))->getJson('/api/v1/task-batches/'.$result['id'])->assertNotFound();
        $this->assertCount(10, $rows->map(fn ($row) => $claims->presentClaim($row)['material_set']['id'])->unique());
        $this->assertDatabaseCount('task_reward_reservations', 10);
        $submit = app(TaskSubmissionService::class);
        foreach ($rows as $i => $row) {
            $file = \App\Modules\Upload\Models\UploadedFile::create([
                'owner_user_id' => $user->id, 'purpose' => 'task_submission', 'status' => 'clean',
                'idempotency_key_hash' => hash('sha256', 'proof'.$i), 'ticket_expires_at' => now()->addHour(),
                'sha256' => hash('sha256', 'image-content-'.$i),
                'original_name' => 'proof.png', 'extension' => 'png', 'declared_mime' => 'image/png',
                'detected_mime' => 'image/png', 'declared_size' => 100, 'actual_size' => 100, 'disk' => 'local', 'quarantine_path' => 'test/'.$i.'.png',
            ]);
            $content = ['fields' => ['step_files' => ['account_proof' => [$file->public_id]]]];
            $first = $submit->submit($user, $row, $content, [$file->public_id], 'submit-multi-'.$i);
            if ($i === 0) {
                $replay = $submit->submit($user, $row, $content, [$file->public_id], 'submit-multi-0');
                $this->assertTrue($first->is($replay));
                $this->assertSame(1, $row->fresh()->submission_count);
                $copy = $file->replicate(['public_id']);
                $copy->idempotency_key_hash = hash('sha256', 'another-upload');
                $copy->quarantine_path = 'test/another.png';
                $copy->save();
                $this->assertNotSame($file->public_id, $copy->public_id);
                try {
                    $submit->submit($user, $rows[1], ['fields' => ['step_files' => ['account_proof' => [$copy->public_id]]]], [$copy->public_id], 'same-image-new-upload');
                    $this->fail('Re-uploaded duplicate proof must be blocked');
                } catch (ValidationException $e) {
                    $this->assertStringContainsString('其他账号', $e->getMessage());
                }
                $this->assertSame(0, $rows[1]->fresh()->submission_count);
                try {
                    $submit->submit($user, $rows[1], $content, [$file->public_id], 'duplicate-multi');
                    $this->fail('Duplicate proof must be blocked');
                } catch (ValidationException $e) {
                    $this->assertStringContainsString('其他账号', $e->getMessage());
                }
            }
        }
        $this->assertDatabaseCount('task_submissions', 10);
        // The first T01 snapshots predate stored positions.
        $oldSnapshot = $rows[7]->task_snapshot;
        unset($oldSnapshot['batch_position']);
        $rows[7]->update(['task_snapshot' => $oldSnapshot]);
        $this->assertSame(8, $rows[7]->fresh()->batchPosition());
        $export = '/api/v1/admin/tasks/'.$task->public_id.'/orders/export';
        $this->withToken($token)->getJson($export.'-options')->assertOk()
            ->assertJsonFragment(['key' => 'system:account_handle', 'label' => '平台账号']);
        $csv = $this->withToken($token)->get($export.'?fields=system:order_id,system:batch_ref,system:batch_position,system:account_handle,system:account_nickname')
            ->assertOk()->streamedContent();
        $lines = array_map('str_getcsv', explode("\n", trim(str_replace("\xEF\xBB\xBF", '', $csv))));
        $this->assertSame(['订单号', '领取批次号', '批次内份号', '平台账号', '平台昵称'], array_shift($lines));
        $this->assertCount(10, $lines);
        foreach ($rows as $i => $claim) {
            $account = $claim->task_snapshot['selected_account'];
            $this->assertSame([$claim->public_id, $result['id'], (string) ($i + 1), $account['handle'], $account['nickname']], $lines[$i]);
        }
        $admin = AdminUser::where('account', 'multi-admin')->firstOrFail();
        foreach ($rows->take(7) as $i => $row) {
            $submit->review($admin, $row->submissions()->sole(), 'approve', null, '截图核对通过', 'multi-review-'.$i);
        }
        $submit->review($admin, $rows[7]->submissions()->sole(), 'reject', 'evidence_unclear', '截图模糊请补交', 'multi-review-7');
        $this->assertSame('rejected', $rows[7]->fresh()->status);
        $events = $db::table('notification_business_events')->where('user_id', $user->id);
        $this->assertSame(10, (clone $events)->where('scene_code', 'task_claimed')->count());
        $notice = (clone $events)->where('scene_code', 'task_revision_required')->sole();
        $payload = json_decode($notice->data, true);
        $this->assertSame($result['id'], $payload['batch_ref']);
        $this->assertSame($rows[7]->public_id, $payload['task_claim_id']);
        $this->assertSame(8, $payload['batch_position']);
        $this->assertSame('demo7', $payload['account_handle']);
        TaskClaim::where('batch_ref', $result['id'])->update(['completion_deadline_at' => now()->addMinutes(30)]);
        $this->artisan('tasks:remind-batch-deadlines')->assertSuccessful();
        $due = (clone $events)->where('scene_code', 'task_batch_due_soon')->sole();
        $this->assertSame($rows[7]->public_id, json_decode($due->data, true)['task_claim_id']);
        $this->assertStringContainsString('第8份', json_decode($notice->variables, true)['task_title']);
        $this->assertSame(7, (clone $events)->where('scene_code', 'task_reward_delivered')->count());
        $rows[7]->fresh()->update(['completion_deadline_at' => now()->subSecond()]);
        try {
            $submit->submit($user, $rows[7], $content, [$file->public_id], 'expired-revision');
            $this->fail('Expired revision must be blocked');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('期限已过', $e->getMessage());
        }
        $this->assertFalse($service->present($user, $result['id'])['items'][7]['can_submit']);
        $this->assertSame(1, $rows[7]->fresh()->submission_count);
        $this->assertSame('submitted', $rows[8]->fresh()->status);
        // A withdrawn child is still actionable, unless its last attempt was spent.
        $submit->withdraw($user, $rows[8]->submissions()->sole(), '重新核对截图', 'withdraw-child-9');
        $rows[9]->fresh()->update(['submission_count' => 3]);
        $submit->withdraw($user, $rows[9]->submissions()->sole(), '撤回最后一次提交', 'withdraw-child-10');
        $this->artisan('tasks:remind-batch-deadlines')->assertSuccessful();
        $this->artisan('tasks:remind-batch-deadlines')->assertSuccessful();
        $reminders = (clone $events)->where('scene_code', 'task_batch_due_soon')->orderBy('id')->get();
        $this->assertSame([8, 9], $reminders->map(fn ($event) => json_decode($event->data, true)['batch_position'])->all());
        $this->assertFalse($service->present($user, $result['id'])['items'][9]['can_submit']);
        $delayed = NotificationBusinessEvent::findOrFail($reminders->last()->id);
        $rows[8]->fresh()->update(['status' => 'submitted']);
        $this->assertNull(app(BusinessNotificationService::class)->dispatch($delayed));
        $this->assertSame(70, $user->assetAccount()->sole()->points_available);
        $this->assertSame(30, $budget->fresh()->reserved_amount);
        $this->assertSame(7, collect($service->present($user, $result['id'])['items'])->where('reward_status', 'delivered')->count());
        $submit->review($admin, $rows[0]->submissions()->sole(), 'approve', null, '截图核对通过', 'multi-review-0');
        $this->assertDatabaseCount('point_transactions', 7);
    }

    public function test_forty_claimants_each_receive_a_distinct_material_set(): void
    {
        $token = $this->adminToken('material-forty-admin');
        $batchId = $this->batch($token, '四十人单图素材包', [['key' => 'photo', 'label' => '指定图片']]);
        $this->uploadSets($token, $batchId, ['photo' => 40], 0);

        $points = $this->pool($token, '素材包积分池', 2000, 'material-points-pool');
        $taskId = $this->createPublishedTask($token, $points['id'], 40, $batchId, 'usage_based');

        $task = Task::query()->where('public_id', $taskId)->firstOrFail();
        $service = app(TaskClaimService::class);
        $setNos = [];
        $assetHashes = [];
        for ($index = 0; $index < 40; $index++) {
            $user = $this->eligibleUser();
            $claim = $service->claim($user, $task, 'material-claim-'.$index);
            $hidden = $service->presentClaim($claim)['material_set'];
            $this->assertNull($hidden['slots'][0]['url']);
            $this->assertNull($hidden['slots'][0]['file_id']);
            $opened = $service->markMaterialViewed($user, $claim);
            $this->assertSame($hidden['id'], $opened['id']);
            $presented = $service->presentClaim($claim);
            $this->assertNotNull($presented['material_set']);
            $this->assertCount(1, $presented['material_set']['slots']);
            $this->assertNotEmpty($presented['material_set']['slots'][0]['url']);
            $setNos[] = $presented['material_set']['set_no'];
            $assetHashes[] = $presented['material_set']['slots'][0]['file_id'];
        }

        // 40 人拿到 40 个不同素材组，且每组图片互不重复。
        $this->assertCount(40, array_unique($setNos));
        $this->assertCount(40, array_unique($assetHashes));
        $this->assertSame(40, TaskMaterialSet::query()->where('status', TaskMaterialSet::STATUS_ALLOCATED)->count());
        $this->assertSame(0, TaskMaterialSet::query()->where('status', TaskMaterialSet::STATUS_AVAILABLE)->count());
        $this->assertSame(40, TaskMaterialAsset::query()->distinct()->count('sha256'));
        $this->assertDatabaseCount('task_material_allocations', 40);
    }

    public function test_three_slot_batch_pairs_by_upload_order_and_usage_based_release(): void
    {
        $token = $this->adminToken('material-slots-admin');
        $batchId = $this->batch($token, '门头菜单收银素材包', [
            ['key' => 'storefront', 'label' => '门头图'],
            ['key' => 'menu', 'label' => '菜单图'],
            ['key' => 'cashier', 'label' => '收银图'],
        ]);
        $this->uploadSets($token, $batchId, ['storefront' => 2, 'menu' => 2, 'cashier' => 2], 100);

        $points = $this->pool($token, '三槽位积分池', 2000, 'material-slots-pool');
        $taskId = $this->createPublishedTask($token, $points['id'], 2, $batchId, 'usage_based');
        $task = Task::query()->where('public_id', $taskId)->firstOrFail();
        $service = app(TaskClaimService::class);

        $first = $this->eligibleUser();
        $firstClaim = $service->claim($first, $task, 'material-slot-claim-1');
        $firstSet = $service->presentClaim($firstClaim)['material_set'];
        $this->assertSame(['门头图', '菜单图', '收银图'], array_column($firstSet['slots'], 'slot_label'));
        $this->assertSame([null, null, null], array_column($firstSet['slots'], 'file_id'));

        // 未查看、未提交就取消：默认 usage_based 回收，可再次发给别人。
        $service->cancel($first, $firstClaim, '临时有事，取消任务。', 'material-cancel-1');
        $released = TaskMaterialSet::query()->where('set_no', $firstSet['set_no'])->firstOrFail();
        $this->assertSame(TaskMaterialSet::STATUS_AVAILABLE, $released->status);
        $this->assertSame(1, $released->release_count);
        $this->assertDatabaseHas('task_material_allocations', ['task_claim_id' => $firstClaim->id, 'status' => 'released', 'release_trigger' => 'user_cancel']);

        // 同一组再次发出；这次用户看过素材，取消后必须作废，不能二次发放。
        $second = $this->eligibleUser();
        $secondClaim = $service->claim($second, $task, 'material-slot-claim-2');
        $this->assertSame($firstSet['set_no'], $service->presentClaim($secondClaim)['material_set']['set_no']);
        $opened = $service->markMaterialViewed($second, $secondClaim);
        $this->assertCount(3, array_unique(array_column($opened['slots'], 'file_id')));
        $this->assertSame($opened, $service->markMaterialViewed($second, $secondClaim));
        $service->cancel($second, $secondClaim, '看过素材后取消任务。', 'material-cancel-2');
        $this->assertSame(TaskMaterialSet::STATUS_VOID, TaskMaterialSet::query()->where('set_no', $firstSet['set_no'])->value('status'));
        $this->assertDatabaseHas('task_material_allocations', ['task_claim_id' => $secondClaim->id, 'status' => 'void']);

        // 另一组仍可正常领取，说明作废只影响被看过的那一组。
        $thirdClaim = $service->claim($this->eligibleUser(), $task, 'material-slot-claim-3');
        $this->assertNotSame($firstSet['set_no'], $service->presentClaim($thirdClaim)['material_set']['set_no']);
    }

    public function test_legacy_release_cannot_reissue_viewed_sets_and_always_void_discards_unopened_sets(): void
    {
        $service = app(TaskClaimService::class);

        $releaseToken = $this->adminToken('material-release-admin');
        $releaseBatch = $this->batch($releaseToken, '总是回收素材包', [['key' => 'photo', 'label' => '图片']], 'always_release');
        $this->uploadSets($releaseToken, $releaseBatch, ['photo' => 1], 200);
        $releasePool = $this->pool($releaseToken, '总是回收积分池', 500, 'material-always-release-pool');
        $releaseTask = Task::query()->where('public_id', $this->createPublishedTask($releaseToken, $releasePool['id'], 1, $releaseBatch, 'always_release'))->firstOrFail();
        $releaseUser = $this->eligibleUser();
        $releaseClaim = $service->claim($releaseUser, $releaseTask, 'material-release-claim');
        $service->markMaterialViewed($releaseUser, $releaseClaim);
        $service->cancel($releaseUser, $releaseClaim, '旧策略也不可重发已看过的素材。', 'material-release-cancel');
        $this->assertSame(TaskMaterialSet::STATUS_VOID, TaskMaterialSet::query()->where('task_material_batch_id', TaskMaterialBatch::query()->where('public_id', $releaseBatch)->value('id'))->value('status'));

        $voidToken = $this->adminToken('material-void-admin');
        $voidBatch = $this->batch($voidToken, '总是作废素材包', [['key' => 'photo', 'label' => '图片']], 'always_void');
        $this->uploadSets($voidToken, $voidBatch, ['photo' => 1], 300);
        $voidPool = $this->pool($voidToken, '总是作废积分池', 500, 'material-always-void-pool');
        $voidTask = Task::query()->where('public_id', $this->createPublishedTask($voidToken, $voidPool['id'], 1, $voidBatch, 'always_void'))->firstOrFail();
        $voidUser = $this->eligibleUser();
        $voidClaim = $service->claim($voidUser, $voidTask, 'material-void-claim');
        $service->cancel($voidUser, $voidClaim, '默认即作废。', 'material-void-cancel');
        // 取消释放了名额，但唯一的素材已作废。下一次领取必须整体回滚。
        $nextUser = $this->eligibleUser();
        $allocationCount = TaskMaterialSet::query()->whereNotNull('allocated_task_claim_id')->count();
        try {
            $service->claim($nextUser, $voidTask, 'material-exhausted-claim');
            $this->fail('素材耗尽时仍然领取成功');
        } catch (ValidationException $error) {
            $this->assertSame(['该任务的可分配素材组已用完。'], $error->errors()['task']);
        }
        $this->assertDatabaseMissing('task_claims', ['task_id' => $voidTask->id, 'user_id' => $nextUser->id]);
        $this->assertSame([0], TaskRewardBudget::query()->where('task_id', $voidTask->id)->pluck('reserved_amount')->all());
        $this->assertSame($allocationCount, TaskMaterialSet::query()->whereNotNull('allocated_task_claim_id')->count());
        $this->assertSame(TaskMaterialSet::STATUS_VOID, TaskMaterialSet::query()->where('task_material_batch_id', TaskMaterialBatch::query()->where('public_id', $voidBatch)->value('id'))->value('status'));
    }

    public function test_publish_is_blocked_when_material_sets_are_insufficient(): void
    {
        $token = $this->adminToken('material-short-admin');
        $batchId = $this->batch($token, '组数不足素材包', [['key' => 'photo', 'label' => '图片']]);
        $this->uploadSets($token, $batchId, ['photo' => 1], 400);

        $points = $this->pool($token, '组数不足积分池', 1000, 'material-short-pool');
        $payload = $this->taskPayload($points['id'], 2);
        $payload['material_batch_id'] = $batchId;
        $taskId = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'material-short-task'])
            ->postJson('/api/v1/admin/tasks', $payload)->assertCreated()->json('data.id');
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'material-short-publish'])
            ->postJson("/api/v1/admin/tasks/{$taskId}/status", ['action' => 'publish', 'reason' => '素材组数不足校验。'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_FAILED');
        $this->assertNull(TaskMaterialBatch::query()->where('public_id', $batchId)->value('locked_at'));
    }

    public function test_published_material_batch_is_immutable(): void
    {
        $token = $this->adminToken('material-lock-admin');
        $batchId = $this->batch($token, '锁定素材包', [['key' => 'photo', 'label' => '图片']]);
        $this->uploadSets($token, $batchId, ['photo' => 1], 500);

        $points = $this->pool($token, '锁定积分池', 500, 'material-lock-pool');
        $this->createPublishedTask($token, $points['id'], 1, $batchId, 'usage_based');

        $batch = TaskMaterialBatch::query()->where('public_id', $batchId)->firstOrFail();
        $this->assertSame('locked', $batch->status);
        $this->assertNotNull($batch->shuffle_seed);
        $this->assertSame(1, TaskMaterialSet::query()->whereNotNull('dispatch_rank')->count());

        $this->withToken($token)->post("/api/v1/admin/task-material-batches/{$batchId}/sets", [
            'files' => ['photo' => [UploadedFile::fake()->image('locked-extra.jpg', 620, 620)]],
        ])->assertUnprocessable();

        $set = TaskMaterialSet::query()->firstOrFail();
        $asset = TaskMaterialAsset::query()->firstOrFail();
        $originalNo = $set->set_no;
        $this->expectException(\LogicException::class);
        try {
            $set->update(['set_no' => $originalNo + 1]);
        } finally {
            $this->assertSame($originalNo, $set->fresh()->set_no);
            $this->assertNotNull($asset->fresh());
        }
    }

    public function test_admin_review_pairs_original_with_matching_and_mismatched_image_evidence(): void
    {
        $token = $this->adminToken('material-review-admin');
        $disk = Storage::fake('local');
        $batch = $this->batch($token, '审核比对', [['key' => 'photo', 'label' => '指定图片']]);
        $images = [];
        foreach ([100, 120] as $width) {
            $images[] = UploadedFile::fake()->createWithContent("original-{$width}.png", $this->gradientPng($width, 80, false));
        }
        $this->withToken($token)->post("/api/v1/admin/task-material-batches/{$batch}/sets", [
            'files' => ['photo' => $images],
        ])->assertCreated();
        $pool = $this->pool($token, '图片审核池', 200, 'review-image-pool');
        $taskId = $this->createPublishedTask($token, $pool['id'], 2, $batch, 'usage_based');
        $task = Task::where('public_id', $taskId)->firstOrFail();
        $claims = app(TaskClaimService::class);
        foreach (['pass', 'mismatch'] as $expected) {
            $user = $this->eligibleUser();
            $claim = $claims->claim($user, $task, 'review-image-'.$expected);
            $original = $claims->markMaterialViewed($user, $claim);
            $bytes = $this->gradientPng(150, 80, $expected === 'mismatch');
            $path = "quarantine/{$expected}.png";
            $disk->put($path, $bytes);
            $file = \App\Modules\Upload\Models\UploadedFile::create([
                'owner_user_id' => $user->id, 'purpose' => 'task_submission',
                'idempotency_key_hash' => hash('sha256', $expected), 'ticket_expires_at' => now()->addHour(),
                'original_name' => 'evidence.png', 'extension' => 'png', 'declared_mime' => 'image/png',
                'detected_mime' => 'image/png', 'declared_size' => strlen($bytes), 'actual_size' => strlen($bytes),
                'status' => 'clean', 'disk' => 'local', 'quarantine_path' => $path,
            ]);
            $submission = app(TaskSubmissionService::class)
                ->submit($user, $claim, ['fields' => []], [$file->public_id], 'submit-'.$expected);
            $this->withToken($token)->withHeaders(['Idempotency-Key' => 'review-image-start-'.$expected])
                ->postJson('/api/v1/admin/task-submissions/'.$submission->public_id.'/start-review')
                ->assertOk()->assertJsonPath('data.material_set.id', $original['id'])
                ->assertJsonPath('data.material_set.slots.0.file_id', $original['slots'][0]['file_id'])
                ->assertJsonPath('data.material_match.status', $expected)
                ->assertJsonPath('data.material_match.slots.0.status', $expected);
        }
    }

    public function test_perceptual_hash_detects_identical_and_different_images(): void
    {
        $hashes = app(PerceptualHashService::class);
        $first = $this->gradientPng(64, 64, false);
        $same = $this->gradientPng(96, 96, false);
        $different = $this->gradientPng(64, 64, true);

        $firstHash = $hashes->dhashFromBytes($first);
        $this->assertNotNull($firstHash);
        $this->assertSame(16, strlen($firstHash));
        // 同一张图换尺寸后感知指纹应基本一致，明暗方向相反的图距离应明显更大。
        $this->assertLessThanOrEqual(6, (int) $hashes->distance($firstHash, $hashes->dhashFromBytes($same)));
        $this->assertGreaterThan(6, (int) $hashes->distance($firstHash, $hashes->dhashFromBytes($different)));
    }

    private function gradientPng(int $width, int $height, bool $inverted): string
    {
        $image = imagecreatetruecolor($width, $height);
        for ($x = 0; $x < $width; $x++) {
            // 用归一化横向渐变，缩放后图案保持一致。
            $ratio = $width <= 1 ? 0 : $x / ($width - 1);
            $value = (int) round($inverted ? 255 * (1 - $ratio) : 255 * $ratio);
            for ($y = 0; $y < $height; $y++) {
                imagesetpixel($image, $x, $y, imagecolorallocate($image, $value, $value, $value));
            }
        }
        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }

    /** @param array<int,array{key:string,label:string}> $slots */
    public function test_last_material_set_and_slot_go_to_a_single_batch(): void
    {
        $token = $this->adminToken('last-slot-admin');
        $batch = $this->batch($token, '仅一组素材', [['key' => 'photo', 'label' => '图片']]);
        $this->uploadSets($token, $batch, ['photo' => 1], 0);
        $pool = $this->pool($token, '仅一份积分', 1000, 'last-slot-pool');
        $id = $this->createPublishedTask($token, $pool['id'], 1, $batch, 'usage_based', [
            'batch_platform' => 'xiaohongshu', 'batch_limit' => 1,
        ]);
        $task = Task::query()->where('public_id', $id)->firstOrFail();
        [$first, $firstAccounts] = $this->verifiedBatchUser('last-slot-a', 1);
        [$second, $secondAccounts] = $this->verifiedBatchUser('last-slot-b', 1);

        $service = app(AccountBatchService::class);
        $claims = app(TaskClaimService::class);
        $service->claim($first, $task, $firstAccounts, 'last-slot-a-claim', $claims);

        // 后到的用户面对已耗尽的素材组与名额，必须整体失败，不能只落半单。
        try {
            $service->claim($second, $task, $secondAccounts, 'last-slot-b-claim', $claims);
            $this->fail('Remaining material sets must block the later batch.');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
            $this->assertDatabaseCount('task_claims', 1);
            $this->assertDatabaseCount('task_claim_batches', 1);
            $this->assertDatabaseCount('task_material_allocations', 1);
        }
        // 同一组素材只会绑定一个领取单，并发下不会一物两发。
        $this->assertSame(1, TaskMaterialSet::query()->whereNotNull('allocated_task_claim_id')->count());
        $this->assertSame(1, TaskMaterialSet::query()->whereNotNull('allocated_task_claim_id')
            ->distinct()->count('allocated_task_claim_id'));
        $this->assertSame(0, TaskMaterialSet::query()->where('status', 'available')->count());
    }

    public function test_batch_claim_rolls_back_when_material_sets_are_short(): void
    {
        $token = $this->adminToken('short-batch-admin');
        $batch = $this->batch($token, '三组素材', [['key' => 'photo', 'label' => '图片']]);
        $this->uploadSets($token, $batch, ['photo' => 3], 0);
        $pool = $this->pool($token, '三份积分', 1000, 'short-batch-pool');
        $id = $this->createPublishedTask($token, $pool['id'], 3, $batch, 'usage_based', [
            'batch_platform' => 'xiaohongshu', 'batch_limit' => 3,
        ]);
        $task = Task::query()->where('public_id', $id)->firstOrFail();
        // 模拟运行期素材失效：发布后有一组被作废，剩余两组不够三人份。
        TaskMaterialSet::query()->where('set_no', 3)->update(['status' => TaskMaterialSet::STATUS_VOID]);
        [$user, $accounts] = $this->verifiedBatchUser('short-batch', 3);

        $service = app(AccountBatchService::class);
        $claims = app(TaskClaimService::class);
        try {
            // 三份领取需要三组可用素材，剩余两组时必须整批拒绝，不能先发两份再报错。
            $service->claim($user, $task, $accounts, 'short-batch-claim', $claims);
            $this->fail('Three accounts must not pass with only two available material sets.');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
        $this->assertDatabaseCount('task_claims', 0);
        $this->assertDatabaseCount('task_claim_batches', 0);
        $this->assertDatabaseCount('task_material_allocations', 0);
        $this->assertSame(2, TaskMaterialSet::query()->where('status', 'available')->count());
    }

    public function test_cancelled_claim_recycles_unused_material_set_and_voids_viewed_one(): void
    {
        $token = $this->adminToken('recycle-admin');
        $batch = $this->batch($token, '回收素材组', [['key' => 'photo', 'label' => '图片']]);
        $this->uploadSets($token, $batch, ['photo' => 3], 0);
        $pool = $this->pool($token, '回收积分', 1000, 'recycle-pool');
        $id = $this->createPublishedTask($token, $pool['id'], 3, $batch, 'usage_based', [
            'batch_platform' => 'xiaohongshu', 'batch_limit' => 3,
        ]);
        $task = Task::query()->where('public_id', $id)->firstOrFail();
        $claims = app(TaskClaimService::class);
        $batches = app(AccountBatchService::class);

        [$userA, [$accountA]] = $this->verifiedBatchUser('recycle-a', 1);
        $batches->claim($userA, $task, [$accountA], 'recycle-claim-a', $claims);
        $claimA = TaskClaim::query()->where('user_id', $userA->id)->firstOrFail();
        $setA = TaskMaterialSet::query()->where('allocated_task_claim_id', $claimA->id)->firstOrFail();

        // 未查看也未提交，取消后素材组回到可用池，可以被下一个领取人拿到。
        $claims->cancel($userA, $claimA, '本人临时无法完成任务，主动取消。', 'recycle-cancel-a');
        $setA->refresh();
        $this->assertSame(TaskMaterialSet::STATUS_AVAILABLE, $setA->status);
        $this->assertNull($setA->allocated_task_claim_id);
        $this->assertSame(1, (int) $setA->release_count);
        $this->assertDatabaseHas('task_material_allocations', [
            'task_claim_id' => $claimA->id, 'status' => 'released', 'release_trigger' => 'user_cancel',
        ]);

        [$userB, [$accountB]] = $this->verifiedBatchUser('recycle-b', 1);
        $batches->claim($userB, $task, [$accountB], 'recycle-claim-b', $claims);
        $claimB = TaskClaim::query()->where('user_id', $userB->id)->firstOrFail();
        $setB = TaskMaterialSet::query()->where('allocated_task_claim_id', $claimB->id)->firstOrFail();
        $this->assertSame($setA->id, $setB->id);

        // 看过素材后再取消，这组视为已消耗，作废且不能再发给第三人。
        app(TaskMaterialBatchService::class)->markViewed($claimB);
        $claims->cancel($userB, $claimB, '查看素材后仍无法完成，主动取消。', 'recycle-cancel-b');
        $setB->refresh();
        $this->assertSame(TaskMaterialSet::STATUS_VOID, $setB->status);
        $this->assertDatabaseHas('task_material_allocations', [
            'task_claim_id' => $claimB->id, 'status' => 'void', 'release_trigger' => 'user_cancel',
        ]);

        [$userC, [$accountC]] = $this->verifiedBatchUser('recycle-c', 1);
        $batches->claim($userC, $task, [$accountC], 'recycle-claim-c', $claims);
        $claimC = TaskClaim::query()->where('user_id', $userC->id)->firstOrFail();
        $setC = TaskMaterialSet::query()->where('allocated_task_claim_id', $claimC->id)->firstOrFail();
        $this->assertNotSame($setB->id, $setC->id);
        $this->assertSame(TaskMaterialSet::STATUS_VOID, $setB->fresh()->status);
    }

    public function test_publish_is_blocked_after_a_material_set_is_voided(): void
    {
        $token = $this->adminToken('void-publish-admin');
        $batch = $this->batch($token, '作废素材组', [['key' => 'photo', 'label' => '图片']]);
        $this->uploadSets($token, $batch, ['photo' => 3], 0);
        $pool = $this->pool($token, '作废积分', 1000, 'void-publish-pool');
        $payload = $this->taskPayload($pool['id'], 3);
        $payload['material_batch_id'] = $batch;
        $payload['material_release_policy'] = 'usage_based';
        $payload['batch_platform'] = 'xiaohongshu';
        $payload['batch_limit'] = 3;
        $taskId = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'void-publish-create'])
            ->postJson('/api/v1/admin/tasks', $payload)->assertCreated()->json('data.id');

        // 发布前有一组被作废，可用组数 2 少于名额 3，必须拒绝发布。
        TaskMaterialSet::query()->where('set_no', 3)->update(['status' => TaskMaterialSet::STATUS_VOID]);
        $response = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'void-publish-publish'])
            ->postJson("/api/v1/admin/tasks/{$taskId}/status", ['action' => 'publish', 'reason' => '发布前核对素材组数量。']);
        $this->assertContains($response->status(), [409, 422]);
        $this->assertSame('draft', Task::query()->where('public_id', $taskId)->value('status'));
    }

    /**
     * 多账号任务与指定派发只在「抢单」下共存：预留/直达要求一人一份，与一人多份冲突。
     */
    public function test_multi_account_task_allows_only_assigned_race_dispatch(): void
    {
        $token = $this->adminToken('multi-dispatch-admin');
        $batch = $this->batch($token, '指派素材', [['key' => 'photo', 'label' => '图片']]);
        $this->uploadSets($token, $batch, ['photo' => 2], 0);
        $pool = $this->pool($token, '指派积分', 1000, 'multi-dispatch-pool');
        [$listed] = $this->verifiedBatchUser('dispatch', 1);
        $payload = $this->taskPayload($pool['id'], 2);
        $payload['material_batch_id'] = $batch;
        $payload['batch_platform'] = 'xiaohongshu';
        $payload['batch_limit'] = 2;
        $payload['dispatch_mode'] = 'assigned';
        $payload['assignee_ids'] = [$listed->public_id];
        $message = '预留模式要求每人一份，名单人数加已占用的名单外名额不能超过总名额或周期名额。多账号任务请用邀请抢单。';

        foreach (['confirm', 'direct'] as $index => $accept) {
            $this->withToken($token)->withHeaders(['Idempotency-Key' => 'multi-dispatch-'.$index])
                ->postJson('/api/v1/admin/tasks', [...$payload, 'dispatch_accept' => $accept])
                ->assertUnprocessable()->assertJsonPath('details.errors.assignee_ids.0', $message);
        }
        $this->assertSame(0, Task::query()->count());

        // 草稿多账号任务改成预留派发：保存阶段即被拦，版本内容保持公开派发。
        $public = $payload;
        unset($public['dispatch_mode'], $public['assignee_ids']);
        $draft = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'multi-dispatch-draft'])
            ->postJson('/api/v1/admin/tasks', $public)->assertCreated();
        $draftId = $draft->json('data.id');
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'multi-dispatch-draft-update'])
            ->putJson('/api/v1/admin/tasks/'.$draftId, [...$payload, 'dispatch_accept' => 'confirm', 'version' => $draft->json('data.version')])
            ->assertUnprocessable()->assertJsonPath('details.errors.assignee_ids.0', $message);
        $this->assertSame(1, Task::query()->where('public_id', $draftId)->value('current_version_no'));

        // 未显式指定接单方式时按抢单处理：多账号指定派发可以保存并发布。
        $created = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'multi-dispatch-race'])
            ->postJson('/api/v1/admin/tasks', $payload)->assertCreated();
        $taskId = $created->json('data.id');
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'multi-dispatch-race-publish'])
            ->postJson("/api/v1/admin/tasks/{$taskId}/status", ['action' => 'publish', 'reason' => '多账号指定派发抢单发布。'])
            ->assertOk()->assertJsonPath('data.status', 'published');
    }

    /**
     * 多账号 + 指定派发（抢单）：名单内可一次领多份，名单外连详情都看不到。
     */
    public function test_multi_account_assigned_race_keeps_claims_within_assignees(): void
    {
        $token = $this->adminToken('multi-race-admin');
        $batch = $this->batch($token, '抢单素材', [['key' => 'photo', 'label' => '图片']]);
        $this->uploadSets($token, $batch, ['photo' => 4], 0);
        $pool = $this->pool($token, '抢单积分', 1000, 'multi-race-pool');
        [$listed, $accounts] = $this->verifiedBatchUser('race', 3);
        [$outsider, $outsiderAccounts] = $this->verifiedBatchUser('outsider', 1);
        $payload = $this->taskPayload($pool['id'], 4);
        $payload['material_batch_id'] = $batch;
        $payload['batch_platform'] = 'xiaohongshu';
        $payload['batch_limit'] = 3;
        $payload['dispatch_mode'] = 'assigned';
        $payload['dispatch_accept'] = 'race';
        $payload['assignee_ids'] = [$listed->public_id];
        $taskId = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'multi-race-create'])
            ->postJson('/api/v1/admin/tasks', $payload)->assertCreated()->json('data.id');
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'multi-race-publish'])
            ->postJson("/api/v1/admin/tasks/{$taskId}/status", ['action' => 'publish', 'reason' => '多账号指定派发抢单发布。'])
            ->assertOk();
        $task = Task::query()->where('public_id', $taskId)->firstOrFail();
        $claims = app(TaskClaimService::class);
        $batches = app(AccountBatchService::class);

        // 名单外用户：详情 404、大厅不展示、领取被拒且事务整体回滚。
        $this->flushHeaders();
        $outsiderToken = $this->userToken($outsider);
        $this->withToken($outsiderToken)->getJson('/api/v1/tasks/'.$taskId)->assertNotFound();
        $this->withToken($outsiderToken)->getJson('/api/v1/tasks')->assertOk()->assertJsonCount(0, 'data.items');
        try {
            $batches->claim($outsider, $task, $outsiderAccounts, 'multi-race-outsider', $claims);
            $this->fail('名单外用户不应领到指定派发任务');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('task', $e->errors());
        }
        $this->assertSame(0, TaskClaim::query()->where('task_id', $task->id)->count());
        $this->assertSame(0, DB::table('task_claim_batches')->where('task_id', $task->id)->count());

        // 名单内用户一次领两个账号：两单两份不同素材组，领取快照不残留派发名单。
        $this->withToken($this->userToken($listed))->getJson('/api/v1/tasks/'.$taskId)->assertOk()->assertJsonPath('data.id', $taskId);
        $first = $batches->claim($listed, $task, [$accounts[0], $accounts[1]], 'multi-race-listed-1', $claims);
        $this->assertCount(2, $first['items']);
        $rows = TaskClaim::query()->where('batch_ref', $first['id'])->orderBy('id')->get();
        $this->assertSame(
            [$accounts[0], $accounts[1]],
            $rows->map(fn (TaskClaim $row) => $row->task_snapshot['selected_account']['id'])->all()
        );
        $this->assertCount(2, TaskMaterialSet::query()->whereIn('allocated_task_claim_id', $rows->modelKeys())->pluck('id')->unique());
        foreach ($rows as $row) {
            $this->assertArrayNotHasKey('assignee_ids', $row->task_snapshot);
        }

        // 同一平台账号不能靠换幂等键重复领；名单内剩余账号仍可继续领。
        try {
            $batches->claim($listed, $task, [$accounts[0]], 'multi-race-listed-duplicate', $claims);
            $this->fail('同一平台账号不应重复领取');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('task', $e->errors());
        }
        $this->assertSame(2, TaskClaim::query()->where('task_id', $task->id)->count());
        $third = $batches->claim($listed, $task, [$accounts[2]], 'multi-race-listed-3', $claims);
        $this->assertCount(1, $third['items']);
        $this->assertSame(3, TaskClaim::query()->where('task_id', $task->id)->count());
        $this->assertSame(3, TaskMaterialSet::query()->where('status', TaskMaterialSet::STATUS_ALLOCATED)->count());
    }

    /** 发布后素材组被锁定，编辑时沿用同一素材组必须能保存，不能要求重新上传。 */
    public function test_published_task_update_reuses_its_locked_material_batch(): void
    {
        $token = $this->adminToken('reuse-batch-admin');
        $batch = $this->batch($token, '沿用素材组', [['key' => 'photo', 'label' => '图片']]);
        $this->uploadSets($token, $batch, ['photo' => 2], 0);
        $pool = $this->pool($token, '沿用积分', 1000, 'reuse-batch-pool');
        $payload = $this->taskPayload($pool['id'], 2);
        $payload['material_batch_id'] = $batch;
        $payload['batch_platform'] = 'xiaohongshu';
        $payload['batch_limit'] = 2;
        $created = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'reuse-batch-create'])
            ->postJson('/api/v1/admin/tasks', $payload)->assertCreated();
        $taskId = $created->json('data.id');
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'reuse-batch-publish'])
            ->postJson("/api/v1/admin/tasks/{$taskId}/status", ['action' => 'publish', 'reason' => '沿用素材组验证发布。'])
            ->assertOk();

        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'reuse-batch-update'])
            ->putJson('/api/v1/admin/tasks/'.$taskId, [...$payload, 'title' => '沿用素材组任务（改标题）', 'version' => Task::query()->where('public_id', $taskId)->value('lock_version')])
            ->assertOk()->assertJsonPath('data.material_batch.id', $batch);

        $task = Task::query()->where('public_id', $taskId)->firstOrFail();
        $this->assertSame(2, $task->current_version_no);
        $this->assertSame(1, $task->published_version_no);
        $this->assertSame('published', $task->status);
    }

    /** 名单 200 人上限与素材组不足：超出上限直接拦截，人数超过素材组数则不允许发布。 */
    public function test_multi_account_assigned_race_enforces_assignee_and_material_capacity(): void
    {
        $token = $this->adminToken('race-capacity-admin');
        $batch = $this->batch($token, '容量素材组', [['key' => 'photo', 'label' => '图片']]);
        $this->uploadSets($token, $batch, ['photo' => 2], 0);
        $pool = $this->pool($token, '容量积分', 1000, 'race-capacity-pool');
        $assignees = [];
        for ($index = 0; $index < 200; $index++) {
            $assignees[] = $this->eligibleUser()->public_id;
        }
        $payload = $this->taskPayload($pool['id'], 200);
        $payload['material_batch_id'] = $batch;
        $payload['batch_platform'] = 'xiaohongshu';
        $payload['batch_limit'] = 1;
        $payload['dispatch_mode'] = 'assigned';
        $payload['dispatch_accept'] = 'race';
        $payload['assignee_ids'] = $assignees;
        $created = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'race-capacity-create'])
            ->postJson('/api/v1/admin/tasks', $payload)->assertCreated();
        $taskId = $created->json('data.id');

        // 名额 200 但只有 2 组素材：发布会因素材组不足被拦，任务保持草稿。
        $response = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'race-capacity-publish'])
            ->postJson("/api/v1/admin/tasks/{$taskId}/status", ['action' => 'publish', 'reason' => '核对素材组与名额容量。']);
        $this->assertContains($response->status(), [409, 422]);
        $this->assertSame('draft', Task::query()->where('public_id', $taskId)->value('status'));

        // 名单超过 200 人直接 422，不落库。
        $payload['assignee_ids'] = [...$assignees, $this->eligibleUser()->public_id];
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'race-capacity-overflow'])
            ->postJson('/api/v1/admin/tasks', $payload)->assertUnprocessable();
    }

    public function test_material_set_upload_rejects_invalid_files_duplicates_and_oversized_batches(): void
    {
        $token = $this->adminToken('upload-guard-admin');
        $batch = $this->batch($token, '上传校验素材组', [['key' => 'photo', 'label' => '图片'], ['key' => 'menu', 'label' => '菜单']]);
        $endpoint = "/api/v1/admin/task-material-batches/{$batch}/sets";

        // 非图片文件：不能当作素材。
        $this->withToken($token)->post($endpoint, ['files' => [
            'photo' => [UploadedFile::fake()->create('note.txt', 5, 'text/plain')],
            'menu' => [UploadedFile::fake()->create('note2.txt', 5, 'text/plain')],
        ]])->assertStatus(422);

        // 同一张图被塞进两个槽位：sha256 全批次去重必须拦住，否则两个人会拿到同一张图。
        $source = UploadedFile::fake()->image('dup.png', 60, 60);
        $duplicate = UploadedFile::fake()->createWithContent('dup-copy.png', (string) file_get_contents($source->getRealPath()));
        $this->withToken($token)->post($endpoint, ['files' => ['photo' => [$source], 'menu' => [$duplicate]]])->assertStatus(422);

        // 槽位数量不一致无法配对成组。
        $this->withToken($token)->post($endpoint, ['files' => [
            'photo' => [UploadedFile::fake()->image('a1.png', 40, 40), UploadedFile::fake()->image('a2.png', 41, 40)],
            'menu' => [UploadedFile::fake()->image('b1.png', 42, 40)],
        ]])->assertStatus(422);

        // 单次上传上限 200 组。
        $single = UploadedFile::fake()->image('bulk.png', 30, 30);
        $bulk = array_fill(0, 201, $single);
        $this->withToken($token)->post($endpoint, ['files' => ['photo' => $bulk, 'menu' => $bulk]])->assertStatus(422);

        // 以上请求都不应写入任何素材组。
        $this->assertSame(0, TaskMaterialSet::query()->count());
    }

    public function test_submission_material_precheck_flags_unavailable_and_mismatched_evidence(): void
    {
        $token = $this->adminToken('precheck-admin');
        $batch = $this->batch($token, '预检素材组', [['key' => 'photo', 'label' => '图片']]);
        // 素材固定为「左暗右亮」的横向渐变，dhash 全 1；提交图固定为反方向渐变，dhash 全 0，距离必然是 64。
        $ascending = $this->gradientPng(90, 80, false);
        $this->withToken($token)->post("/api/v1/admin/task-material-batches/{$batch}/sets", ['files' => [
            'photo' => [UploadedFile::fake()->createWithContent('precheck-material.png', $ascending)],
        ]])->assertCreated()->assertJsonPath('data.set_count', 1);
        $pool = $this->pool($token, '预检积分', 1000, 'precheck-pool');
        $id = $this->createPublishedTask($token, $pool['id'], 1, $batch, 'usage_based', [
            'batch_platform' => 'xiaohongshu', 'batch_limit' => 1,
        ]);
        $task = Task::query()->where('public_id', $id)->firstOrFail();
        $claims = app(TaskClaimService::class);
        $batches = app(AccountBatchService::class);
        [$user, [$account]] = $this->verifiedBatchUser('precheck', 1);
        $batches->claim($user, $task, [$account], 'precheck-claim', $claims);
        $claim = TaskClaim::query()->where('user_id', $user->id)->firstOrFail();
        $materials = app(TaskMaterialBatchService::class);

        // 附件不是图片：预检标记为不可用，不能被当成匹配。
        Storage::disk('local')->put('q/precheck-note.txt', 'hello');
        $note = \App\Modules\Upload\Models\UploadedFile::query()->create([
            'public_id' => (string) Str::ulid(), 'owner_user_id' => $user->id, 'purpose' => 'task_submission',
            'original_name' => 'note.txt', 'extension' => 'txt', 'declared_mime' => 'text/plain',
            'detected_mime' => 'text/plain', 'declared_size' => 5, 'actual_size' => 5,
            'sha256' => hash('sha256', 'hello'), 'disk' => 'local', 'quarantine_path' => 'q/precheck-note.txt',
            'status' => 'available', 'idempotency_key_hash' => hash('sha256', 'precheck-note'), 'ticket_expires_at' => now()->addHour(),
        ]);
        $noteResult = $materials->precheckSubmission($claim, [$note->public_id]);
        $this->assertSame('unavailable', $noteResult['status']);
        $this->assertSame(0, $noteResult['checked_image_count']);

        // 附件是图片但与发放素材方向相反：dhash 距离 64，必须判 mismatch，且只提示不阻断提交。
        $png = $this->gradientPng(90, 80, true);
        Storage::disk('local')->put('q/precheck-mismatch.png', $png);
        $photo = \App\Modules\Upload\Models\UploadedFile::query()->create([
            'public_id' => (string) Str::ulid(), 'owner_user_id' => $user->id, 'purpose' => 'task_submission',
            'original_name' => 'mismatch.png', 'extension' => 'png', 'declared_mime' => 'image/png',
            'detected_mime' => 'image/png', 'declared_size' => strlen($png), 'actual_size' => strlen($png),
            'sha256' => hash('sha256', $png), 'disk' => 'local', 'quarantine_path' => 'q/precheck-mismatch.png',
            'status' => 'available', 'idempotency_key_hash' => hash('sha256', 'precheck-mismatch'), 'ticket_expires_at' => now()->addHour(),
        ]);
        $photoResult = $materials->precheckSubmission($claim, [$photo->public_id]);
        $this->assertSame(1, $photoResult['checked_image_count']);
        $this->assertCount(1, $photoResult['slots']);
        $this->assertSame(64, $photoResult['slots'][0]['distance']);
        $this->assertSame('mismatch', $photoResult['slots'][0]['status']);
        $this->assertSame('mismatch', $photoResult['status']);
    }

    /** 构造已实名且平台账号已审核通过的多账号领取人。 @return array{0:User,1:array<int,string>} */
    private function verifiedBatchUser(string $suffix, int $count): array
    {
        $user = $this->eligibleUser();
        DB::table('user_identity_verifications')->insert([
            'public_id' => (string) Str::ulid(), 'user_id' => $user->id, 'provider' => 'test',
            'status' => 'verified', 'real_name_masked' => '测*', 'identity_number_masked' => '***',
            'identity_number_hash' => hash('sha256', 'batch-user-'.$suffix),
        ]);
        $accounts = [];
        foreach (range(1, $count) as $index) {
            $publicId = (string) Str::ulid();
            DB::table('task_platform_accounts')->insert([
                'public_id' => $publicId, 'user_id' => $user->id, 'platform' => 'xiaohongshu',
                'handle' => $suffix.'-'.$index, 'nickname' => $suffix.$index,
                'homepage' => 'https://example.org/'.$suffix.$index, 'followers' => 500,
                'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $accounts[] = $publicId;
        }

        return [$user, $accounts];
    }

    private function batch(string $token, string $name, array $slots, string $policy = 'usage_based'): string
    {
        return $this->withToken($token)->postJson('/api/v1/admin/task-material-batches', [
            'name' => $name,
            'slot_definitions' => $slots,
            'release_policy' => $policy,
        ])->assertCreated()->json('data.id');
    }

    /**
     * @param  array<string,int>  $counts  每个槽位上传多少张，按顺序配对成组
     */
    private function uploadSets(string $token, string $batchId, array $counts, int $seed): void
    {
        $files = [];
        $index = 0;
        foreach ($counts as $slotKey => $count) {
            for ($position = 1; $position <= $count; $position++) {
                $index++;
                // 尺寸按序号变化，保证每张图片内容不同，避免命中 sha256 全库去重。
                $files[$slotKey][] = UploadedFile::fake()->image("{$slotKey}-{$seed}-{$position}.png", 40 + $seed + $index, 40 + ($index % 7));
            }
        }
        $this->withToken($token)->post("/api/v1/admin/task-material-batches/{$batchId}/sets", ['files' => $files])
            ->assertCreated()
            ->assertJsonPath('data.set_count', max($counts));
    }

    private function createPublishedTask(string $token, string $poolId, int $quota, string $batchId, string $policy, array $extra = []): string
    {
        $payload = $this->taskPayload($poolId, $quota);
        $payload['material_batch_id'] = $batchId;
        $payload['material_release_policy'] = $policy;
        $payload = array_replace($payload, $extra);
        $taskId = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'material-task-'.$batchId])
            ->postJson('/api/v1/admin/tasks', $payload)->assertCreated()->json('data.id');
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'material-publish-'.$batchId])
            ->postJson("/api/v1/admin/tasks/{$taskId}/status", ['action' => 'publish', 'reason' => '素材包预检完成，正式发布。'])
            ->assertOk()->assertJsonPath('data.status', 'published');

        return $taskId;
    }

    /** @return array<string,mixed> */
    private function pool(string $token, string $name, int $amount, string $key): array
    {
        return $this->withToken($token)->withHeaders(['Idempotency-Key' => $key])->postJson('/api/v1/admin/reward-budget-pools', [
            'name' => $name, 'asset_type' => 'points', 'total_amount' => $amount, 'reason' => '初始化素材包测试预算池。',
        ])->assertCreated()->json('data');
    }

    /** @return array<string,mixed> */
    private function taskPayload(string $poolId, int $quota): array
    {
        return [
            'visibility' => 'public', 'category' => 'campaign', 'task_type' => 'one_time',
            'participation_mode' => 'claim_and_submit', 'verification_mode' => 'manual',
            'title' => '素材分发包任务', 'description' => '领取任务时原子分配一组唯一图片素材。', 'tags' => ['素材'],
            'rewards' => [['type' => 'points', 'points' => 10]],
            'reward_budgets' => [['reward_sequence' => 1, 'budget_pool_id' => $poolId]],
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
        if (! $this->seeded) {
            $this->seed(RbacSeeder::class);
            $this->seed(SystemSettingDefinitionSeeder::class);
            $this->seeded = true;
        }
        $existing = AdminUser::query()->where('account', $account)->first();
        if ($existing === null) {
            $existing = AdminUser::query()->create(['account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!']);
            $existing->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));
        }

        return $this->postJson('/api/v1/admin/auth/login', ['account' => $account, 'password' => 'AdminPassword12345!'])->assertOk()->json('data.access_token');
    }
}
