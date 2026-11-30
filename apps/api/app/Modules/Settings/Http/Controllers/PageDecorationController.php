<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Settings\Exceptions\SettingException;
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

    /**
     * 用户端按方案 ID 读取单个装修页面，供小程序通用 DIY 页面（pages/decoration/index?id=...）渲染。
     */
    public function scheme(Request $request, string $scheme, PageSchemeService $schemes): JsonResponse
    {
        $page = $schemes->page($scheme);
        if ($page === null) {
            throw new SettingException('DECORATION_SCHEME_NOT_FOUND', '页面不存在或已被删除。', 404);
        }

        // 学校专属方案只允许本校访问，避免通过 ID 读取其他学校的装修内容；全站方案不受限制。
        $campusId = $page['campus_id'] ?? null;
        $requestCampusId = $request->attributes->get('campus_database_id');
        if ($campusId !== null && $requestCampusId !== null && (int) $campusId !== (int) $requestCampusId) {
            throw new SettingException('DECORATION_SCHEME_NOT_FOUND', '页面不存在或已被删除。', 404);
        }
        unset($page['campus_id']);

        return ApiResponse::success($page);
    }
}
