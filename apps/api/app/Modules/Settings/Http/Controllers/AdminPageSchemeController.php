<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Campus\Models\Campus;
use App\Modules\Settings\Exceptions\SettingException;
use App\Modules\Settings\Services\PageSchemeService;
use App\Modules\Settings\Services\PageTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminPageSchemeController extends Controller
{
    public function __construct(private readonly PageSchemeService $schemes) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success($this->visibleOverview($request));
    }

    private function visibleOverview(Request $request, ?array $overview = null): array
    {
        $overview ??= $this->schemes->overview();
        if (! $this->isCampusScoped($request)) {
            return $overview;
        }

        $allowed = $this->allowedCampusIds($request);
        $selected = $request->attributes->get('campus_database_id');
        $overview['selected_campus_id'] = in_array($selected, $allowed, true) ? $selected : null;
        $overview['schemes'] = array_values(array_filter(
            $overview['schemes'],
            fn (array $scheme): bool => isset($scheme['campus_id'])
                && in_array((int) $scheme['campus_id'], $allowed, true),
        ));
        $overview['pages'] = array_intersect_key(
            $overview['pages'],
            array_flip(array_map('strval', $allowed)),
        );

        return $overview;
    }

    /** 装修模板库：平台预置模板，可按页面类型筛选后套用为学校自己的方案。 */
    public function templates(PageTemplateService $templates): JsonResponse
    {
        return ApiResponse::success($templates->overview());
    }

    /** 保存模板编辑：只更新模板库内容，不影响已经套用的页面方案。 */
    public function updateTemplate(Request $request, string $template, PageTemplateService $templates, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:40'],
            'description' => ['sometimes', 'nullable', 'string', 'max:200'],
            'tags' => ['sometimes', 'array', 'max:6'],
            'tags.*' => ['string', 'max:20'],
            'accent' => ['sometimes', 'nullable', 'string', 'max:20'],
            'page' => ['required', 'array'],
            'page.sections' => ['required', 'array'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:200'],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $updated = $templates->update($template, [
            'name' => $data['name'],
            'description' => (string) ($data['description'] ?? ''),
            'tags' => array_values((array) ($data['tags'] ?? [])),
            'accent' => (string) ($data['accent'] ?? ''),
            'page' => (array) $data['page'],
        ], $admin, trim((string) ($data['reason'] ?? '')));
        $audit->record($admin, 'page_template.update', 'system_setting', PageTemplateService::SETTING_KEY, null, [
            'template' => $template,
            'name' => $updated['name'],
        ], '保存装修模板。');

        return ApiResponse::success(['template' => $updated], 200, '模板已保存。');
    }

    public function applyTemplate(Request $request, string $template, PageTemplateService $templates, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'min:1', 'max:40'],
            'campus_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('campuses', 'id')->where(fn ($query) => $query->where('status', 'active')),
            ],
        ]);
        $source = $templates->find($template);
        if ($source === null) {
            throw new SettingException('DECORATION_TEMPLATE_NOT_FOUND', '装修模板不存在或已下架。', 404);
        }
        /** @var AdminUser $admin */
        $admin = $request->user();
        $name = trim((string) ($data['name'] ?? '')) ?: (string) $source['name'];
        $campusId = isset($data['campus_id']) && $data['campus_id'] !== null ? (int) $data['campus_id'] : null;
        if ($this->isCampusScoped($request)) {
            $campusId = $this->scopedCampusId($request, $campusId);
        }
        $scheme = $this->schemes->createWithPage(
            mb_substr($name, 0, 40),
            (string) $source['page_key'],
            $campusId,
            (array) $source['page'],
            $admin,
        );
        $audit->record($admin, 'page_scheme.create_from_template', 'system_setting', PageSchemeService::SETTING_KEY, null, [
            'template' => $template,
            'scheme' => $scheme,
        ], '从装修模板创建页面方案。');

        return ApiResponse::success([
            'scheme' => $scheme,
            'overview' => $this->visibleOverview($request),
        ], 201, '模板已套用为页面方案。');
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:40'],
            'page_key' => ['required', Rule::in(PageSchemeService::SCHEME_PAGE_KEYS)],
            'campus_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('campuses', 'id')->where(fn ($query) => $query->where('status', 'active')),
            ],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $campusId = isset($data['campus_id']) && $data['campus_id'] !== null ? (int) $data['campus_id'] : null;
        if ($this->isCampusScoped($request)) {
            $campusId = $this->scopedCampusId($request, $campusId);
        }
        $scheme = $this->schemes->create(trim($data['name']), $data['page_key'], $campusId, $admin);
        $audit->record($admin, 'page_scheme.create', 'system_setting', PageSchemeService::SETTING_KEY, null, $scheme, '新建页面方案。');

        return ApiResponse::success([
            'scheme' => $scheme,
            'overview' => $this->visibleOverview($request),
        ], 201, '页面方案已创建。');
    }

    public function update(Request $request, string $scheme, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:40'],
            'page' => ['required', 'array'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:200'],
        ]);
        $this->assertSchemeAccess($request, $scheme);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $saved = $this->schemes->update($scheme, trim($data['name']), $data['page'], $admin);
        $audit->record(
            $admin,
            'page_scheme.update',
            'system_setting',
            PageSchemeService::SETTING_KEY,
            null,
            $saved,
            $data['reason'] ?? '保存页面方案。',
        );

        return ApiResponse::success([
            'scheme' => $saved,
            'overview' => $this->visibleOverview($request),
        ], 200, '页面方案已保存。');
    }

    public function duplicate(Request $request, string $scheme, AuditLogger $audit): JsonResponse
    {
        $this->assertSchemeAccess($request, $scheme);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $copy = $this->schemes->duplicate($scheme, $admin);
        $audit->record($admin, 'page_scheme.duplicate', 'system_setting', PageSchemeService::SETTING_KEY, null, $copy, '复制页面方案。');

        return ApiResponse::success([
            'scheme' => $copy,
            'overview' => $this->visibleOverview($request),
        ], 201, '页面方案已复制。');
    }

    public function channel(Request $request, string $scheme, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(PageSchemeService::CHANNELS)],
            'enabled' => ['required', 'boolean'],
        ]);
        $this->assertSchemeAccess($request, $scheme);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $overview = $this->schemes->setChannel($scheme, $data['channel'], (bool) $data['enabled'], $admin);
        $audit->record(
            $admin,
            'page_scheme.channel',
            'system_setting',
            PageSchemeService::SETTING_KEY,
            null,
            ['scheme_id' => $scheme, 'channel' => $data['channel'], 'enabled' => (bool) $data['enabled']],
            (bool) $data['enabled'] ? '启用页面方案渠道。' : '停用页面方案渠道。',
        );

        return ApiResponse::success($this->visibleOverview($request, $overview), 200, (bool) $data['enabled'] ? '方案已生效。' : '方案已停用。');
    }

    public function destroy(Request $request, string $scheme, AuditLogger $audit): JsonResponse
    {
        $this->assertSchemeAccess($request, $scheme);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $this->schemes->remove($scheme, $admin);
        $audit->record($admin, 'page_scheme.delete', 'system_setting', PageSchemeService::SETTING_KEY, ['id' => $scheme], null, '删除页面方案。');

        return ApiResponse::success(['id' => $scheme], 200, '页面方案已删除。');
    }

    /**
     * 装修中心（页面方案 / 小票模板）的“所属区域”下拉，返回数据库自增 ID 与校区名称。
     * 全校 2000+ 所，支持关键字模糊搜索，默认返回前 500 条兼容原有调用方。
     */
    public function campuses(Request $request): JsonResponse
    {
        $data = $request->validate([
            'keyword' => ['sometimes', 'nullable', 'string', 'max:50'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:500'],
        ]);
        $keyword = trim((string) ($data['keyword'] ?? ''));
        $limit = (int) ($data['limit'] ?? 500);

        $query = Campus::query()->where('status', 'active');
        if ($this->isCampusScoped($request)) {
            $query->whereIn('id', $this->allowedCampusIds($request));
        }
        $items = $query
            ->when($keyword !== '', fn ($query) => $query->where(
                fn ($inner) => $inner
                    ->where('name', 'like', '%'.$keyword.'%')
                    ->orWhere('code', 'like', '%'.$keyword.'%')
                    ->orWhere('official_school_code', 'like', '%'.$keyword.'%'),
            ))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name'])
            ->map(fn (Campus $campus): array => ['id' => (int) $campus->id, 'name' => (string) $campus->name])
            ->values()
            ->all();

        return ApiResponse::success(['items' => $items]);
    }

    /**
     * 校园代理仅能装修本校页面；具备系统设置权限的平台账号不受校区限制。
     */
    private function isCampusScoped(Request $request): bool
    {
        $admin = $request->user();
        if (! $admin instanceof AdminUser) {
            return true;
        }
        if ($admin->hasPermission('settings.manage')) {
            return false;
        }

        return $admin->hasPermission('campus.decoration_manage');
    }

    /** @return array<int, int> */
    private function allowedCampusIds(Request $request): array
    {
        $admin = $request->user();
        if (! $admin instanceof AdminUser) {
            return [];
        }

        return $admin->campuses()->pluck('campuses.id')->map(fn ($id) => (int) $id)->values()->all();
    }

    private function scopedCampusId(Request $request, ?int $requested): int
    {
        $allowed = $this->allowedCampusIds($request);
        $campusId = $requested ?? $this->primaryCampusId($request) ?? ($allowed[0] ?? null);
        if ($campusId === null || ! in_array($campusId, $allowed, true)) {
            throw new SettingException('DECORATION_CAMPUS_FORBIDDEN', '只能装修本校页面，无权选择其他学校。', 403);
        }

        return $campusId;
    }

    private function primaryCampusId(Request $request): ?int
    {
        $admin = $request->user();
        if (! $admin instanceof AdminUser) {
            return null;
        }
        $primary = $admin->campuses()->wherePivot('is_primary', true)->value('campuses.id');

        return $primary === null ? null : (int) $primary;
    }

    private function assertSchemeAccess(Request $request, string $schemeId): void
    {
        if (! $this->isCampusScoped($request)) {
            return;
        }
        $scheme = $this->schemes->find($schemeId);
        $allowed = $this->allowedCampusIds($request);
        if ($scheme === null
            || ($scheme['campus_id'] ?? null) === null
            || ! in_array((int) $scheme['campus_id'], $allowed, true)) {
            throw new SettingException('DECORATION_SCHEME_FORBIDDEN', '无权操作其他学校的页面方案。', 403);
        }
    }
}
