<?php

namespace App\Modules\Task\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Media\Services\MediaStorageService;
use App\Modules\Settings\Services\SystemSettingService;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskClaim;
use App\Modules\Task\Models\TaskMaterialAllocation;
use App\Modules\Task\Models\TaskMaterialAsset;
use App\Modules\Task\Models\TaskMaterialBatch;
use App\Modules\Task\Models\TaskMaterialSet;
use App\Modules\Task\Models\TaskVersion;
use App\Modules\Upload\Models\UploadedFile;
use App\Modules\Upload\Services\ControlledUploadDiskResolver;
use Illuminate\Http\UploadedFile as HttpUploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * 任务素材组分发。
 *
 * 发布人按槽位（门头图 / 菜单图 / 收银图 …）批量上传图片，同一槽位按选择顺序配对成组：
 * 第 1 组拿到每栏第 1 张，第 2 组拿到每栏第 2 张，因此同一个人拿到的一组图互不相同，
 * 不同人之间也不会重复。发布时锁定快照并按固定打乱序列发放，保证可复现、可审计。
 */
class TaskMaterialBatchService
{
    private const MAX_SLOTS = 9;

    private const MAX_SETS_PER_UPLOAD = 200;

    private const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(
        private readonly MediaStorageService $media,
        private readonly PerceptualHashService $hashes,
        private readonly ControlledUploadDiskResolver $disks,
        private readonly SystemSettingService $settings,
    ) {}

    /**
     * @param  array<int,array{key:string,label:string}>  $slots
     */
    public function create(AdminUser $admin, string $name, array $slots, ?string $releasePolicy = null): TaskMaterialBatch
    {
        $definitions = $this->normalizeSlots($slots);
        $policy = in_array($releasePolicy, TaskMaterialBatch::RELEASE_POLICIES, true)
            ? $releasePolicy
            : $this->defaultReleasePolicy();

        return TaskMaterialBatch::query()->create([
            'name' => trim($name),
            'slot_definitions' => $definitions,
            'set_count' => 0,
            'status' => 'ready',
            'snapshot_hash' => $this->snapshotHash($definitions, []),
            'release_policy' => $policy,
            'created_by_admin_id' => $admin->id,
        ]);
    }

    /**
     * 按槽位分栏批量上传：每栏文件数量必须一致，按选择顺序配对成组。
     *
     * @param  array<string,array<int,HttpUploadedFile>>  $files
     */
    public function appendSets(AdminUser $admin, TaskMaterialBatch $batch, array $files): int
    {
        $this->assertEditable($batch);
        $slots = collect($batch->slot_definitions);
        $counts = [];
        foreach ($slots as $slot) {
            $slotFiles = $files[$slot['key']] ?? [];
            if ($slotFiles === []) {
                throw ValidationException::withMessages(['files' => ["槽位「{$slot['label']}」还没有选择图片，每组都必须包含全部槽位。"]]);
            }
            $counts[$slot['key']] = count($slotFiles);
        }
        foreach ($files as $key => $list) {
            if (! $slots->contains('key', $key) && $list !== []) {
                throw ValidationException::withMessages(['files' => ['存在未定义的槽位，请刷新素材包配置后重试。']]);
            }
        }
        if (count(array_unique($counts)) !== 1) {
            throw ValidationException::withMessages(['files' => ['各槽位图片数量必须一致，否则无法配对成组；请删除多余图片或补齐缺失槽位。']]);
        }
        $setCount = (int) reset($counts);
        if ($setCount < 1 || $setCount > self::MAX_SETS_PER_UPLOAD) {
            throw ValidationException::withMessages(['files' => ['单次最多上传 '.self::MAX_SETS_PER_UPLOAD.' 组，且至少 1 组。']]);
        }

        DB::transaction(function () use ($admin, $batch, $slots, $files, $setCount): void {
            $nextSetNo = (int) $batch->sets()->max('set_no') + 1;
            for ($index = 0; $index < $setCount; $index++) {
                $set = TaskMaterialSet::query()->create([
                    'task_material_batch_id' => $batch->id,
                    'set_no' => $nextSetNo + $index,
                    'status' => TaskMaterialSet::STATUS_AVAILABLE,
                ]);
                foreach ($slots as $sortOrder => $slot) {
                    $this->attachAsset($admin, $batch, $set, $slot['key'], $files[$slot['key']][$index], $sortOrder);
                }
            }
            $this->refreshSnapshot($batch);
        });

        return $setCount;
    }

