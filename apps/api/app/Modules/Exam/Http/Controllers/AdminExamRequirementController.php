<?php

namespace App\Modules\Exam\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Exam\Models\ExamRequirement;
use App\Modules\Exam\Services\ExamAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminExamRequirementController extends Controller
{
    public function index(Request $request, ExamAdminService $service): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'in:draft,published,disabled'],
            'category' => ['sometimes', 'string', 'max:32'],
        ]);

        return ApiResponse::success($service->requirements($filters, $this->campusScopeIds($request)));
    }

    public function show(Request $request, ExamRequirement $requirement, ExamAdminService $service): JsonResponse
    {
        $this->assertAccessible($request, $requirement);

        return ApiResponse::success($service->presentRequirement($requirement));
    }

    public function store(Request $request, ExamAdminService $service): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $data = $this->validated($request);
        // 校区管理员创建规则时只能落在自己可管理的校区，避免误建全平台规则。
        $scope = $this->campusScopeIds($request);
        if ($scope !== null) {
            $data['campus_id'] = $scope[0];
        }
        $requirement = $service->storeRequirement($admin, $data);

        return ApiResponse::success($service->presentRequirement($requirement), 201, '考核规则已创建。');
    }

    public function update(Request $request, ExamRequirement $requirement, ExamAdminService $service): JsonResponse
    {
        $this->assertAccessible($request, $requirement);
        $data = $this->validated($request);
        $scope = $this->campusScopeIds($request);
        if ($scope !== null) {
            $data['campus_id'] = $scope[0];
        }
        $requirement = $service->updateRequirement($requirement, $data);

        return ApiResponse::success($service->presentRequirement($requirement), 200, '考核规则已更新。');
    }

    public function destroy(Request $request, ExamRequirement $requirement, ExamAdminService $service): JsonResponse
    {
        $this->assertAccessible($request, $requirement);
        $service->destroyRequirement($requirement);

        return ApiResponse::success(null, 200, '考核规则已删除。');
    }

    public function courseLessons(Request $request, ExamAdminService $service): JsonResponse
    {
        $keyword = (string) $request->query('keyword', '');

        return ApiResponse::success(['items' => $service->courseLessons($keyword)]);
    }

    public function courses(Request $request, ExamAdminService $service): JsonResponse
    {
        $keyword = (string) $request->query('keyword', '');

        return ApiResponse::success(['items' => $service->courses($keyword)]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'category' => ['required', 'string', 'max:32'],
            'campus_id' => ['nullable', 'integer', 'exists:campuses,id'],
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'paper_id' => ['required', 'string', 'size:26'],
            // 课程包与任务端共用：绑定后学习资料强制等于该课程包全部课时。
            'course_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'material_mode' => ['sometimes', 'in:course,custom,mixed'],
            'require_materials' => ['sometimes', 'boolean'],
            'validity_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'status' => ['sometimes', 'in:draft,published,disabled'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'materials' => ['present', 'array'],
            'materials.*.id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'materials.*.type' => ['required', 'in:course_lesson,article'],
            'materials.*.course_lesson_id' => ['nullable', 'integer'],
            'materials.*.title' => ['nullable', 'string', 'max:160'],
            'materials.*.content' => ['nullable', 'string'],
            'materials.*.media_url' => ['nullable', 'string', 'max:500'],
            'materials.*.cover_url' => ['nullable', 'string', 'max:500'],
            'materials.*.duration_seconds' => ['nullable', 'integer', 'min:0'],
            'materials.*.sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);
    }

    /**
     * 当前管理员的校区范围；返回 null 表示全平台管理员。
     *
     * @return array<int, int>|null
     */
    private function campusScopeIds(Request $request): ?array
    {
        $regional = $request->attributes->get('regional_campus_scope_ids');
        if (is_array($regional)) {
            return array_map('intval', $regional);
        }
        $campusId = $request->attributes->get('campus_database_id');
        if ($request->attributes->get('campus_context_strict') === true && is_int($campusId)) {
            return [$campusId];
        }

        return null;
    }

    private function assertAccessible(Request $request, ExamRequirement $requirement): void
    {
        $scope = $this->campusScopeIds($request);
        if ($scope === null) {
            return;
        }
        abort_if(
            $requirement->campus_id === null || ! in_array((int) $requirement->campus_id, $scope, true),
            404,
        );
    }
}
