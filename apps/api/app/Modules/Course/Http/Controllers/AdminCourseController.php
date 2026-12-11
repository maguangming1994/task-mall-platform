<?php

namespace App\Modules\Course\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Services\CourseAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminCourseController extends Controller
{
    public function __construct(private readonly CourseAdminService $courses) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['draft', 'pending', 'published', 'rejected', 'suspended', 'archived'])],
            'type' => ['nullable', Rule::in(['video', 'column'])],
            'access_type' => ['nullable', Rule::in(['free', 'paid', 'permission'])],
            'keyword' => ['nullable', 'string', 'max:60'],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return ApiResponse::success($this->courses->list($data));
    }

    public function show(Course $course): JsonResponse
    {
        return ApiResponse::success($this->courses->show($course));
    }

    public function review(Request $request, Course $course): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var AdminUser $admin */
        $admin = $request->user();

        return ApiResponse::success([
            'course' => $this->courses->presentAdminCourse(
                $this->courses->review($admin, $course, $data['decision'], $data['remark'] ?? null),
            ),
        ]);
    }

    public function status(Request $request, Course $course): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['published', 'suspended'])],
        ]);

        return ApiResponse::success([
            'course' => $this->courses->presentAdminCourse($this->courses->changeStatus($course, $data['status'])),
        ]);
    }

    public function access(Request $request, Course $course): JsonResponse
    {
        $data = $request->validate([
            'access_type' => ['required', Rule::in(['free', 'paid', 'permission'])],
            'access_rules' => ['nullable', 'array'],
            'access_rules.*' => ['string', Rule::in(['real_name_verified', 'tutor', 'class_teacher'])],
            'sale_type' => ['nullable', Rule::in(['points', 'cash'])],
            'price_cents' => ['nullable', 'integer', 'min:0'],
            'original_price_cents' => ['nullable', 'integer', 'min:0'],
            'points_price' => ['nullable', 'integer', 'min:0'],
        ]);

        return ApiResponse::success([
            'course' => $this->courses->presentAdminCourse($this->courses->updateAccess($course, $data)),
        ]);
    }
}
