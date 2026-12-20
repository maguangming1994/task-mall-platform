<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskMaterialAsset;
use App\Modules\Task\Models\TaskMaterialBatch;
use App\Modules\Task\Models\TaskMaterialSet;
use App\Modules\Task\Models\TaskRewardBudget;
use App\Modules\Task\Services\PerceptualHashService;
use App\Modules\Task\Services\TaskClaimService;
use App\Modules\Task\Services\TaskSubmissionService;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TaskMaterialBatchFlowTest extends TestCase
{
    use RefreshDatabase;

    private bool $seeded = false;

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

    private function createPublishedTask(string $token, string $poolId, int $quota, string $batchId, string $policy): string
    {
        $payload = $this->taskPayload($poolId, $quota);
        $payload['material_batch_id'] = $batchId;
        $payload['material_release_policy'] = $policy;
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
