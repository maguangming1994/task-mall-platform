<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Store\Services\StoreAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminStoreAnalyticsController extends Controller
{
    /** 校区门店营业统计：一次返回总览、趋势、排行、待办与门店明细。 */
    public function overview(Request $request, StoreAnalyticsService $service): JsonResponse
    {
        $filters = $request->validate([
            'range' => ['sometimes', 'string', 'in:today,yesterday,7d,30d,custom'],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date', 'after_or_equal:from'],
            'campus_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'page_size' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'sort' => ['sometimes', 'string', 'in:revenue,orders'],
        ]);

        return ApiResponse::success($service->overview($request, $filters));
    }
}
