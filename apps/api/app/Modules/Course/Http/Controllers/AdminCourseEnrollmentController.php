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
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'course_campus' => ['sometimes', 'string', 'max:80'],
            'student_campus' => ['sometimes', 'string', 'max:80'],
            'title' => ['sometimes', 'string', 'max:100'],
            'status' => ['sometimes', 'in:pending_payment,active,learning,completed,cancelled'],
        ]);

        // 报名校区决定可见范围，关联课程只取本条报名对应的归属和上架信息。
        $query = CourseEnrollment::query()
            ->join('courses as c', 'c.id', '=', 'course_enrollments.course_id')
            ->leftJoin('campuses as owner', 'owner.id', '=', 'c.campus_id')
            ->leftJoin('campuses as student', 'student.id', '=', 'course_enrollments.campus_id')
            ->select(['course_enrollments.public_id', 'course_enrollments.progress', 'course_enrollments.status',
                'course_enrollments.source', 'course_enrollments.created_at', 'c.title', 'c.status as course_status',
                'owner.name as course_campus', 'student.name as student_campus']);
        foreach (['course_campus' => 'owner.name', 'student_campus' => 'student.name', 'title' => 'c.title'] as $key => $column) {
            if (isset($filters[$key])) {
                $query->where($column, 'like', '%'.$filters[$key].'%');
            }
        }
        if (isset($filters['status'])) {
            $query->where('course_enrollments.status', $filters['status']);
        }
        $page = $query->latest('course_enrollments.id')->paginate(20);

        return ApiResponse::success([
            'items' => $page->items(),
            'pagination' => ['page' => $page->currentPage(), 'total' => $page->total()],
        ]);
    }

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
