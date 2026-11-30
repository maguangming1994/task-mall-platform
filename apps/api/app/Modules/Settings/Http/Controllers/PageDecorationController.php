<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Settings\Services\PageSchemeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PageDecorationController extends Controller
{
    /**
     * 用户端读取装修：按请求学校与客户端渠道返回已生效方案，未配置的页面回落到全站。
     */
    public function show(Request $request, PageSchemeService $schemes): JsonResponse
    {
        $campusId = $request->attributes->get('campus_database_id');
        // 与全站客户端平台头一致：小程序读 miniapp 方案，公众号/H5 读 h5 方案。
        $channel = $request->header('X-Client-Platform') === 'wechat-mini' ? 'miniapp' : 'h5';

        return ApiResponse::success($schemes->resolve($campusId === null ? null : (int) $campusId, $channel));
    }
}
