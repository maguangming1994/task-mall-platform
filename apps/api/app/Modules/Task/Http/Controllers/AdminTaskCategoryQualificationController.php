<?php

namespace App\Modules\Task\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Operations\Services\ModuleGateService;
use App\Modules\Task\Services\TaskCategoryQualificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminTaskCategoryQualificationController extends Controller
{
    public function index(Request $request, TaskCategoryQualificationService $service, ModuleGateService $modules): JsonResponse
    {
        return ApiResponse::success([
            'module_enabled' => $modules->effectiveForRequest($request, 'module_exam'),
            ...$service->index($this->campusId($request)),
        ]);
    }

    public function options(Request $request, TaskCategoryQualificationService $service): JsonResponse
    {
        $data = $request->validate(['keyword' => ['sometimes', 'nullable', 'string', 'max:100']]);

        return ApiResponse::success($service->options(trim((string) ($data['keyword'] ?? ''))));
    }

    public function save(Request $request, string $category, TaskCategoryQualificationService $service, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'course_id' => ['required', 'string', 'size:26'],
            'paper_id' => ['required', 'string', 'size:26'],
            'validity_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:3650'],
        ]);
        /** @var AdminUser $admin */ $admin = $request->user();
        $item = $service->save($admin, $category, $this->campusId($request), $data['course_id'], $data['paper_id'], $data['validity_days'] ?? null);
        $audit->record($admin, 'task_category.qualification.save', 'exam_requirement', $item['requirement']['id'] ?? null, null, $item, '配置任务分类的课程学习与考试要求。');

        return ApiResponse::success($item, 200, '该分类的接单学习与考试要求已保存。');
    }

    public function destroy(Request $request, string $category, TaskCategoryQualificationService $service, AuditLogger $audit): JsonResponse
    {
        $service->delete($category, $this->campusId($request));
        /** @var AdminUser $admin */ $admin = $request->user();
        $audit->record($admin, 'task_category.qualification.remove', 'exam_requirement', null, null, ['category' => $category], '解除任务分类的课程学习与考试要求。');

        return ApiResponse::success(null, 200, '已解除该分类的课程与考试关联。');
    }

    private function campusId(Request $request): ?int
    {
        $campusId = $request->attributes->get('campus_database_id');

        return is_int($campusId) ? $campusId : null;
    }
}