    public function replaceAsset(AdminUser $admin, TaskMaterialBatch $batch, TaskMaterialSet $set, string $slotKey, HttpUploadedFile $file): TaskMaterialAsset
    {
        $this->assertEditable($batch);
        $this->assertSetBelongs($batch, $set);
        $asset = $set->assets()->where('slot_key', $slotKey)->first();
        if ($asset === null) {
            throw ValidationException::withMessages(['slot_key' => ['该组不含此槽位，无法替换。']]);
        }

        return DB::transaction(function () use ($admin, $batch, $slotKey, $asset, $file): TaskMaterialAsset {
            $prepared = $this->prepareUpload($admin, $batch, $slotKey, $file, $asset->id);
            $asset->update(['media_asset_id' => $prepared['media_asset_id'], 'sha256' => $prepared['sha256'], 'phash' => $prepared['phash']]);
            $this->refreshSnapshot($batch);

            return $asset->fresh();
        });
    }

    public function deleteSet(TaskMaterialBatch $batch, TaskMaterialSet $set): void
    {
        $this->assertEditable($batch);
        $this->assertSetBelongs($batch, $set);
        if ($set->status !== TaskMaterialSet::STATUS_AVAILABLE) {
            throw ValidationException::withMessages(['set' => ['只有未分配出去的素材组可以删除。']]);
        }
        DB::transaction(function () use ($batch, $set): void {
            TaskMaterialAsset::query()->where('task_material_set_id', $set->id)->delete();
            $set->delete();
            $next = 1;
            foreach ($batch->sets()->orderBy('set_no')->lockForUpdate()->get() as $remaining) {
                if ($remaining->set_no !== $next) {
                    $remaining->update(['set_no' => $next]);
                }
                $next++;
            }
            $this->refreshSnapshot($batch);
        });
    }

    /** 组内排序：按传入的槽位顺序重排展示顺序。 */
    public function reorderSet(TaskMaterialBatch $batch, TaskMaterialSet $set, array $slotKeys): void
    {
        $this->assertEditable($batch);
        $this->assertSetBelongs($batch, $set);
        $existing = $set->assets()->pluck('slot_key')->sort()->values()->all();
        $requested = collect($slotKeys)->map(fn ($key) => (string) $key)->sort()->values()->all();
        if ($existing !== $requested) {
            throw ValidationException::withMessages(['slot_keys' => ['排序必须包含且只包含该组的全部槽位。']]);
        }
        DB::transaction(function () use ($set, $slotKeys): void {
            foreach (array_values($slotKeys) as $order => $key) {
                $set->assets()->where('slot_key', (string) $key)->update(['sort_order' => $order]);
            }
        });
    }

    /** @return array<string,mixed> */
    public function reference(string $publicId): array
    {
        $batch = TaskMaterialBatch::query()->where('public_id', $publicId)->first();
        if ($batch === null) {
            throw ValidationException::withMessages(['material_batch_id' => ['选择的素材包不存在。']]);
        }
        if ($batch->status !== 'ready' || $batch->locked_at !== null) {
            throw ValidationException::withMessages(['material_batch_id' => ['素材包已绑定其他任务版本，不能重复使用。']]);
        }
        $validCount = $this->validSetCount($batch);
        if ($validCount < 1) {
            throw ValidationException::withMessages(['material_batch_id' => ['素材包至少需要一组完整素材（每个槽位都有图片）。']]);
        }

        return [
            'id' => $batch->public_id,
            'name' => $batch->name,
            'snapshot_hash' => $batch->snapshot_hash,
            'slot_definitions' => $batch->slot_definitions,
            'set_count' => $validCount,
            'release_policy' => $batch->release_policy,
        ];
    }

