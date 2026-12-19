<?php

namespace App\Modules\Course\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Course\Models\CourseEnrollment;
use App\Modules\Course\Services\CourseEnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminCourseEnrollmentController extends Controller
{
    /**
     * 后台为现金报名退款：钱包原路退回余额，线上支付提交渠道退款后取消报名。
     */
    public function refund(
        Request $request,
        string $enrollment,
        CourseEnrollmentService $enrollments,
        AuditLogger $audit,
    ): JsonResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:2', 'max:200'],
        ]);
        $reason = trim($data['reason']);

        $model = CourseEnrollment::query()->where('public_id', $enrollment)->with('course')->firstOrFail();

        /** @var AdminUser $admin */
        $admin = $request->user();
        $before = $enrollments->present($model);
        $refunded = $enrollments->refundByAdmin($admin, $model, $reason);
        $after = $enrollments->present($refunded->load('course'));

        if (($before['status'] ?? null) !== ($after['status'] ?? null)) {
            $audit->record($admin, 'course.enrollment_refund', 'course_enrollment', $model->public_id, $before, $after, $reason);
        }

        return ApiResponse::success($after, 200, '课程报名已退款并取消。');
    }
}
