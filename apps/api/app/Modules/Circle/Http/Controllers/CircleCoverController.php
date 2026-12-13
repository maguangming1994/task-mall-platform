<?php

namespace App\Modules\Circle\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Circle\Models\Circle;
use App\Modules\Upload\Models\UploadedFile;
use App\Modules\Upload\Services\ControlledUploadDiskResolver;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 圈子封面公开读取：仅允许访问当前圈子 cover_url 引用的图片文件。
 */
class CircleCoverController extends Controller
{
    public function show(Circle $circle, UploadedFile $file, ControlledUploadDiskResolver $disks): StreamedResponse
    {
        $allowedMimes = config('uploads.mimes.image', []);
        $coverPath = route('circle-covers.show', ['circle' => $circle, 'file' => $file], false);

        abort_unless(
            $circle->is_published
                && is_string($circle->cover_url)
                && str_ends_with($circle->cover_url, $coverPath)
                && $file->purpose === 'circle_cover'
                && $file->status === 'clean'
                && is_string($file->detected_mime)
                && in_array($file->detected_mime, $allowedMimes, true),
            404,
        );
        abort_unless($disks->disk($file->disk)->exists($file->quarantine_path), 404);

        return response()->stream(function () use ($file, $disks): void {
            $stream = $disks->disk($file->disk)->readStream($file->quarantine_path);
            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $file->detected_mime,
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
