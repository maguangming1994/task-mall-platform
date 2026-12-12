<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Http\Middleware\RequirePlatformAdmin;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Talent\Models\TalentPlatform;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * 达人主营平台字典：入驻申请、达人库筛选与账号绑定都依赖这份配置。
 */
class AdminTalentPlatformController extends Controller
{
    public function index(): JsonResponse
    {
        $items = TalentPlatform::query()->orderBy('sort')->orderBy('id')->get()->map(fn (TalentPlatform $platform) => $this->present($platform));

        return ApiResponse::success(['items' => $items]);
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        if ($denied = $this->platformOnly($request)) {
            return $denied;
        }
        $data = $this->validated($request, null);
        $platform = TalentPlatform::query()->create($data);
        $audit->record($request->user(), 'talent.platform.create', 'talent_platform', (string) $platform->id, null, $data);

        return ApiResponse::success(['platform' => $this->present($platform)], 201);
    }

    public function sort(Request $request, AuditLogger $audit): JsonResponse
    {
        if ($denied = $this->platformOnly($request)) {
            return $denied;
        }
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.id' => ['required', 'integer', 'exists:talent_platforms,id'],
            'items.*.sort' => ['required', 'integer', 'min:0', 'max:1000'],
        ]);

        DB::transaction(function () use ($data): void {
            foreach ($data['items'] as $item) {
                TalentPlatform::query()->whereKey($item['id'])->update(['sort' => $item['sort']]);
            }
        });
        $audit->record($request->user(), 'talent.platform.sort', 'talent_platform', null, null, ['items' => $data['items']], '批量调整达人平台排序。');

        $items = TalentPlatform::query()->orderBy('sort')->orderBy('id')->get()->map(fn (TalentPlatform $platform) => $this->present($platform));

        return ApiResponse::success(['items' => $items]);
    }

    public function update(Request $request, TalentPlatform $platform, AuditLogger $audit): JsonResponse
    {
        if ($denied = $this->platformOnly($request)) {
            return $denied;
        }
        $before = $this->present($platform);
        $data = $this->validated($request, $platform);
        // 平台编码已写入历史申请与达人账号指纹，创建后不允许修改。
        $data['code'] = $platform->code;
        $platform->update($data);
        $audit->record($request->user(), 'talent.platform.update', 'talent_platform', (string) $platform->id, $before, $this->present($platform->fresh()));

        return ApiResponse::success(['platform' => $this->present($platform->fresh())]);
    }

    /**
     * 平台字典是平台级全局配置，校区代理与区域经销商只读。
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
    private function validated(Request $request, ?TalentPlatform $platform): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:24', 'alpha_dash', Rule::unique('talent_platforms', 'code')->ignore($platform?->id)],
            'name' => ['required', 'string', 'max:40'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'enabled' => ['sometimes', 'boolean'],
        ]);
    }

    /** @return array<string, mixed> */
    private function present(TalentPlatform $platform): array
    {
        return [
            'id' => $platform->id,
            'code' => $platform->code,
            'name' => $platform->name,
            'sort' => $platform->sort,
            'enabled' => $platform->enabled,
        ];
    }
}
