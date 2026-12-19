<?php

namespace App\Modules\Course\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Course\Models\CoursePackageEnrollment;
use App\Modules\Course\Services\CoursePackageEnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminCoursePackageEnrollmentController extends Controller
{
    /**
     * 后台为现金课程包报名退款：钱包原路退回余额，线上支付提交渠道退款后取消报名。
     */
    public function refund(
        Request $request,
        string $enrollment,
        CoursePackageEnrollmentService $enrollments,
        AuditLogger $audit,
    ): JsonResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:2', 'max:200'],
        ]);
        $reason = trim($data['reason']);

        // 与后台报名列表保持一致：列表跨校区展示，退款也按报名本身定位。
        $model = CoursePackageEnrollment::query()
            ->withoutGlobalScope('campus_context')
            ->where('public_id', $enrollment)
            ->firstOrFail();

        /** @var AdminUser $admin */
        $admin = $request->user();
        $before = $enrollments->present($model);
        $refunded = $enrollments->refundByAdmin($admin, $model, $reason);
        $after = $enrollments->present($refunded);

        if (($before['status'] ?? null) !== ($after['status'] ?? null)) {
            $audit->record($admin, 'course.package_enrollment_refund', 'course_package_enrollment', $model->public_id, $before, $after, $reason);
        }

        return ApiResponse::success($after, 200, '课程包报名已退款并取消。');
    }
}
