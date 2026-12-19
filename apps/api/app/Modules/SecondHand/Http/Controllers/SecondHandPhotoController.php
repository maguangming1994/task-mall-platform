<?php

namespace App\Modules\SecondHand\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Media\Models\MediaAsset;
use App\Modules\SecondHand\Models\SecondHandItem;
use App\Modules\SecondHand\Models\SecondHandOrder;
use App\Modules\Upload\Models\UploadedFile;
use App\Modules\Upload\Services\ControlledUploadDiskResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SecondHandPhotoController extends Controller
{
    // 只在已授权的商品或交易响应中签发，订单按快照查图，不依赖在售目录。
    public static function url(SecondHandItem|SecondHandOrder $source, ?string $photo): ?string
    {
        if (! $photo || ! preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/i', $photo)) {
            return null;
        }

        return URL::temporarySignedRoute('second-hand.photo', now()->addHour(), [
            'kind' => $source instanceof SecondHandOrder ? 'order' : 'item',
            'source' => $source->public_id,
            'photo' => $photo,
        ], false);
    }

    public function show(string $kind, string $source, string $photo, ControlledUploadDiskResolver $disks): StreamedResponse|RedirectResponse
    {
        if ($kind === 'order') {
            $record = SecondHandOrder::where('public_id', $source)->firstOrFail();
            abort_unless($record->cover_snapshot === $photo, 404);
        } else {
            $record = SecondHandItem::where('public_id', $source)->firstOrFail();
            abort_unless($record->displayCover() === $photo || in_array($photo, $record->images ?? [], true), 404);
        }

        $file = UploadedFile::where('public_id', $photo)->first();
        if (! $file) {
            $asset = MediaAsset::where('public_id', $photo)->where('status', 'active')->firstOrFail();
            abort_unless(filled($asset->public_url), 404);

            return redirect()->away($asset->public_url);
        }
        abort_unless($file->purpose === 'second_hand' && $file->status === 'clean'
            && (int) $file->owner_user_id === (int) $record->seller_user_id
            && in_array($file->detected_mime, config('uploads.mimes.image', []), true), 404);

        $disk = $disks->disk($file->disk);
        abort_unless($disk->exists($file->quarantine_path), 404);

        return $disk->response($file->quarantine_path, null, [
            'Content-Type' => $file->detected_mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex',
        ], 'inline');
    }
}
