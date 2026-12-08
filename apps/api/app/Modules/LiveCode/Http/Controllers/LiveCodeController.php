<?php

namespace App\Modules\LiveCode\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\LiveCode\Models\LiveCode;
use App\Modules\Share\Services\MiniProgramCodeService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * 活码公开接口：小程序 / H5 扫码后读取标题与目标二维码，并按需输出小程序码图片。
 */
class LiveCodeController extends Controller
{
    public function __construct(private readonly MiniProgramCodeService $codes) {}

    public function show(LiveCode $liveCode): JsonResponse
    {
        if ($liveCode->status !== LiveCode::STATUS_ACTIVE) {
            return ApiResponse::error('LIVE_CODE_NOT_FOUND', '活码不存在或已停用。', 404);
        }

        $liveCode->increment('scan_count');

        return ApiResponse::success([
            'id' => $liveCode->public_id,
            'title' => $liveCode->title,
            'qr_image_url' => $liveCode->qr_image_url,
            'scan_count' => (int) $liveCode->scan_count,
        ]);
    }

    /** 输出活码对应的小程序码 PNG；小程序未配置或接口异常时 404。 */
    public function minicode(LiveCode $liveCode): Response
    {
        $png = $this->codes->unlimitedPng($liveCode->public_id, LiveCode::MINI_PAGE);
        if ($png === null) {
            abort(404, '小程序码暂不可用');
        }

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=2592000',
            'Access-Control-Allow-Origin' => '*',
        ]);
    }
}
