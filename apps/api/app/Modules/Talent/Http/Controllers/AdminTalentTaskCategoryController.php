<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Http\Middleware\RequirePlatformAdmin;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Talent\Models\TalentTaskCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminTalentTaskCategoryController extends Controller
{
    public function index(): JsonResponse
    {
        $items = TalentTaskCategory::query()->orderBy('sort')->orderBy('id')->get()->map(fn (TalentTaskCategory $category) => $this->present($category));

        return ApiResponse::success(['items' => $items]);
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        if ($denied = $this->platformOnly($request)) {
            return $denied;
        }
        $data = $this->validated($request, null);
        $category = TalentTaskCategory::query()->create($data);
        $audit->record($request->user(), 'talent.task_category.create', 'talent_task_category', (string) $category->id, null, $data);

        return ApiResponse::success(['category' => $this->present($category)], 201);
    }

    public function sort(Request $request, AuditLogger $audit): JsonResponse
    {
        if ($denied = $this->platformOnly($request)) {
            return $denied;
        }
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.id' => ['required', 'integer', 'exists:talent_task_categories,id'],
            'items.*.sort' => ['required', 'integer', 'min:0', 'max:1000'],
        ]);

        DB::transaction(function () use ($data): void {
            foreach ($data['items'] as $item) {
                TalentTaskCategory::query()->whereKey($item['id'])->update(['sort' => $item['sort']]);
            }
        });
        $audit->record($request->user(), 'talent.task_category.sort', 'talent_task_category', null, null, ['items' => $data['items']], '批量调整达人任务类目排序。');

        $items = TalentTaskCategory::query()->orderBy('sort')->orderBy('id')->get()->map(fn (TalentTaskCategory $category) => $this->present($category));

        return ApiResponse::success(['items' => $items]);
    }

    public function update(Request $request, TalentTaskCategory $category, AuditLogger $audit): JsonResponse
    {
        if ($denied = $this->platformOnly($request)) {
            return $denied;
        }
        $before = $this->present($category);
        $data = $this->validated($request, $category);
        // 类目编码被任务内容引用，创建后不允许修改。
        $data['code'] = $category->code;
        $category->update($data);
        $audit->record($request->user(), 'talent.task_category.update', 'talent_task_category', (string) $category->id, $before, $this->present($category->fresh()));

        return ApiResponse::success(['category' => $this->present($category->fresh())]);
    }

    /**
     * 达人任务类目是平台级全局配置（任务大厅筛选口径），校区代理与区域经销商只读。
     */
    private function platformOnly(Request $request): ?JsonResponse
    {
        $admin = $request->user();
        if ($admin instanceof AdminUser && RequirePlatformAdmin::isCampusAgent($admin)) {
            return ApiResponse::error('PLATFORM_ADMIN_REQUIRED', '该操作仅平台管理员可执行，校园代理和省市区经销商仅可查看。', 403);
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?TalentTaskCategory $category): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:24', 'alpha_dash', Rule::unique('talent_task_categories', 'code')->ignore($category?->id)],
            'name' => ['required', 'string', 'max:40'],
            'color' => ['sometimes', 'nullable', 'string', 'max:16'],
            'description' => ['sometimes', 'nullable', 'string', 'max:200'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'enabled' => ['sometimes', 'boolean'],
        ]);
    }

    /** @return array<string, mixed> */
    private function present(TalentTaskCategory $category): array
    {
        return [
            'id' => $category->id,
            'code' => $category->code,
            'name' => $category->name,
            'color' => $category->color,
            'description' => $category->description,
            'sort' => $category->sort,
            'enabled' => $category->enabled,
        ];
    }
}
