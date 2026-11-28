<?php

namespace App\Modules\Course\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Course\Models\CourseRoleApplication;
use App\Modules\Course\Services\CourseAdminService;
use App\Modules\Course\Services\CourseApplicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminCourseApplicationController extends Controller
{
    public function __construct(
        private readonly CourseAdminService $courses,
        private readonly CourseApplicationService $applications,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'role' => ['nullable', Rule::in(['tutor', 'class_teacher'])],
            'status' => ['nullable', Rule::in(['pending', 'approved', 'rejected'])],
            'keyword' => ['nullable', 'string', 'max:60'],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return ApiResponse::success($this->courses->applicationList($data));
    }

    public function review(Request $request, CourseRoleApplication $application): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);

        $campusId = $request->attributes->get('campus_database_id');
        if (is_int($campusId) && (int) $application->campus_id !== $campusId) {
            return ApiResponse::error('CAMPUS_SCOPE_DENIED', '当前账号无权审核该学校的申请。', 403);
        }

        /** @var AdminUser $admin */
        $admin = $request->user();

        return ApiResponse::success([
            'application' => $this->applications->present(
                $this->applications->review($admin, $application, $data['decision'], $data['remark'] ?? null),
            ),
        ]);
    }
}
