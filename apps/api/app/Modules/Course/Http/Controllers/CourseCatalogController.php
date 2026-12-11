<?php

namespace App\Modules\Course\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Course\Services\CoursePackageCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourseCatalogController extends Controller
{
    public function __construct(private readonly CoursePackageCatalogService $catalog) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category_id' => ['nullable', 'string', 'max:40'],
        ]);

        $campusId = $request->attributes->get('campus_database_id');

        return ApiResponse::success($this->catalog->catalog(
            is_int($campusId) ? $campusId : null,
            $request->user(),
            $data['category_id'] ?? null,
        ));
    }
}
