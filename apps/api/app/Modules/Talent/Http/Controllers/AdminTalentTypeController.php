<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Http\Middleware\RequirePlatformAdmin;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Talent\Models\TalentType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * 达人类型字典：入驻申请必填「达人类型」，达人库与任务发布也用它筛选。
 */
class AdminTalentTypeController extends Controller
{
    public function index(): JsonResponse
    {
        $items = TalentType::query()->orderBy('sort')->orderBy('id')->get()->map(fn (TalentType $type) => $this->present($type));

        return ApiResponse::success(['items' => $items]);
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        if ($denied = $this->platformOnly($request)) {
            return $denied;
        }
        $data = $this->validated($request, null);
        $type = TalentType::query()->create($data);
        $audit->record($request->user(), 'talent.type.create', 'talent_type', (string) $type->id, null, $data);

        return ApiResponse::success(['type' => $this->present($type)], 201);
    }

    public function sort(Request $request, AuditLogger $audit): JsonResponse
    {
        if ($denied = $this->platformOnly($request)) {
            return $denied;
        }
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.id' => ['required', 'integer', 'exists:talent_types,id'],
            'items.*.sort' => ['required', 'integer', 'min:0', 'max:1000'],
        ]);

        DB::transaction(function () use ($data): void {
            foreach ($data['items'] as $item) {
                TalentType::query()->whereKey($item['id'])->update(['sort' => $item['sort']]);
            }
        });
        $audit->record($request->user(), 'talent.type.sort', 'talent_type', null, null, ['items' => $data['items']], '批量调整达人类型排序。');

        $items = TalentType::query()->orderBy('sort')->orderBy('id')->get()->map(fn (TalentType $type) => $this->present($type));

        return ApiResponse::success(['items' => $items]);
    }

    public function update(Request $request, TalentType $type, AuditLogger $audit): JsonResponse
    {
        if ($denied = $this->platformOnly($request)) {
            return $denied;
        }
        $before = $this->present($type);
        $data = $this->validated($request, $type);
        // 类型编码已写入历史申请，创建后不允许修改。
        $data['code'] = $type->code;
        $type->update($data);
        $audit->record($request->user(), 'talent.type.update', 'talent_type', (string) $type->id, $before, $this->present($type->fresh()));

        return ApiResponse::success(['type' => $this->present($type->fresh())]);
    }

    /**
     * 类型字典是平台级全局配置，校区代理与区域经销商只读。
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
    private function validated(Request $request, ?TalentType $type): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:24', 'alpha_dash', Rule::unique('talent_types', 'code')->ignore($type?->id)],
            'name' => ['required', 'string', 'max:40'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'enabled' => ['sometimes', 'boolean'],
        ]);
    }

    /** @return array<string, mixed> */
    private function present(TalentType $type): array
    {
        return [
            'id' => $type->id,
            'code' => $type->code,
            'name' => $type->name,
            'sort' => $type->sort,
            'enabled' => $type->enabled,
        ];
    }
}
