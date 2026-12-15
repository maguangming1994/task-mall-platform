<?php

namespace App\Modules\Task\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Ai\Exceptions\AiNotConfiguredException;
use App\Modules\Ai\Services\AiGateway;
use App\Modules\Ai\Support\AiScene;
use App\Modules\Media\Models\MediaAsset;
use App\Modules\Media\Services\MediaStorageService;
use App\Modules\Task\Models\TaskMaterialAnalysisImage;
use App\Modules\Task\Models\TaskMaterialAnalysisJob;
use App\Modules\Task\Models\TaskMaterialBatch;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;
use ZipArchive;

/**
 * 素材包分析：把发布人给的一批图（逐张上传 / ZIP / 阿里云盘链接）先入库去重，
 * 再交给多模态模型逐图打标，最后按人工确认的类别配对成组写入任务素材包。
 *
 * 设计原则：
 * - AI 只做建议，标签和槽位必须由管理员确认后才生成素材组；
 * - 数量不一致时不隐瞒，明确告知能配出几组、每类多出几张；
 * - 网盘抓取失败不阻断业务，提示改用 ZIP / 批量上传。
 */
class TaskMaterialAnalysisService
{
    private const MAX_IMAGES = 200;

    /** 单张上限与网盘抓取保持一致（手机原图常见 10~12MB，旧值 10MB 会把大部分原图直接跳过）。 */
    private const MAX_IMAGE_BYTES = 20971520;

    /** 单次 HTTP 请求最多让 AI 识别几张，避免请求超时。 */
    private const CLASSIFY_PER_REQUEST = 5;

    /** 预取原图时的并发数：3 张 × 12MB 峰值约 36MB，兼顾速度与内存。 */
    private const PREFETCH_CONCURRENCY = 3;

