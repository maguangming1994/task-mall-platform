<?php

namespace App\Modules\Course\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Course\Models\CoursePackage;
use App\Modules\Course\Services\CoursePackageAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminCoursePackageController extends Controller
{
    public function __construct(private readonly CoursePackageAdminService $packages) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['draft', 'published', 'suspended'])],
            'access_type' => ['nullable', Rule::in(['free', 'paid', 'permission'])],
            'keyword' => ['nullable', 'string', 'max:60'],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return ApiResponse::success($this->packages->list($data));
    }

    public function show(CoursePackage $package): JsonResponse
    {
        return ApiResponse::success($this->packages->show($package));
    }

    public function enrollments(Request $request, CoursePackage $package): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['active', 'pending_payment', 'cancelled'])],
            'keyword' => ['nullable', 'string', 'max:60'],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return ApiResponse::success($this->packages->enrollments($package, $data));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules());

        return ApiResponse::success(['package' => $this->packages->presentAdmin($this->packages->store($data), true)], 201);
    }

    public function update(Request $request, CoursePackage $package): JsonResponse
    {
        $data = $request->validate($this->rules(true));

        return ApiResponse::success([
            'package' => $this->packages->presentAdmin($this->packages->update($package, $data), true),
        ]);
    }

    public function access(Request $request, CoursePackage $package): JsonResponse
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
            'package' => $this->packages->presentAdmin($this->packages->updateAccess($package, $data), true),
        ]);
    }

    public function status(Request $request, CoursePackage $package): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['published', 'suspended'])],
        ]);

        return ApiResponse::success([
            'package' => $this->packages->presentAdmin($this->packages->changeStatus($package, $data['status']), true),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(bool $partial = false): array
    {
        return [
            'title' => [$partial ? 'sometimes' : 'required', 'string', 'max:120'],
            'subtitle' => ['nullable', 'string', 'max:200'],
            'cover' => ['nullable', 'string', 'max:500'],
            'intro' => ['nullable', 'string', 'max:20000'],
            'category_id' => ['nullable', 'string', 'max:40'],
            'visible_scope' => ['nullable', Rule::in(['campus', 'all'])],
            'access_type' => [$partial ? 'sometimes' : 'required', Rule::in(['free', 'paid', 'permission'])],
            'access_rules' => ['nullable', 'array'],
            'access_rules.*' => ['string', Rule::in(['real_name_verified', 'tutor', 'class_teacher'])],
            'sale_type' => ['nullable', Rule::in(['points', 'cash'])],
            'price_cents' => ['nullable', 'integer', 'min:0'],
            'original_price_cents' => ['nullable', 'integer', 'min:0'],
            'points_price' => ['nullable', 'integer', 'min:0'],
            'course_ids' => [$partial ? 'sometimes' : 'required', 'array', 'min:1'],
            'course_ids.*' => ['string', 'max:40'],
        ];
    }
}
