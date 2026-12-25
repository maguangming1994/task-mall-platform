<?php

namespace App\Modules\Media\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Media\Models\MediaAsset;
use App\Modules\Media\Models\MediaStorageProvider;
use App\Modules\Media\Services\MediaStorageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaAssetController extends Controller
{
    public function show(MediaAsset $mediaAsset): RedirectResponse
    {
        abort_unless($mediaAsset->status === 'active' && filled($mediaAsset->public_url), 404);

        return redirect()->away($mediaAsset->public_url, 302, [
            'Cache-Control' => 'public, max-age=60',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /**
     * 同域下载：素材图存放在对象存储，直接跳转外域会让浏览器 H5 的 fetch 因跨域被拦，
     * 这里由后端读取原文件再回写，前端据此才能把整组素材保存到相册。
     */
    public function download(MediaAsset $mediaAsset, MediaStorageService $storage): StreamedResponse
    {
        abort_unless($mediaAsset->status === 'active' && filled($mediaAsset->object_path), 404);
        $path = (string) $mediaAsset->object_path;
        $provider = MediaStorageProvider::query()->where('provider', (string) $mediaAsset->storage_provider)->where('enabled', true)->first();
        if ($provider === null) {
            // 历史素材可能对不上现存的存储配置，退回到受控上传磁盘读取，读不到再返回 404。
            $disk = Storage::disk((string) config('uploads.disk', 'local'));
        } else {
            $disk = $storage->controlledDisk(filled($mediaAsset->public_url) ? $storage->publicDiskName($provider) : $storage->privateDiskName($provider));
        }
        abort_unless($disk->exists($path), 404);

        $filename = filled($mediaAsset->original_name) ? (string) $mediaAsset->original_name : 'material-'.$mediaAsset->public_id;

        return response()->streamDownload(function () use ($disk, $path): void {
            $stream = $disk->readStream($path);
            if ($stream !== null) {
                fpassthru($stream);
                fclose($stream);
            }
        }, $filename, [
            'Content-Type' => (string) ($mediaAsset->mime_type ?: 'application/octet-stream'),
            'Cache-Control' => 'private, max-age=60',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