    public function lockForPublish(Task $task, TaskVersion $version): ?TaskMaterialBatch
    {
        $reference = $version->content['material_batch'] ?? null;
        if (! is_array($reference)) {
            return null;
        }
        $batch = TaskMaterialBatch::query()->where('public_id', $reference['id'] ?? '')->lockForUpdate()->first();
        if ($batch === null || $batch->status !== 'ready' || $batch->locked_at !== null) {
            throw ValidationException::withMessages(['material_batch_id' => ['素材包不存在、已被占用或当前不可发布。']]);
        }
        if (! hash_equals((string) $batch->snapshot_hash, (string) ($reference['snapshot_hash'] ?? ''))) {
            throw ValidationException::withMessages(['material_batch_id' => ['素材包在任务草稿创建后发生过变化，请重新保存任务版本。']]);
        }
        $needed = (int) ($version->content['reward_quota_total'] ?? 0);
        if ($this->validSetCount($batch) < $needed) {
            throw ValidationException::withMessages(['material_batch_id' => ["素材组数不足：当前 {$this->validSetCount($batch)} 组，任务需要 {$needed} 组，请补充素材后重新保存任务版本。"]]);
        }
        $policy = $reference['release_policy'] ?? null;
        if (in_array($policy, TaskMaterialBatch::RELEASE_POLICIES, true)) {
            $batch->release_policy = $policy;
        }
        $seed = bin2hex(random_bytes(16));
        $this->applyDispatchOrder($batch, $seed);
        $batch->update([
            'task_id' => $task->id,
            'task_version_id' => $version->id,
            'status' => 'locked',
            'locked_at' => now(),
            'shuffle_seed' => $seed,
            'release_policy' => $batch->release_policy,
        ]);

        return $batch->fresh();
    }

    public function allocateForClaim(TaskClaim $claim, TaskVersion $version): ?TaskMaterialSet
    {
        // SELECT ... FOR UPDATE 只有在事务内才持锁，否则 autocommit 下语句执行完立即释放，
        // 两个并发领取请求会同时查到同一个 available 组 → 重复发素材。
        return DB::transaction(function () use ($claim, $version): ?TaskMaterialSet {
            $reference = $version->content['material_batch'] ?? null;
            if (! is_array($reference)) {
                return null;
            }
            $batch = TaskMaterialBatch::query()->where('public_id', $reference['id'] ?? '')->lockForUpdate()->first();
            if ($batch === null || $batch->task_version_id !== $version->id || $batch->locked_at === null) {
                throw ValidationException::withMessages(['task' => ['任务素材包快照无效，请联系平台管理员。']]);
            }
            $set = TaskMaterialSet::query()
                ->where('task_material_batch_id', $batch->id)
                ->where('status', TaskMaterialSet::STATUS_AVAILABLE)
                ->orderBy('dispatch_rank')
                ->orderBy('set_no')
                ->lockForUpdate()
                ->first();
            if ($set === null) {
                throw ValidationException::withMessages(['task' => ['该任务的可分配素材组已用完。']]);
            }
            $set->update([
                'status' => TaskMaterialSet::STATUS_ALLOCATED,
                'allocated_task_claim_id' => $claim->id,
                'allocated_user_id' => $claim->user_id,
                'allocated_at' => now(),
            ]);
            TaskMaterialAllocation::query()->create([
                'task_material_set_id' => $set->id,
                'task_claim_id' => $claim->id,
                'user_id' => $claim->user_id,
                'status' => 'allocated',
                'allocated_at' => now(),
            ]);

            return $set->fresh(['assets.media']);
        });
    }

