<?php

namespace App\Modules\Course\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Course\Services\CoursePackageCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CoursePackageController extends Controller
{
    public function __construct(private readonly CoursePackageCatalogService $catalog) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
            'access_type' => ['nullable', Rule::in(['free', 'paid', 'permission'])],
            'sale_type' => ['nullable', Rule::in(['free', 'points', 'cash'])],
            'category_id' => ['nullable', 'string', 'max:40'],
            'keyword' => ['nullable', 'string', 'max:60'],
            'sort' => ['nullable', Rule::in(['latest', 'hot', 'price_asc'])],
        ]);

        return ApiResponse::success($this->catalog->paginate($data, $this->campusId($request), $request->user()));
    }

    public function show(Request $request, string $package): JsonResponse
    {
        return ApiResponse::success($this->catalog->findVisible(
            $package,
            $this->campusId($request),
            $request->user()?->id,
        ));
    }

    private function campusId(Request $request): ?int
    {
        $campusId = $request->attributes->get('campus_database_id');

        return is_int($campusId) ? $campusId : null;
    }
}
