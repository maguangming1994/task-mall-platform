<?php

namespace App\Modules\Course\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Course\Models\CourseCategory;
use App\Modules\Course\Services\CourseAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminCourseCategoryController extends Controller
{
    public function __construct(private readonly CourseAdminService $courses) {}

    public function index(): JsonResponse
    {
        return ApiResponse::success(['items' => $this->courses->categories()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $category = $this->courses->storeCategory($data);

        return ApiResponse::success([
            'category' => [
                'id' => $category->public_id,
                'name' => $category->name,
                'sort_order' => $category->sort_order,
                'status' => $category->status,
                'course_count' => 0,
            ],
        ], 201);
    }

    public function update(Request $request, CourseCategory $category): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:40'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
            'status' => ['sometimes', Rule::in(['active', 'disabled'])],
        ]);

        $category = $this->courses->updateCategory($category, $data);

        return ApiResponse::success([
            'category' => [
                'id' => $category->public_id,
                'name' => $category->name,
                'sort_order' => $category->sort_order,
                'status' => $category->status,
            ],
        ]);
    }

    public function destroy(CourseCategory $category): JsonResponse
    {
        $this->courses->destroyCategory($category);

        return ApiResponse::success(['deleted' => true]);
    }
}