    /**
     * 释放或作废该次领取占用的素材组。
     *
     * usage_based（默认）：用户还没看过素材、也没提交过材料时回收可再次发放；否则作废。
     * 旧 always_release 也只回收未使用的组。always_void：一律作废。
     */
    public function releaseForClaim(TaskClaim $claim, string $trigger): void
    {
        DB::transaction(function () use ($claim, $trigger): void {
            $set = TaskMaterialSet::query()->where('allocated_task_claim_id', $claim->id)->lockForUpdate()->first();
            if ($set === null || $set->status !== TaskMaterialSet::STATUS_ALLOCATED) {
                return;
            }
            $batch = TaskMaterialBatch::query()->find($set->task_material_batch_id);
            $policy = $batch->release_policy ?? $this->defaultReleasePolicy();
            $used = $set->first_viewed_at !== null || (int) $claim->submission_count > 0;
            $reusable = ! $used && $policy !== 'always_void';
            $allocationStatus = $reusable ? 'released' : 'void';
            if ($reusable) {
                $set->update([
                    'status' => TaskMaterialSet::STATUS_AVAILABLE,
                    'allocated_task_claim_id' => null,
                    'allocated_user_id' => null,
                    'allocated_at' => null,
                    'first_viewed_at' => null,
                    'release_count' => $set->release_count + 1,
                    'last_released_at' => now(),
                ]);
            } else {
                $set->update([
                    'status' => TaskMaterialSet::STATUS_VOID,
                    'last_released_at' => now(),
                ]);
            }
            TaskMaterialAllocation::query()
                ->where('task_claim_id', $claim->id)
                ->where('status', 'allocated')
                ->update(['status' => $allocationStatus, 'released_at' => now(), 'release_trigger' => $trigger, 'updated_at' => now()]);
        });
    }

    /** 审核通过后标记为已使用，避免同一组图片被再次发放。 */
    public function consumeForClaim(TaskClaim $claim): void
    {
        $set = TaskMaterialSet::query()->where('allocated_task_claim_id', $claim->id)->first();
        if ($set === null || $set->status !== TaskMaterialSet::STATUS_ALLOCATED) {
            return;
        }
        $set->update(['status' => TaskMaterialSet::STATUS_USED]);
        TaskMaterialAllocation::where('task_claim_id', $claim->id)->where('status', 'allocated')
            ->update(['status' => 'used']);
    }

    // 调用方已在同一事务中锁定领取记录。与取消、到期处理保持相同锁顺序。
    public function markViewed(TaskClaim $claim): array
    {
        $set = TaskMaterialSet::where('allocated_task_claim_id', $claim->id)
            ->where('allocated_user_id', $claim->user_id)->lockForUpdate()->first();
        if (! $set || ! in_array($set->status, [TaskMaterialSet::STATUS_ALLOCATED, TaskMaterialSet::STATUS_USED], true)
            || ($claim->status === 'claimed' && $claim->completion_deadline_at?->isPast())) {
            throw ValidationException::withMessages(['task' => ['当前任务已无法查看素材，请刷新任务。']]);
        }
        if (! $set->first_viewed_at) {
            $set->update(['first_viewed_at' => now()]);
        }

        return $this->presentClaimSet($claim);
    }

    public function availableCount(TaskVersion $version): ?int
    {
        $id = $version->content['material_batch']['id'] ?? null;
        if (! is_string($id)) {
            return null;
        }
        $batch = TaskMaterialBatch::query()->where('public_id', $id)->first();

        return $batch === null ? 0 : $batch->sets()->where('status', TaskMaterialSet::STATUS_AVAILABLE)->count();
    }

