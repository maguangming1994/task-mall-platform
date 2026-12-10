<?php

namespace App\Modules\Media\Jobs;

use App\Modules\Media\Models\MediaAsset;
use App\Modules\Media\Models\MediaStorageMigration;
use App\Modules\Media\Models\MediaStorageProvider;
use App\Modules\Media\Services\MediaStorageService;
use App\Modules\Upload\Models\UploadedFile as ControlledUploadedFile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;
use Throwable;

class MigrateMediaStorage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public readonly int $migrationId)
    {
        $this->onQueue('media-migrations');
    }

    public function handle(MediaStorageService $storage): void
    {
        $migration = MediaStorageMigration::query()->find($this->migrationId);
        if ($migration === null || $migration->status !== 'pending') {
            return;
        }

        $source = MediaStorageProvider::query()->where('provider', $migration->from_provider)->firstOrFail();
        $target = MediaStorageProvider::query()->where('provider', $migration->to_provider)->firstOrFail();
        $sourceDisk = $storage->disk($source);
        $targetDisk = $storage->disk($target);
        $errors = [];
        $failureLogs = 0;
        // 按“源存储剩余数量”回推已完成数，使首次执行、失败重试和中断续跑都能得到一致进度。
        $remainingAssets = MediaAsset::query()
            ->where('storage_provider', $source->provider)
            ->where('status', 'active')
            ->count();
        $remainingFiles = ControlledUploadedFile::query()
            ->whereIn('disk', $storage->uploadedDiskNamesForProvider($source))
            ->count();
        $migration->update([
            'status' => 'running',
            'started_at' => $migration->started_at ?? now(),
            'processed_assets' => max(0, $migration->total_assets - $remainingAssets),
            'failed_assets' => 0,
            'processed_files' => max(0, $migration->total_files - $remainingFiles),
            'failed_files' => 0,
            'error_summary' => [],
        ]);
        $storage->log($migration, 'info', 'executing', '迁移任务开始执行。', [
            'remaining_assets' => $remainingAssets,
            'remaining_files' => $remainingFiles,
        ]);

        MediaAsset::query()
            ->where('storage_provider', $source->provider)
            ->where('status', 'active')
            ->orderBy('id')
            ->chunkById(100, function ($assets) use ($migration, $sourceDisk, $targetDisk, $target, $storage, &$errors, &$failureLogs): void {
                foreach ($assets as $asset) {
                    try {
                        $stream = $sourceDisk->readStream($asset->object_path);
                        if (! is_resource($stream)) {
                            throw new RuntimeException('无法读取源文件。');
                        }
                        try {
                            $targetDisk->writeStream($asset->object_path, $stream, [
                                'ContentType' => $asset->mime_type,
                            ]);
                        } finally {
                            fclose($stream);
                        }
                        if (! $targetDisk->exists($asset->object_path) || $targetDisk->size($asset->object_path) !== $asset->size_bytes) {
                            $targetDisk->delete($asset->object_path);
                            throw new RuntimeException('目标文件校验失败。');
                        }

                        $asset->update([
                            'storage_provider' => $target->provider,
                            'public_url' => $storage->publicUrl($target, $asset->object_path),
                        ]);
                        if ($migration->delete_source) {
                            $sourceDisk->delete($asset->object_path);
                        }
                        $migration->increment('processed_assets');
                    } catch (Throwable $exception) {
                        report($exception);
                        $migration->increment('failed_assets');
                        $this->logFailure($storage, $migration, 'asset', $asset->public_id, $exception, $failureLogs);
                        if (count($errors) < 50) {
                            $errors[] = ['asset_id' => $asset->public_id, 'message' => mb_substr($exception->getMessage(), 0, 300)];
                        }
                    }
                }
            });

        $this->migrateUploadedFiles($migration, $source, $target, $storage, $errors, $failureLogs);

        $migration->refresh();
        $failed = $migration->failed_assets + $migration->failed_files;
        $migration->update([
            'status' => $failed > 0 ? 'completed_with_errors' : 'completed',
            'error_summary' => $errors,
            'completed_at' => now(),
        ]);
        $storage->log($migration, $failed > 0 ? 'warning' : 'info', 'completed', $failed > 0 ? '迁移完成，存在失败项。' : '迁移完成。', [
            'processed_assets' => $migration->processed_assets,
            'failed_assets' => $migration->failed_assets,
            'processed_files' => $migration->processed_files,
            'failed_files' => $migration->failed_files,
        ]);
    }

    /**
     * 迁移头像、帖子、任务凭证等受控上传文件。
     *
     * 帖子媒体（含历史 community 用途文件）写入目标公共桶并生成 CDN 地址，
     * 其余私有文件写入目标私有桶，继续通过受控接口访问。
     *
     * @param  array<int,array<string,string>>  $errors
     */
    private function migrateUploadedFiles(
        MediaStorageMigration $migration,
        MediaStorageProvider $source,
        MediaStorageProvider $target,
        MediaStorageService $storage,
        array &$errors,
        int &$failureLogs,
    ): void {
        $targetPrivateName = $storage->privateDiskName($target);
        $targetPublicName = $storage->publicDiskName($target);
        $targetDisks = [];
        foreach ([$targetPrivateName, $targetPublicName] as $name) {
            $targetDisks[$name] = $storage->controlledDisk($name);
        }

        $sourceDiskNames = ControlledUploadedFile::query()
            ->whereIn('disk', $storage->uploadedDiskNamesForProvider($source))
            ->distinct()
            ->pluck('disk');

        foreach ($sourceDiskNames as $sourceDiskName) {
            try {
                $sourceDisk = $storage->controlledDisk($sourceDiskName);
            } catch (Throwable $exception) {
                report($exception);
                $remaining = ControlledUploadedFile::query()->where('disk', $sourceDiskName)->count();
                $migration->increment('failed_files', $remaining);
                $storage->log($migration, 'error', 'source_disk_failed', '无法构建源存储磁盘，该批文件未迁移。', [
                    'disk' => $sourceDiskName,
                    'remaining_files' => $remaining,
                    'message' => mb_substr($exception->getMessage(), 0, 300),
                ]);

                continue;
            }

            ControlledUploadedFile::query()
                ->where('disk', $sourceDiskName)
                ->orderBy('id')
                ->chunkById(100, function ($files) use ($migration, $sourceDiskName, $sourceDisk, $targetPrivateName, $targetPublicName, $targetDisks, $storage, &$errors, &$failureLogs): void {
                    foreach ($files as $file) {
                        try {
                            $toPublic = str_starts_with($sourceDiskName, 'public:') || $file->purpose === 'community';
                            $targetName = $toPublic ? $targetPublicName : $targetPrivateName;
                            $targetDisk = $targetDisks[$targetName];
                            $targetPath = $toPublic ? $this->communityObjectPath($file) : $file->quarantine_path;
                            $mime = (string) ($file->detected_mime ?: $file->declared_mime);

                            $stream = $sourceDisk->readStream($file->quarantine_path);
                            if (! is_resource($stream)) {
                                throw new RuntimeException('无法读取源文件。');
                            }
                            try {
                                $targetDisk->writeStream($targetPath, $stream, ['ContentType' => $mime]);
                            } finally {
                                fclose($stream);
                            }

                            $expected = (int) ($file->actual_size ?? $file->declared_size);
                            if (! $targetDisk->exists($targetPath) || (int) $targetDisk->size($targetPath) !== $expected) {
                                $targetDisk->delete($targetPath);
                                throw new RuntimeException('目标文件校验失败。');
                            }

                            $attributes = ['disk' => $targetName, 'quarantine_path' => $targetPath];
                            if ($toPublic) {
                                $attributes['public_url'] = $storage->controlledPublicUrl($targetName, $targetPath);
                            }
                            $file->update($attributes);
                            if ($migration->delete_source && $sourceDiskName !== $targetName) {
                                $sourceDisk->delete($file->quarantine_path);
                            }
                            $migration->increment('processed_files');
                        } catch (Throwable $exception) {
                            report($exception);
                            $migration->increment('failed_files');
                            $this->logFailure($storage, $migration, 'file', $file->public_id, $exception, $failureLogs);
                            if (count($errors) < 50) {
                                $errors[] = ['file_id' => $file->public_id, 'message' => mb_substr($exception->getMessage(), 0, 300)];
                            }
                        }
                    }
                });
        }
    }

    /** 帖子媒体统一落到公共桶的 media/community 前缀。 */
    private function communityObjectPath(ControlledUploadedFile $file): string
    {
        if (str_starts_with($file->quarantine_path, 'media/community/')) {
            return $file->quarantine_path;
        }

        $date = $file->created_at?->format('Y/m') ?? now()->format('Y/m');

        return 'media/community/'.$date.'/'.basename($file->quarantine_path);
    }

    /** 限制失败明细日志数量，避免凭据错误等场景写爆日志表。 */
    private function logFailure(MediaStorageService $storage, MediaStorageMigration $migration, string $type, string $publicId, Throwable $exception, int &$count): void
    {
        if ($count >= 200) {
            return;
        }
        $count++;
        $label = $type === 'asset' ? '运营素材' : '用户文件';
        $storage->log($migration, 'error', 'item_failed', $label.'迁移失败。', [
            $type.'_id' => $publicId,
            'message' => mb_substr($exception->getMessage(), 0, 300),
        ]);
        if ($count === 200) {
            $storage->log($migration, 'warning', 'item_failed_truncated', '失败明细日志已达 200 条，后续失败仅计入数量。');
        }
    }

    public function failed(Throwable $exception): void
    {
        $message = mb_substr($exception->getMessage(), 0, 300);
        MediaStorageMigration::query()->whereKey($this->migrationId)->update([
            'status' => 'failed',
            'error_summary' => [['message' => $message]],
            'completed_at' => now(),
        ]);
        $migration = MediaStorageMigration::query()->find($this->migrationId);
        if ($migration !== null) {
            app(MediaStorageService::class)->log($migration, 'error', 'failed', '迁移任务异常中止。', ['message' => $message]);
        }
    }
}
