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
     * 用户端读取装修：按请求解析出的学校返回该校已生效的方案，未配置的页面回落到全站。
     */
    public function show(Request $request, PageSchemeService $schemes): JsonResponse
    {
        $campusId = $request->attributes->get('campus_database_id');

        return ApiResponse::success($schemes->resolve($campusId === null ? null : (int) $campusId));
    }
}