    /**
     * 提交材料时与所分配素材组做感知哈希比对，仅作人工审核的预检提示。
     *
     * @param  array<int,string>  $filePublicIds
     * @return array<string,mixed>|null
     */
    public function precheckSubmission(TaskClaim $claim, array $filePublicIds): ?array
    {
        $set = TaskMaterialSet::query()->where('allocated_task_claim_id', $claim->id)->with(['assets', 'batch'])->first();
        if ($set === null) {
            return null;
        }
        $thresholds = $this->thresholds();
        $userHashes = [];
        foreach ($filePublicIds as $publicId) {
            $file = UploadedFile::query()->where('public_id', $publicId)->first();
            if ($file === null || ! in_array((string) $file->detected_mime, self::IMAGE_MIMES, true)) {
                continue;
            }
            $hash = $this->dhashForUploadedFile($file);
            if ($hash !== null) {
                $userHashes[] = $hash;
            }
        }

        $slots = collect($set->batch?->slot_definitions ?? [])->keyBy('key');
        $results = [];
        $worst = null;
        $unavailable = $userHashes === [];
        foreach ($set->assets as $asset) {
            $best = null;
            foreach ($userHashes as $hash) {
                $distance = $this->hashes->distance($asset->phash, $hash);
                if ($distance !== null && ($best === null || $distance < $best)) {
                    $best = $distance;
                }
            }
            if ($best === null) {
                $unavailable = true;
            }
            $worst = $worst === null ? $best : ($best === null ? $worst : max($worst, $best));
            $results[] = [
                'slot_key' => $asset->slot_key,
                'slot_label' => $slots->get($asset->slot_key)['label'] ?? $asset->slot_key,
                'distance' => $best,
                'status' => match (true) {
                    $best === null => 'unavailable',
                    $best <= $thresholds['pass'] => 'pass',
                    $best <= $thresholds['suspect'] => 'suspect',
                    default => 'mismatch',
                },
            ];
        }

        $status = match (true) {
            $unavailable => 'unavailable',
            $worst === null => 'unavailable',
            $worst <= $thresholds['pass'] => 'pass',
            $worst <= $thresholds['suspect'] => 'suspect',
            default => 'mismatch',
        };

        return [
            'status' => $status,
            'thresholds' => $thresholds,
            'checked_image_count' => count($userHashes),
            'slots' => $results,
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /** @return array<string,mixed> */
    public function present(TaskMaterialBatch $batch, bool $includeSets = false): array
    {
        $sets = $batch->sets();
        $statusCounts = (clone $sets)->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');

        return [
            'id' => $batch->public_id,
            'name' => $batch->name,
            'slot_definitions' => $batch->slot_definitions,
            'set_count' => $batch->set_count,
            'valid_set_count' => $this->validSetCount($batch),
            'available_count' => (int) ($statusCounts[TaskMaterialSet::STATUS_AVAILABLE] ?? 0),
            'allocated_count' => (int) ($statusCounts[TaskMaterialSet::STATUS_ALLOCATED] ?? 0),
            'used_count' => (int) ($statusCounts[TaskMaterialSet::STATUS_USED] ?? 0),
            'void_count' => (int) ($statusCounts[TaskMaterialSet::STATUS_VOID] ?? 0),
            'status' => $batch->status,
            'release_policy' => $batch->release_policy,
            'snapshot_hash' => $batch->snapshot_hash,
            'locked_at' => $batch->locked_at?->toIso8601String(),
            'sets' => $includeSets ? $this->presentSets($batch) : null,
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public function presentSets(TaskMaterialBatch $batch): array
    {
        $slots = collect($batch->slot_definitions)->keyBy('key');

        return $batch->sets()->with(['assets.media'])->orderBy('set_no')->limit(200)->get()->map(function (TaskMaterialSet $set) use ($slots): array {
            return [
                'id' => $set->public_id,
                'set_no' => $set->set_no,
                'status' => $set->status,
                'dispatch_rank' => $set->dispatch_rank,
                'slots' => $set->assets->sortBy('sort_order')->map(fn (TaskMaterialAsset $asset): array => [
                    'slot_key' => $asset->slot_key,
                    'slot_label' => $slots->get($asset->slot_key)['label'] ?? $asset->slot_key,
                    'file_id' => $asset->media?->public_id,
                    'url' => $asset->media?->deliveryUrl(),
                    'sha256' => $asset->sha256,
                ])->values()->all(),
            ];
        })->values()->all();
    }

    /** @return array<string,mixed>|null */
    public function presentClaimSet(TaskClaim $claim, bool $forReview = false): ?array
    {
        $set = TaskMaterialSet::query()->where('allocated_task_claim_id', $claim->id)->with(['assets.media', 'batch'])->first();
        if ($set === null || ! in_array($set->status, [TaskMaterialSet::STATUS_ALLOCATED, TaskMaterialSet::STATUS_USED], true)) {
            return null;
        }
        $visible = $forReview || $set->first_viewed_at !== null;
        $slots = collect($set->batch?->slot_definitions ?? [])->keyBy('key');

        return [
            'id' => $set->public_id,
            'set_no' => $set->set_no,
            'batch_name' => $set->batch?->name,
            'viewed_at' => $set->first_viewed_at?->toIso8601String(),
            'slots' => $set->assets->sortBy('sort_order')->map(fn (TaskMaterialAsset $asset): array => [
                'slot_key' => $asset->slot_key,
                'slot_label' => $slots->get($asset->slot_key)['label'] ?? $asset->slot_key,
                'file_id' => $visible ? $asset->media?->public_id : null,
                'url' => $visible ? $asset->media?->deliveryUrl() : null,
                // 同域下载地址：H5 端批量保存时需要能直接取字节，外域直链会被浏览器跨域拦截。
                'download_url' => $visible && $asset->media !== null ? $asset->media->deliveryUrl().'/download' : null,
            ])->values()->all(),
        ];
    }

    /** @return array{pass:int,suspect:int} */
    public function thresholds(): array
    {
        return [
            'pass' => $this->intSetting('tasks.material_phash_pass_distance', 6),
            'suspect' => $this->intSetting('tasks.material_phash_suspect_distance', 14),
        ];
    }

    public function defaultReleasePolicy(): string
    {
        try {
            $value = (string) $this->settings->read('tasks.material_release_policy')['value'];
        } catch (Throwable) {
            return 'usage_based';
        }

        return in_array($value, TaskMaterialBatch::RELEASE_POLICIES, true) ? $value : 'usage_based';
    }

    /** @param array<int,array<string,mixed>> $slots */
    private function normalizeSlots(array $slots): array
    {
        if ($slots === [] || count($slots) > self::MAX_SLOTS) {
            throw ValidationException::withMessages(['slot_definitions' => ['素材包需要 1 到 '.self::MAX_SLOTS.' 个槽位。']]);
        }
        $normalized = [];
        foreach ($slots as $slot) {
            $key = strtolower(trim((string) ($slot['key'] ?? '')));
            $label = trim((string) ($slot['label'] ?? ''));
            if (! preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key)) {
                throw ValidationException::withMessages(['slot_definitions' => ['槽位标识只能使用小写字母、数字和下划线，且以字母开头。']]);
            }
            if ($label === '' || mb_strlen($label) > 20) {
                throw ValidationException::withMessages(['slot_definitions' => ['槽位名称不能为空且最多 20 个字符。']]);
            }
            if (collect($normalized)->contains('key', $key)) {
                throw ValidationException::withMessages(['slot_definitions' => ['槽位标识不能重复。']]);
            }
            $normalized[] = ['key' => $key, 'label' => $label];
        }

        return $normalized;
    }

    private function attachAsset(AdminUser $admin, TaskMaterialBatch $batch, TaskMaterialSet $set, string $slotKey, HttpUploadedFile $file, int $sortOrder): TaskMaterialAsset
    {
        $prepared = $this->prepareUpload($admin, $batch, $slotKey, $file, null);
        $asset = TaskMaterialAsset::query()->create([
            'task_material_set_id' => $set->id,
            'slot_key' => $slotKey,
            'media_asset_id' => $prepared['media_asset_id'],
            'sha256' => $prepared['sha256'],
            'phash' => $prepared['phash'],
            'sort_order' => $sortOrder,
        ]);

        return $asset;
    }

    /** @return array{media_asset_id:int,sha256:string,phash:?string} */
    private function prepareUpload(AdminUser $admin, TaskMaterialBatch $batch, string $slotKey, HttpUploadedFile $file, ?int $ignoreAssetId): array
    {
        $path = $file->getRealPath();
        if ($path === false) {
            throw ValidationException::withMessages(['files' => ['无法读取上传图片。']]);
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (! in_array($mime, self::IMAGE_MIMES, true)) {
            throw ValidationException::withMessages(['files' => ['素材只支持 JPG、PNG、WebP 图片。']]);
        }
        $sha256 = hash_file('sha256', $path);
        $this->assertShaAvailable($batch, $sha256, $ignoreAssetId, null);
        $media = $this->media->upload($file, $admin);

        return [
            'media_asset_id' => $media->id,
            'sha256' => $sha256,
            'phash' => $this->hashes->dhashFromPath($path),
        ];
    }

    /**
     * 直接用已入库的图片写入配对成组的素材组（素材包分析结果确认后走这里）。
     *
     * @param  array<string,array<int,array{media_asset_id:int,sha256:string,phash:?string}>>  $assetsBySlot
     */
    public function attachPreparedSets(TaskMaterialBatch $batch, array $assetsBySlot): int
    {
        $this->assertEditable($batch);
        $slots = collect($batch->slot_definitions);
        $counts = [];
        foreach ($slots as $slot) {
            $list = $assetsBySlot[$slot['key']] ?? [];
            if ($list === []) {
                throw ValidationException::withMessages(['slots' => ["槽位「{$slot['label']}」没有可用的图片，无法配对成组。"]]);
            }
            $counts[$slot['key']] = count($list);
        }
        if (count(array_unique($counts)) !== 1) {
            throw ValidationException::withMessages(['slots' => ['各槽位图片数量必须一致，请先补齐或删除多余图片后再生成素材组。']]);
        }
        $setCount = (int) reset($counts);
        foreach ($assetsBySlot as $key => $list) {
            if (! $slots->contains('key', $key) && $list !== []) {
                throw ValidationException::withMessages(['slots' => ['存在素材包未定义的槽位，请重新确认分类。']]);
            }
        }
        foreach ($assetsBySlot as $list) {
            foreach ($list as $asset) {
                $this->assertShaAvailable($batch, $asset['sha256'], null, null);
            }
        }

        DB::transaction(function () use ($batch, $slots, $assetsBySlot, $setCount): void {
            $nextSetNo = (int) $batch->sets()->max('set_no') + 1;
            for ($index = 0; $index < $setCount; $index++) {
                $set = TaskMaterialSet::query()->create([
                    'task_material_batch_id' => $batch->id,
                    'set_no' => $nextSetNo + $index,
                    'status' => TaskMaterialSet::STATUS_AVAILABLE,
                ]);
                foreach ($slots as $sortOrder => $slot) {
                    $asset = $assetsBySlot[$slot['key']][$index];
                    TaskMaterialAsset::query()->create([
                        'task_material_set_id' => $set->id,
                        'slot_key' => $slot['key'],
                        'media_asset_id' => $asset['media_asset_id'],
                        'sha256' => $asset['sha256'],
                        'phash' => $asset['phash'],
                        'sort_order' => $sortOrder,
                    ]);
                }
            }
            $this->refreshSnapshot($batch);
        });

        return $setCount;
    }

    /** 全库去重：同一张图不能出现两次，避免不同接单人拿到相同素材。 */
    private function assertShaAvailable(TaskMaterialBatch $batch, string $sha256, ?int $ignoreAssetId, ?string $slotLabel): void
    {
        $duplicate = TaskMaterialAsset::query()
            ->where('sha256', $sha256)
            ->when($ignoreAssetId !== null, fn ($query) => $query->whereKeyNot($ignoreAssetId))
            ->with('set.batch')
            ->first();
        if ($duplicate === null) {
            return;
        }
        $duplicateBatch = $duplicate->set?->batch;
        $label = $duplicateBatch?->slot_definitions !== null
            ? (collect($duplicateBatch->slot_definitions)->firstWhere('key', $duplicate->slot_key)['label'] ?? $duplicate->slot_key)
            : ($slotLabel ?? $duplicate->slot_key);
        $scope = $duplicateBatch !== null && $duplicate->set->task_material_batch_id === $batch->id
            ? "本素材包第 {$duplicate->set->set_no} 组的「{$label}」"
            : "素材包「{$duplicateBatch?->name}」";
        throw ValidationException::withMessages(['files' => ["图片重复：与{$scope}完全相同。每个接单人拿到的图片必须唯一，请更换图片。"]]);
    }

    private function dhashForUploadedFile(UploadedFile $file): ?string
    {
        try {
            $stream = $this->disks->disk((string) $file->disk)->readStream((string) $file->quarantine_path);
            if (! is_resource($stream)) {
                return null;
            }
            try {
                return $this->hashes->dhashFromStream($stream);
            } finally {
                fclose($stream);
            }
        } catch (Throwable) {
            return null;
        }
    }

    private function validSetCount(TaskMaterialBatch $batch): int
    {
        // 作废组（已消耗或明确不可再发）不能发给领取人，也不能算进任务发布所需的组数。
        return $batch->sets()->whereNotIn('status', [TaskMaterialSet::STATUS_INVALID, TaskMaterialSet::STATUS_VOID])->count();
    }

    private function refreshSnapshot(TaskMaterialBatch $batch): void
    {
        $batch->unsetRelation('sets');
        $total = $batch->sets()->max('set_no') ?? 0;
        $batch->update([
            'set_count' => (int) $total,
            'snapshot_hash' => $this->snapshotHash($batch->slot_definitions, $this->snapshotRows($batch)),
        ]);
    }

    /** @return array<int,array<string,mixed>> */
    private function snapshotRows(TaskMaterialBatch $batch): array
    {
        return $batch->sets()->with('assets')->orderBy('set_no')->get()->map(fn (TaskMaterialSet $set): array => [
            'set_no' => $set->set_no,
            'assets' => $set->assets->sortBy('slot_key')->map(fn (TaskMaterialAsset $asset): array => [
                'slot_key' => $asset->slot_key,
                'sha256' => $asset->sha256,
            ])->values()->all(),
        ])->values()->all();
    }

    /** @param array<int,array<string,mixed>> $slots */
    private function snapshotHash(array $slots, array $rows): string
    {
        return hash('sha256', json_encode(['slots' => $slots, 'sets' => $rows], JSON_UNESCAPED_UNICODE));
    }

    private function applyDispatchOrder(TaskMaterialBatch $batch, string $seed): void
    {
        $ids = $batch->sets()
            ->where('status', TaskMaterialSet::STATUS_AVAILABLE)
            ->orderBy('set_no')
            ->pluck('id')
            ->all();
        mt_srand((int) hexdec(substr($seed, 0, 8)));
        shuffle($ids);
        foreach ($ids as $rank => $id) {
            TaskMaterialSet::query()->whereKey($id)->update(['dispatch_rank' => $rank + 1]);
        }
        mt_srand();
    }

    private function assertEditable(TaskMaterialBatch $batch): void
    {
        if ($batch->locked_at !== null || $batch->status !== 'ready') {
            throw ValidationException::withMessages(['material_batch_id' => ['素材包已随任务发布锁定，不能再修改。']]);
        }
    }

    private function assertSetBelongs(TaskMaterialBatch $batch, TaskMaterialSet $set): void
    {
        if ($set->task_material_batch_id !== $batch->id) {
            throw ValidationException::withMessages(['set' => ['素材组不属于该素材包。']]);
        }
    }

    private function intSetting(string $key, int $fallback): int
    {
        try {
            return (int) $this->settings->read($key)['value'];
        } catch (Throwable) {
            return $fallback;
        }
    }

    /** 供测试与运营核对：按发放顺序返回可分配组。 */
    public function dispatchOrder(TaskMaterialBatch $batch): Collection
    {
        return $batch->sets()
            ->where('status', '!=', TaskMaterialSet::STATUS_INVALID)
            ->orderBy('dispatch_rank')
            ->orderBy('set_no')
            ->get();
    }
}
