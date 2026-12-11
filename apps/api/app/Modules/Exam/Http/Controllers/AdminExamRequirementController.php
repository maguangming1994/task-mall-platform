<?php

namespace App\Modules\Exam\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Exam\Models\ExamRequirement;
use App\Modules\Exam\Services\ExamAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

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
        $data = $this->applyCampusScope($request, $this->validated($request));
        $requirement = $service->storeRequirement($admin, $data);

        return ApiResponse::success($service->presentRequirement($requirement), 201, '考核规则已创建。');
    }

    public function update(Request $request, ExamRequirement $requirement, ExamAdminService $service): JsonResponse
    {
        $this->assertAccessible($request, $requirement);
        $data = $this->applyCampusScope($request, $this->validated($request));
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
     * 按管理员权限范围收敛规则的归属校区：
     * - 平台管理员：原样保留（campus_id 为空表示全平台规则）。
     * - 区域管理员：未指定校区时保留为空，即覆盖本区域的区域级规则，不再被强制绑定到第一所学校。
     * - 单校区管理员：未指定校区时仍落到自己可管理的校区；显式指定的校区必须在权限范围内。
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function applyCampusScope(Request $request, array $data): array
    {
        $scope = $this->campusScopeIds($request);
        if ($scope === null) {
            return $data;
        }

        $requested = isset($data['campus_id']) ? (int) $data['campus_id'] : null;
        if ($requested !== null) {
            if (! in_array($requested, $scope, true)) {
                throw ValidationException::withMessages(['campus_id' => ['只能选择自己管理范围内的学校。']]);
            }

            return $data;
        }

        if (! $this->isRegionScoped($request)) {
            $data['campus_id'] = $scope[0];
        }

        return $data;
    }

    /** 区域管理员（省市区经销商）拥有多所学校范围，可以维护区域级规则。 */
    private function isRegionScoped(Request $request): bool
    {
        return is_array($request->attributes->get('regional_campus_scope_ids'));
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
