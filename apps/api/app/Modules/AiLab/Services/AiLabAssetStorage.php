<?php

namespace App\Modules\AiLab\Services;

use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Models\AiLabAsset;
use App\Modules\AiLab\Models\AiLabTask;
use App\Modules\AiLab\Support\AiLabErrorCode;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

class AiLabAssetStorage
{
    private const MAX_BYTES = 524_288_000;

    public function download(AiLabTask $task, string $url, string $kind): AiLabAsset
    {
        try {
            $response = Http::timeout(180)->get($url);
        } catch (Throwable $exception) {
            throw new AiLabException(AiLabErrorCode::ASSET_UNAVAILABLE, '生成结果下载失败，请稍后重试。', 409, null, $exception);
        }

        if (! $response->successful()) {
            throw new AiLabException(AiLabErrorCode::ASSET_UNAVAILABLE, '生成结果下载失败（HTTP '.$response->status().'）。', 409);
        }

        $bytes = $response->body();
        $size = strlen($bytes);
        if ($size === 0) {
            throw new AiLabException(AiLabErrorCode::ASSET_UNAVAILABLE, '生成结果为空。', 409);
        }
        if ($size > self::MAX_BYTES) {
            throw new AiLabException(AiLabErrorCode::ASSET_UNAVAILABLE, '生成结果超过大小上限。', 409);
        }

        $mime = $this->detectMime($bytes, $kind);
        if ($mime === null) {
            throw new AiLabException(AiLabErrorCode::ASSET_UNAVAILABLE, '生成结果格式不受支持。', 409);
        }

        $extension = match ($mime) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            'video/mp4' => 'mp4',
            default => 'bin',
        };

        $disk = (string) config('services.ai_lab.asset_disk', 'local');
        $path = sprintf(
            'ai-lab/%s/%d/%s/%s-%s.%s',
            $task->scope_type,
            $task->scope_id,
            $task->public_id,
            $kind,
            Str::lower(Str::random(10)),
            $extension,
        );

        Storage::disk($disk)->put($path, $bytes);

        return AiLabAsset::query()->create([
            'task_id' => $task->id,
            'kind' => $kind,
            'storage_disk' => $disk,
            'storage_path' => $path,
            'public_url' => null,
            'mime_type' => $mime,
            'size_bytes' => $size,
            'checksum_sha256' => hash('sha256', $bytes),
            'visibility' => 'private',
            'review_status' => 'pending',
            'ai_generated' => true,
            'expires_at' => now()->addDays((int) config('services.ai_lab.retention_days', 30)),
        ]);
    }

    public function temporaryUrl(AiLabAsset $asset): string
    {
        if ($asset->public_url !== null && $asset->public_url !== '') {
            return $asset->public_url;
        }

        return URL::temporarySignedRoute(
            'ai-lab.assets.show',
            now()->addMinutes(30),
            ['asset' => $asset->public_id],
        );
    }

    public function content(AiLabAsset $asset): string
    {
        $disk = Storage::disk($asset->storage_disk);
        if (! $disk->exists($asset->storage_path)) {
            throw new AiLabException(AiLabErrorCode::ASSET_UNAVAILABLE, '生成结果已过期或不存在。', 404);
        }

        return $disk->get($asset->storage_path);
    }

    private function detectMime(string $bytes, string $kind): ?string
    {
        $info = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $info !== false ? (string) finfo_buffer($info, $bytes) : '';
        if ($info !== false) {
            finfo_close($info);
        }

        if ($kind === 'video') {
            $isMp4 = str_contains(substr($bytes, 4, 8), 'ftyp') || $mime === 'video/mp4';

            return $isMp4 ? 'video/mp4' : null;
        }

        return in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true) ? $mime : null;
    }
}