    private const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'image/bmp'];

    private const LABEL_SUFFIXES = ['图片', '照片', '截图', '图像', '图', '照'];

    public function __construct(
        private readonly MediaStorageService $media,
        private readonly PerceptualHashService $hashes,
        private readonly AiGateway $ai,
        private readonly AliyunDriveShareClient $drive,
        private readonly TaskMaterialBatchService $batches,
    ) {}

    /**
     * @param  array<int,UploadedFile>  $files
     * @return array{job:TaskMaterialAnalysisJob,duplicates:int,skipped:int}
     */
    public function createFromUpload(AdminUser $admin, string $name, array $files): array
    {
        $job = $this->newJob($admin, $name, 'upload');
        // 直接传 UploadedFile 已在 PHP 临时目录的路径，让 importAll 逐张读逐张释放。
        // 之前全量 file_get_contents 进数组 —— 200 张 × 20MB = OOM。
        $entries = array_map(
            fn (UploadedFile $file): array => [
                'name' => $file->getClientOriginalName(),
                'path' => $file->getRealPath() ?: $file->getPathname(),
            ],
            array_slice($files, 0, self::MAX_IMAGES),
        );

        return $this->importAll($admin, $job, $entries);
    }

    /** @return array{job:TaskMaterialAnalysisJob,duplicates:int,skipped:int} */
    public function createFromZip(AdminUser $admin, string $name, UploadedFile $zip): array
    {
        $job = $this->newJob($admin, $name, 'zip');
        $archive = new ZipArchive;
        if ($archive->open($zip->getRealPath()) !== true) {
            $job->update(['status' => TaskMaterialAnalysisJob::STATUS_FAILED, 'error_message' => '压缩包无法打开，请确认是标准 ZIP 文件。']);

            throw ValidationException::withMessages(['file' => ['压缩包无法打开，请确认是标准 ZIP 文件（建议图片放在文件夹内一起压缩）。']]);
        }
        $entries = [];
        for ($index = 0; $index < $archive->numFiles && count($entries) < self::MAX_IMAGES; $index++) {
            $stat = $archive->statIndex($index);
            $entryName = is_array($stat) ? (string) $stat['name'] : '';
            if ($entryName === '' || str_contains($entryName, '__MACOSX') || basename($entryName) === '') {
                continue;
            }
            if (! $this->isImageName($entryName) || (int) ($stat['size'] ?? 0) > self::MAX_IMAGE_BYTES) {
                continue;
            }
            // 把单张图片落到临时文件，entry 只传 path。
            // 之前全量 getFromIndex 进数组 —— 200 张 × 20MB = OOM。
            $bytes = $archive->getFromIndex($index);
            if ($bytes === false || $bytes === '') {
                continue;
            }
            $tmpPath = tempnam(sys_get_temp_dir(), 'mat-zip-'.strlen($bytes).'-');
            if ($tmpPath === false || @file_put_contents($tmpPath, $bytes) === false) {
                unset($bytes);

                continue;
            }
            unset($bytes); // 立即释放，不让循环里多个 bytes 累积
            $entries[] = ['name' => basename($entryName), 'path' => $tmpPath];
        }
        $archive->close();

        if ($entries === []) {
            $job->update(['status' => TaskMaterialAnalysisJob::STATUS_FAILED, 'error_message' => '压缩包里没有找到图片。']);
            // 兜底：清理落盘的临时文件（正常路径由 importAll 的 finally 删）
            foreach ($entries as $e) {
                @unlink($e['path'] ?? '');
            }

            throw ValidationException::withMessages(['file' => ['压缩包里没有找到 JPG / PNG / WebP 图片。']]);
        }

        return $this->importAll($admin, $job, $entries);
    }

    /** @return array{job:TaskMaterialAnalysisJob,duplicates:int,skipped:int} */
    public function createFromNetdisk(AdminUser $admin, string $name, string $shareUrl, ?string $code): array
    {
        $step = microtime(true);
        $job = $this->newJob($admin, $name, 'netdisk');
        $job->update(['source_url' => $shareUrl, 'extract_code' => $code]);
        MaterialAnalysisTiming::mark('07 建分析任务', $step, ['job' => $job->public_id]);

        try {
            $files = $this->drive->fetchImages($shareUrl, $code, self::MAX_IMAGES);
        } catch (Throwable $exception) {
            $job->update(['status' => TaskMaterialAnalysisJob::STATUS_FAILED, 'error_message' => mb_substr($exception->getMessage(), 0, 480)]);
            if ($exception instanceof ValidationException) {
                throw $exception;
            }

            throw ValidationException::withMessages(['source_url' => ['阿里云盘读取失败：'.mb_substr($exception->getMessage(), 0, 120).'，请改用压缩包或批量上传。']]);
        }

        $step = microtime(true);
        try {
            $result = $this->importAll($admin, $job, $files);
        } finally {
            // 入库过程中已逐张删除，这里兜底清理异常中断后残留的临时文件。
            foreach ($files as $file) {
                if (isset($file['path']) && is_file($file['path'])) {
                    @unlink($file['path']);
                }
            }
        }
        MaterialAnalysisTiming::mark('08 网盘导入入库汇总', $step, [
            'images' => count($files),
            'total' => $result['job']->total_images,
            'duplicates' => $result['duplicates'],
            'skipped' => $result['skipped'],
        ]);

        return $result;
    }

    /** 分批让 AI 识别，单次最多 5 张；前端循环调用直到 pending 为空。 */
    public function classifyNext(TaskMaterialAnalysisJob $job, AdminUser $admin): TaskMaterialAnalysisJob
    {
        if ($job->status === TaskMaterialAnalysisJob::STATUS_APPLIED) {
            throw ValidationException::withMessages(['job' => ['该分析任务已经生成素材包，不能重复分类。']]);
        }
        $images = $job->images()->with('media')->where('status', TaskMaterialAnalysisImage::STATUS_PENDING)->limit(self::CLASSIFY_PER_REQUEST)->get();
        if ($images->isEmpty()) {
            $this->refreshProgress($job);

            return $job->fresh();
        }

        // 先把这一批原图并发拉回并压缩好，避免逐张串行下载 12MB 原图（每张约 8~9 秒）。
        $prefetched = $this->prefetchDataUrls($images);

        $failures = 0;
        $lastError = null;
        foreach ($images as $image) {
            $itemStart = microtime(true);
            try {
                $this->classifyImage($job, $image, $admin, $prefetched[$image->id] ?? null);
            } catch (AiNotConfiguredException $exception) {
                $this->refreshProgress($job);

                throw ValidationException::withMessages(['ai' => ['AI 视觉模型未配置，无法自动分类。可以先手动填写类别，或联系管理员配置 AI_VISION_MODEL 后重试。']]);
            } catch (Throwable $exception) {
                $failures++;
                $lastError = $exception->getMessage();
            }
            MaterialAnalysisTiming::mark('09 AI 单张合计', $itemStart, ['name' => $image->original_name]);
        }

        $this->refreshProgress($job);
        if ($failures === $images->count() && $lastError !== null) {
            throw ValidationException::withMessages(['ai' => ['AI 分类失败：'.mb_substr($lastError, 0, 160)]]);
        }

        return $job->fresh();
    }

    /** 人工修正单张图片的类别；传空字符串表示忽略该图片。 */
    public function updateLabel(TaskMaterialAnalysisJob $job, TaskMaterialAnalysisImage $image, ?string $label): TaskMaterialAnalysisImage
    {
        if ($image->task_material_analysis_job_id !== $job->id) {
            throw ValidationException::withMessages(['image' => ['该图片不属于当前分析任务。']]);
        }
        if ($job->status === TaskMaterialAnalysisJob::STATUS_APPLIED) {
            throw ValidationException::withMessages(['job' => ['该分析任务已生成素材包，不能再修改分类。']]);
        }
        $label = trim((string) $label);
        if ($label === '') {
            $image->update(['status' => TaskMaterialAnalysisImage::STATUS_IGNORED]);

            return $image->fresh();
        }
        if (mb_strlen($label) > 20) {
            throw ValidationException::withMessages(['label' => ['类别名称最多 20 个字。']]);
        }
        $image->update([
            'label' => $this->normalizeLabel($label),
            'status' => TaskMaterialAnalysisImage::STATUS_CLASSIFIED,
            'confidence' => null,
            'reason' => '管理员手动指定',
        ]);

        return $image->fresh();
    }

    /**
     * 汇总分类结果：给出建议槽位、能配出的组数与各类多余张数。
     *
     * @return array<string,mixed>
     */
    public function summarize(TaskMaterialAnalysisJob $job): array
    {
        $classified = $job->images()->where('status', TaskMaterialAnalysisImage::STATUS_CLASSIFIED)->orderBy('sort_order')->get();
        $groups = [];
        foreach ($classified as $image) {
            $label = $this->normalizeLabel((string) $image->label);
            if ($label === '') {
                continue;
            }
            $groups[$label] ??= ['label' => $label, 'count' => 0, 'confidence_total' => 0.0, 'images' => []];
            $groups[$label]['count']++;
            $groups[$label]['confidence_total'] += (float) ($image->confidence ?? 0);
            $groups[$label]['images'][] = $image->public_id;
        }
        usort($groups, static fn (array $left, array $right): int => $right['count'] <=> $left['count']);

        $slots = [];
        $requiredSets = $groups === [] ? 0 : min(array_column($groups, 'count'));
        foreach (array_values($groups) as $index => $group) {
            $slots[] = [
                'key' => 'slot_'.($index + 1),
                'label' => $group['label'],
                'count' => $group['count'],
                'average_confidence' => $group['count'] === 0 ? null : round($group['confidence_total'] / $group['count'], 2),
                'surplus' => $group['count'] - $requiredSets,
                'image_ids' => $group['images'],
            ];
        }

        return [
            'suggested_slots' => $slots,
            'required_sets' => $requiredSets,
            'unclassified_count' => $job->images()->where('status', TaskMaterialAnalysisImage::STATUS_PENDING)->count(),
            'ignored_count' => $job->images()->where('status', TaskMaterialAnalysisImage::STATUS_IGNORED)->count(),
        ];
    }

    /**
     * 按人工确认的槽位生成任务素材包。
     *
     * slots 每项支持 {label, source_label}：label 是最终槽位名（可改名），source_label 是
     * AI 原始标签（留空表示与 label 相同）。这样管理员改槽位名不会打断图片归类。
     *
     * @param  array<int,array{label:string,source_label?:?string}>  $slots
     */
    public function apply(AdminUser $admin, TaskMaterialAnalysisJob $job, string $name, string $releasePolicy, array $slots): TaskMaterialBatch
    {
        if ($job->status === TaskMaterialAnalysisJob::STATUS_APPLIED) {
            throw ValidationException::withMessages(['job' => ['该分析任务已经生成过素材包。']]);
        }
        $labels = [];
        // 原始标签 => 最终槽位名
        $sourceToLabel = [];
        foreach ($slots as $slot) {
            $label = $this->normalizeLabel((string) ($slot['label'] ?? ''));
            $source = $this->normalizeLabel((string) ($slot['source_label'] ?? ''));
            if ($source === '') {
                $source = $label;
            }
            if ($label === '') {
                throw ValidationException::withMessages(['slots' => ['槽位名称不能为空。']]);
            }
            if (in_array($label, $labels, true)) {
                throw ValidationException::withMessages(['slots' => ['槽位名称不能重复。']]);
            }
            if (array_key_exists($source, $sourceToLabel)) {
                throw ValidationException::withMessages(['slots' => ["原始类别「{$source}」被重复使用，请只保留一个槽位。"]]);
            }
            $labels[] = $label;
            $sourceToLabel[$source] = $label;
        }
        if ($labels === []) {
            throw ValidationException::withMessages(['slots' => ['至少确认一个槽位后才能生成素材包。']]);
        }

        $classified = $job->images()->where('status', TaskMaterialAnalysisImage::STATUS_CLASSIFIED)->orderBy('sort_order')->get();
        $assetsByLabel = [];
        foreach ($classified as $image) {
            $source = $this->normalizeLabel((string) $image->label);
            if (! isset($sourceToLabel[$source]) || $image->media_asset_id === null) {
                continue;
            }
            $assetsByLabel[$sourceToLabel[$source]][] = [
                'media_asset_id' => (int) $image->media_asset_id,
                'sha256' => (string) $image->sha256,
                'phash' => $image->phash,
            ];
        }
        $counts = [];
        foreach ($labels as $label) {
            $count = count($assetsByLabel[$label] ?? []);
            if ($count < 1) {
                throw ValidationException::withMessages(['slots' => ["「{$label}」没有任何已分类图片，无法成组。"]]);
            }
            $counts[$label] = $count;
        }

        $slotDefinitions = [];
        $trimmed = [];
        foreach (array_values($labels) as $index => $label) {
            $key = 'slot_'.($index + 1);
            $slotDefinitions[] = ['key' => $key, 'label' => $label];
            $trimmed[$key] = array_slice($assetsByLabel[$label], 0, min($counts));
        }

        // batch 创建 → 配组 → job 标 applied 三步必须在同一个事务里，
        // 否则 batch 已落库但 job 状态没翻，admin 会困惑为什么还能点 apply。
        return DB::transaction(function () use ($admin, $name, $releasePolicy, $slotDefinitions, $trimmed, $job) {
            $batch = $this->batches->create($admin, $name, $slotDefinitions, $releasePolicy);
            $this->batches->attachPreparedSets($batch, $trimmed);
            $job->update([
                'status' => TaskMaterialAnalysisJob::STATUS_APPLIED,
                'task_material_batch_id' => $batch->id,
                'release_policy' => $batch->release_policy,
            ]);

            return $batch->fresh(['sets']);
        });
    }

    /** @return array<string,mixed> */
    public function present(TaskMaterialAnalysisJob $job, bool $includeImages = true): array
    {
        $summary = $this->summarize($job);

        return [
            'id' => $job->public_id,
            'name' => $job->name,
            'source_type' => $job->source_type,
            'source_url' => $job->source_url,
            'status' => $job->status,
            'total_images' => $job->total_images,
            'analyzed_images' => $job->analyzed_images,
            'progress_percent' => $job->total_images === 0 ? 0 : (int) floor($job->analyzed_images / $job->total_images * 100),
            'error_message' => $job->error_message,
            'release_policy' => $job->release_policy,
            'batch_id' => $job->batch?->public_id,
            'batch_name' => $job->batch?->name,
            'created_at' => $job->created_at?->toIso8601String(),
            ...$summary,
            'images' => $includeImages ? $job->images()->with('media')->limit(self::MAX_IMAGES)->get()->map(fn (TaskMaterialAnalysisImage $image): array => [
                'id' => $image->public_id,
                'name' => $image->original_name,
                'url' => $image->media?->deliveryUrl(),
                'label' => $image->label,
                'confidence' => $image->confidence,
                'reason' => $image->reason,
                'status' => $image->status,
            ])->values()->all() : null,
        ];
    }

    /**
     * @param  array<int,array{name:string,bytes?:string,path?:string}>  $entries
     * @return array{job:TaskMaterialAnalysisJob,duplicates:int,skipped:int}
     */
    private function importAll(AdminUser $admin, TaskMaterialAnalysisJob $job, array $entries): array
    {
        $duplicates = 0;
        $skipped = 0;
        $sortOrder = 0;
        foreach ($entries as $entry) {
            $sortOrder++;
            $itemStart = microtime(true);
            $path = $entry['path'] ?? null;
            MaterialAnalysisTiming::mark('08 循环开始', $itemStart, [
                'name' => $entry['name'] ?? null,
                'has_path' => $path !== null,
                'path_exists' => $path !== null ? is_file($path) : false,
                'has_bytes_key' => array_key_exists('bytes', $entry),
                'total_entries' => count($entries),
                'index' => $sortOrder,
            ]);
            try {
                // 网盘链路落盘后按需读取，逐张释放，避免整批图片同时驻留内存。
                $bytes = $entry['bytes'] ?? ($path !== null ? (string) @file_get_contents($path) : '');
                if ($bytes === '') {
                    $skipped++;
                    MaterialAnalysisTiming::mark('08 跳过', $itemStart, ['name' => $entry['name'], 'reason' => '读取失败']);

                    continue;
                }
                if (strlen($bytes) > self::MAX_IMAGE_BYTES) {
                    $skipped++;
                    MaterialAnalysisTiming::mark('08 跳过', $itemStart, ['name' => $entry['name'], 'reason' => '超过单张上限', 'bytes' => strlen($bytes)]);

                    continue;
                }
                $step = microtime(true);
                $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
                if (! in_array($mime, self::IMAGE_MIMES, true)) {
                    $skipped++;
                    MaterialAnalysisTiming::mark('08 跳过', $itemStart, ['name' => $entry['name'], 'reason' => '格式不支持', 'mime' => $mime]);

                    continue;
                }
                $sha256 = hash('sha256', $bytes);
                $isDuplicate = $job->images()->where('sha256', $sha256)->exists();
                MaterialAnalysisTiming::mark('08 识别+去重', $step, ['name' => $entry['name'], 'duplicate' => $isDuplicate]);
                if ($isDuplicate) {
                    $duplicates++;

                    continue;
                }
                $step = microtime(true);
                $asset = $this->storeAsset($admin, $entry['name'], $bytes, $mime);
                MaterialAnalysisTiming::mark('08 上传媒体', $step, ['name' => $entry['name'], 'bytes' => strlen($bytes), 'asset_id' => $asset?->id]);
                $step = microtime(true);
                TaskMaterialAnalysisImage::query()->create([
                    'task_material_analysis_job_id' => $job->id,
                    'media_asset_id' => $asset?->id,
                    'original_name' => mb_substr($entry['name'], 0, 255),
                    'sha256' => $sha256,
                    'phash' => $this->hashes->dhashFromBytes($bytes),
                    'status' => TaskMaterialAnalysisImage::STATUS_PENDING,
                    'sort_order' => $sortOrder,
                ]);
                MaterialAnalysisTiming::mark('08 计算phash+写库', $step, ['name' => $entry['name']]);
                MaterialAnalysisTiming::mark('08 单张入库合计', $itemStart, ['name' => $entry['name']]);
            } finally {
                if ($path !== null && is_file($path)) {
                    @unlink($path);
                }
            }
        }

        $job->update([
            'total_images' => $job->images()->count(),
            'analyzed_images' => 0,
            'status' => TaskMaterialAnalysisJob::STATUS_READY,
        ]);
        if ($job->total_images === 0) {
            $job->update(['status' => TaskMaterialAnalysisJob::STATUS_FAILED, 'error_message' => '没有可用的图片（可能全部重复或格式不支持）。']);
            throw ValidationException::withMessages(['file' => ['没有可用的图片：请确认是 JPG / PNG / WebP 且不重复。']]);
        }

        return ['job' => $job->fresh(), 'duplicates' => $duplicates, 'skipped' => $skipped];
    }

    private function storeAsset(AdminUser $admin, string $name, string $bytes, string $mime): ?MediaAsset
    {
        MaterialAnalysisTiming::mark('08 storeAsset开始', microtime(true), ['name' => $name, 'bytes' => strlen($bytes), 'mime' => $mime]);
        $temp = tempnam(sys_get_temp_dir(), 'material-analysis-');
        if ($temp === false) {
            MaterialAnalysisTiming::mark('08 storeAsset失败', microtime(true), ['name' => $name, 'reason' => 'tempnam_failed']);

            return null;
        }
        $startedAt = microtime(true);
        try {
            file_put_contents($temp, $bytes);
            $file = new UploadedFile($temp, mb_substr($name, 0, 200), $mime, null, true);

            $result = $this->media->upload($file, $admin);
            MaterialAnalysisTiming::mark('08 storeAsset成功', $startedAt, ['name' => $name, 'asset_id' => $result?->id]);

            return $result;
        } catch (Throwable $exception) {
            // 媒体库拒绝（超限/类型识别失败）时不留空资产，并记下原因便于排查。
            MaterialAnalysisTiming::mark('08 媒体上传失败', $startedAt, ['name' => $name, 'error' => mb_substr($exception->getMessage(), 0, 200), 'class' => get_class($exception)]);

            return null;
        } finally {
            if (is_file($temp)) {
                @unlink($temp);
            }
        }
    }

    /**
     * 并发预取一批图片并压成 dataUrl。
     * 只处理有外网直链（COS/CDN）的资产；本地磁盘读取本身很快，仍走原来的串行链路。
     *
     * @param  iterable<TaskMaterialAnalysisImage>  $images
     * @return array<int,string> image_id => dataUrl
     */
    private function prefetchDataUrls(iterable $images): array
    {
        $urls = [];
        foreach ($images as $image) {
            $url = $image->media?->public_url;
            if (is_string($url) && str_starts_with($url, 'http')) {
                $urls[$image->id] = $url;
            }
        }
        if ($urls === []) {
            return [];
        }

        $result = [];
        foreach (array_chunk($urls, self::PREFETCH_CONCURRENCY, true) as $batch) {
            $startedAt = microtime(true);
            try {
                $responses = Http::pool(fn (Pool $pool) => array_map(
                    static fn (string $url) => $pool->connectTimeout(5)->timeout(45)->get($url),
                    array_values($batch),
                ));
            } catch (Throwable) {
                continue;
            }

            $index = 0;
            foreach ($batch as $imageId => $url) {
                $response = $responses[$index] ?? null;
                unset($responses[$index]);
                $index++;
                if (! $response instanceof Response || ! $response->successful()) {
                    continue;
                }
                $bytes = $response->body();
                if ($bytes === '') {
                    continue;
                }
                $jpeg = $this->downscaleWithGd($bytes) ?? $this->downscaleWithImageMagick($bytes);
                unset($bytes);
                if ($jpeg !== null) {
                    $result[$imageId] = 'data:image/jpeg;base64,'.base64_encode($jpeg);
                }
            }
            unset($responses);
            gc_collect_cycles();
            MaterialAnalysisTiming::mark('09 并发预取图片', $startedAt, ['batch' => count($batch), 'ok_count' => count($result)]);
        }

        return $result;
    }

    private function classifyImage(TaskMaterialAnalysisJob $job, TaskMaterialAnalysisImage $image, AdminUser $admin, ?string $prefetchedDataUrl = null): void
    {
        $step = microtime(true);
        $dataUrl = $prefetchedDataUrl ?? $this->dataUrl($image);
        MaterialAnalysisTiming::mark('09 读取并压缩图片', $step, ['name' => $image->original_name, 'ok' => $dataUrl !== null, 'prefetched' => $prefetchedDataUrl !== null]);
        if ($dataUrl === null) {
            $image->update(['status' => TaskMaterialAnalysisImage::STATUS_IGNORED, 'reason' => '图片无法解析，请人工确认']);

            return;
        }
        $step = microtime(true);
        $result = $this->ai->vision(
            AiScene::MATERIAL_CLASSIFY,
            '判断这张图片属于商家门店素材中的哪一类。只输出 JSON：'
            .'{"label":"不超过8个字的类别名","confidence":0到1之间的小数,"reason":"不超过30字"}。'
            .'常见类别：门头、店内环境、菜单、收银台、营业执照、产品图、后厨、其他；'
            .'如果都不贴切，请给出最准确的短类别名，不要照抄示例。',
            [$dataUrl],
            ['admin_user_id' => $admin->id, 'subject_type' => 'task_material_analysis_job', 'subject_id' => $job->public_id],
        );
        MaterialAnalysisTiming::mark('09 视觉模型调用', $step, ['name' => $image->original_name, 'label' => $result['label'] ?? null]);
        $label = $this->normalizeLabel((string) ($result['label'] ?? ''));
        if ($label === '') {
            $label = '其他';
        }
        $step = microtime(true);
        $image->update([
            'label' => $label,
            'confidence' => min(1, max(0, (float) ($result['confidence'] ?? 0))),
            'reason' => mb_substr(trim((string) ($result['reason'] ?? '')), 0, 200),
            'status' => TaskMaterialAnalysisImage::STATUS_CLASSIFIED,
        ]);
        MaterialAnalysisTiming::mark('09 写回标签', $step, ['name' => $image->original_name, 'label' => $label]);
    }

    private function refreshProgress(TaskMaterialAnalysisJob $job): void
    {
        $analyzed = $job->images()->where('status', TaskMaterialAnalysisImage::STATUS_CLASSIFIED)->count();
        $pending = $job->images()->where('status', TaskMaterialAnalysisImage::STATUS_PENDING)->count();
        $job->update([
            'analyzed_images' => $analyzed,
            'status' => $pending === 0 && $job->status !== TaskMaterialAnalysisJob::STATUS_APPLIED
                ? TaskMaterialAnalysisJob::STATUS_ANALYZED
                : $job->status,
        ]);
    }

    private function dataUrl(TaskMaterialAnalysisImage $image): ?string
    {
        $bytes = $this->readMediaBytes($image->media);
        if ($bytes === null) {
            return null;
        }
        // 先用 GD（进程内、最快）；GD 解不了的编码异常 JPEG 再交给 ImageMagick 兜底。
        $jpeg = $this->downscaleWithGd($bytes) ?? $this->downscaleWithImageMagick($bytes);
        if ($jpeg === null) {
            return null;
        }

        return 'data:image/jpeg;base64,'.base64_encode($jpeg);
    }

    private function downscaleWithGd(string $bytes): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }
        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            return null;
        }
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, 720 / max(1, max($width, $height)));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        ob_start();
        imagejpeg($canvas, null, 78);
        $jpeg = (string) ob_get_clean();
        imagedestroy($canvas);
        imagedestroy($source);

        return $jpeg === '' ? null : $jpeg;
    }

    /**
     * ImageMagick 兜底：GD 对部分手机原图（熵编码异常 / HEIC 转存）会直接失败，
     * ImageMagick 的容错解码能读出来，再缩到 720px 交给视觉模型。
     * 二进制路径可用 AI_IMAGE_CONVERT_BIN 指定，未安装时自动跳过。
     */
    private function downscaleWithImageMagick(string $bytes): ?string
    {
        $binary = $this->imageMagickBinary();
        if ($binary === null) {
            return null;
        }

        $input = tempnam(sys_get_temp_dir(), 'material-src-');
        $output = tempnam(sys_get_temp_dir(), 'material-jpg-');
        if ($input === false || $output === false) {
            return null;
        }
        $output .= '.jpg';
        try {
            if (@file_put_contents($input, $bytes) === false) {
                return null;
            }
            $command = sprintf(
                '%s %s -auto-orient -resize %s -quality 78 %s 2>&1',
                escapeshellarg($binary),
                escapeshellarg($input),
                escapeshellarg('720x720>'),
                escapeshellarg($output),
            );
            $lines = [];
            $exitCode = 1;
            exec($command, $lines, $exitCode);
            if ($exitCode !== 0 || ! is_file($output)) {
                MaterialAnalysisTiming::mark('09 ImageMagick 解码失败', microtime(true), ['exit' => $exitCode, 'output' => mb_substr(implode(' ', $lines), 0, 160)]);

                return null;
            }
            $jpeg = (string) @file_get_contents($output);

            return $jpeg === '' ? null : $jpeg;
        } catch (Throwable) {
            return null;
        } finally {
            if (is_file($input)) {
                @unlink($input);
            }
            if (is_file($output)) {
                @unlink($output);
            }
        }
    }

    private function imageMagickBinary(): ?string
    {
        static $resolved = false;
        static $binary = null;
        if ($resolved) {
            return $binary;
        }
        $resolved = true;
        if (! function_exists('exec')) {
            return null;
        }

        $configured = trim((string) config('services.ai.image_convert_bin', ''));
        $candidates = $configured !== '' ? [$configured] : ['magick', 'convert'];
        foreach ($candidates as $candidate) {
            $lines = [];
            $exitCode = 1;
            try {
                exec(escapeshellarg($candidate).' -version 2>&1', $lines, $exitCode);
            } catch (Throwable) {
                continue;
            }
            // Windows 自带 convert.exe 也会返回 0，必须确认输出里确实是 ImageMagick。
            if ($exitCode === 0 && str_contains(implode(' ', $lines), 'ImageMagick')) {
                $binary = $candidate;

                return $binary;
            }
        }

        return null;
    }

    private function readMediaBytes(?MediaAsset $asset): ?string
    {
        if ($asset === null) {
            return null;
        }
        // 依次尝试默认存储（本地可能是 s3/COS）与 public 盘，最后再走交付地址。
        $disks = array_unique(array_filter([config('filesystems.default'), 'public']));
        foreach ($disks as $disk) {
            try {
                if ($asset->object_path !== null && Storage::disk($disk)->exists($asset->object_path)) {
                    return Storage::disk($disk)->get($asset->object_path);
                }
            } catch (Throwable) {
                continue;
            }
        }
        // 云存储（如腾讯云 COS）有公开直链，优先用它读取，避免走需要鉴权的交付接口。
        $urls = array_unique(array_filter([$asset->public_url, $asset->deliveryUrl()]));
        foreach ($urls as $url) {
            try {
                $response = Http::connectTimeout(5)->timeout(30)->get($url);
                if ($response->successful()) {
                    return $response->body();
                }
            } catch (Throwable) {
                continue;
            }
        }

        return null;
    }

    private function newJob(AdminUser $admin, string $name, string $sourceType): TaskMaterialAnalysisJob
    {
        return TaskMaterialAnalysisJob::query()->create([
            'name' => mb_substr(trim($name), 0, 120),
            'source_type' => $sourceType,
            'status' => TaskMaterialAnalysisJob::STATUS_READY,
            'release_policy' => $this->batches->defaultReleasePolicy(),
            'created_by_admin_id' => $admin->id,
        ]);
    }

    private function normalizeLabel(string $label): string
    {
        $label = trim(preg_replace('/\s+/u', '', $label) ?? '');
        if ($label === '') {
            return '';
        }
        foreach (self::LABEL_SUFFIXES as $suffix) {
            if (mb_strlen($label) > mb_strlen($suffix) && str_ends_with($label, $suffix)) {
                $label = mb_substr($label, 0, mb_strlen($label) - mb_strlen($suffix));

                break;
            }
        }

        return mb_substr(trim($label), 0, 20);
    }

    private function isImageName(string $name): bool
    {
        return in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp', 'bmp'], true);
    }
}
