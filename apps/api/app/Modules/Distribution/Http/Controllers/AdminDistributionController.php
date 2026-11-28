<?php

namespace App\Modules\Distribution\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Http\Middleware\RequirePlatformAdmin;
use App\Modules\Campus\Models\Campus;
use App\Modules\Distribution\Models\DistributionCommission;
use App\Modules\Distribution\Services\DistributionQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminDistributionController extends Controller
{
    public function index(Request $request, DistributionQueryService $service): JsonResponse
    {
        $filters = $request->validate([
            'level' => ['sometimes', 'nullable', 'in:1,2'],
            'status' => ['sometimes', 'nullable', 'in:settled,partially_reversed,reversed'],
            'product_type' => ['sometimes', 'nullable', 'in:platform,store'],
            'order_no' => ['sometimes', 'nullable', 'string', 'max:64'],
            'beneficiary' => ['sometimes', 'nullable', 'string', 'max:80'],
            'campus_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'unrecovered' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'page_size' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $campusId = $this->campusId($request, $filters['campus_id'] ?? null);

        return ApiResponse::success($service->adminList($filters, $campusId));
    }

    public function show(Request $request, DistributionCommission $commission, DistributionQueryService $service): JsonResponse
    {
        $campusId = $this->campusId($request, null);
        if ($campusId !== null) {
            abort_unless((int) $commission->order()->withoutGlobalScope('campus_context')->value('campus_id') === $campusId, 404);
        }

        return ApiResponse::success($service->detail($commission));
    }

    private function campusId(Request $request, ?string $requestedCampus): ?int
    {
        $contextCampus = $request->attributes->get('campus_database_id');
        if (is_int($contextCampus) && RequirePlatformAdmin::isCampusAgent($request->user())) {
            return $contextCampus;
        }
        if ($requestedCampus) {
            return Campus::query()->where('public_id', $requestedCampus)->value('id');
        }

        return null;
    }
}
