<?php

namespace App\Modules\Distribution\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Distribution\Services\DistributionAttributionService;
use App\Modules\Distribution\Services\DistributionDistributorService;
use App\Modules\Distribution\Services\DistributionQueryService;
use App\Modules\Operations\Services\ModuleGateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DistributionController extends Controller
{
    public function shareToken(Request $request, DistributionAttributionService $service, ModuleGateService $gates): JsonResponse
    {
        $data = $request->validate([
            'product_type' => ['required', 'in:platform,store'],
            'product_id' => ['required', 'string', 'size:26'],
        ]);

        return ApiResponse::success($service->issue($request->user(), $data['product_type'], $data['product_id'], $gates->campusIdFromRequest($request)), 201);
    }

    public function claim(Request $request, DistributionAttributionService $service, ModuleGateService $gates): JsonResponse
    {
        $data = $request->validate([
            'share_token' => ['required', 'string', 'max:128'],
            'product_id' => ['required', 'string', 'size:26'],
        ]);

        return ApiResponse::success($service->claim($request->user(), $data['share_token'], $data['product_id'], $gates->campusIdFromRequest($request)));
    }

    public function overview(Request $request, DistributionQueryService $service): JsonResponse
    {
        return ApiResponse::success($service->overview($request->user()));
    }

    public function commissions(Request $request, DistributionQueryService $service): JsonResponse
    {
        $filters = $request->validate([
            'level' => ['sometimes', 'nullable', 'in:1,2'],
            'status' => ['sometimes', 'nullable', 'in:settled,partially_reversed,reversed'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'page_size' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        return ApiResponse::success($service->mine($request->user(), $filters));
    }

    public function profile(Request $request, DistributionQueryService $service): JsonResponse
    {
        return ApiResponse::success($service->profile($request->user()));
    }

    public function applications(Request $request, DistributionQueryService $service): JsonResponse
    {
        return ApiResponse::success($service->applications($request->user()));
    }

    public function storeApplication(Request $request, DistributionDistributorService $service): JsonResponse
    {
        $data = $request->validate([
            'real_name' => ['required', 'string', 'max:40'],
            'contact_phone' => ['required', 'string', 'max:24'],
            'message' => ['nullable', 'string', 'max:500'],
            'invite_code' => ['nullable', 'string', 'max:16'],
        ]);
        $application = $service->apply($request->user(), $data);

        return ApiResponse::success([
            'application' => [
                'id' => $application->public_id,
                'status' => $application->status,
                'created_at' => $application->created_at?->toIso8601String(),
            ],
        ], 201, $application->status === 'pending' ? '申请已提交，请等待审核。' : '已成为分销员。');
    }

    public function team(Request $request, DistributionQueryService $service): JsonResponse
    {
        return ApiResponse::success($service->team($request->user()));
    }

    public function levels(Request $request, DistributionQueryService $service): JsonResponse
    {
        return ApiResponse::success($service->profile($request->user())['level']);
    }

    public function invite(Request $request, DistributionQueryService $service): JsonResponse
    {
        return ApiResponse::success($service->invite($request->user()));
    }
}
