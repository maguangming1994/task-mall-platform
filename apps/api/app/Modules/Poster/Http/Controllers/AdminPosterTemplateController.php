<?php

namespace App\Modules\Poster\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\Campus\Models\RegionAssignment;
use App\Modules\Poster\Models\PosterTemplate;
use App\Modules\Poster\Services\PosterTemplateService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminPosterTemplateController extends Controller
{
    private const OWNERSHIP_FIELDS = [
        'campus_id',
        'region_level',
        'region_province',
        'region_city',
        'region_district',
    ];

    // 系统内置占位符，自定义参数不可占用，避免替换结果被覆盖
    private const RESERVED_PARAM_KEYS = [
        'campus_name',
        'campus_short',
        'label',
        'title',
        'content',
        'store',
        'year',
        'date',
    ];

    public function __construct(private readonly PosterTemplateService $service) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:64'],
            'is_active' => ['nullable', Rule::in(['0', '1'])],
            'scope_type' => ['nullable', Rule::in(['global', 'campus', 'region'])],
            'campus_id' => ['nullable', 'integer', 'min:1'],
        ]);

        /** @var AdminUser $admin */
        $admin = $request->user();
        $query = PosterTemplate::query()->with('campus:id,name');
        $this->constrainToActor($query, $admin);
        if (! empty($data['code'])) {
            $query->where('code', $data['code']);
        }
        if (isset($data['is_active'])) {
            $query->where('is_active', (bool) $data['is_active']);
        }
        if (! empty($data['scope_type'])) {
            $this->filterScopeType($query, $data['scope_type']);
        }
        if (isset($data['campus_id'])) {
            $query->where('campus_id', (int) $data['campus_id']);
        }

        $items = $query->orderBy('code')->orderByDesc('priority')->orderBy('id')
            ->get()
            ->map(fn (PosterTemplate $template) => $this->serializeAdmin($template));

        return ApiResponse::success(['items' => $items]);
    }

    public function scopeOptions(Request $request): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $scope = $admin->roleScope();
        $campuses = collect();
        $regions = collect();

        if ($scope === Role::SCOPE_GLOBAL) {
            $campuses = Campus::query()->where('status', 'active')
                ->orderBy('province')->orderBy('city')->orderBy('name')
                ->get(['id', 'name', 'province', 'city', 'district']);
            $regions = $this->regionsFromCampuses($campuses);
        } elseif ($scope === Role::SCOPE_CAMPUS) {
            $campuses = $admin->campuses()
                ->orderByDesc('admin_user_campus.is_primary')->orderBy('campuses.name')
                ->get(['campuses.id', 'campuses.name', 'campuses.province', 'campuses.city', 'campuses.district']);
        } else {
            $regions = $admin->regionAssignments()
                ->orderByRaw("case level when 'district' then 0 when 'city' then 1 else 2 end")
                ->orderBy('province')->orderBy('city')->orderBy('district')
                ->get()
                ->map(fn (RegionAssignment $assignment) => $this->regionOption(
                    $assignment->level,
                    $assignment->province,
                    $assignment->city,
                    $assignment->district,
                ))->values();
        }

        return ApiResponse::success([
            'scope' => $scope,
            'campuses' => $campuses->map(fn (Campus $campus) => [
                'id' => (int) $campus->id,
                'name' => $campus->name,
                'province' => $campus->province,
                'city' => $campus->city,
                'district' => $campus->district,
            ])->values(),
            'regions' => $regions->values(),
        ]);
    }

    public function show(Request $request, PosterTemplate $posterTemplate): JsonResponse
    {
        $this->guardAccess($request->user(), $posterTemplate);

        return ApiResponse::success(['template' => $this->serializeAdmin($posterTemplate)]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $data = $request->validate($this->rules());
        $data = $this->normalizeScope($data, $admin);
        $data['created_by_admin_id'] = $admin->id;
        $data['updated_by_admin_id'] = $admin->id;
        $data['public_id'] = (string) Str::ulid();

        $this->assertDateRuleValid($data['date_rule'] ?? null);
        $this->normalizeBackgroundValue($data);
        $this->normalizeCustomParams($data);
        $this->resolveDefaultFlag($data);

        $template = DB::transaction(function () use ($data): PosterTemplate {
            if (! empty($data['is_default'])) {
                $this->sameScopeQuery($data['code'], $data)->update(['is_default' => false]);
            }

            return PosterTemplate::query()->create($data);
        });

        $this->service->forgetResolved($template->code);

        return ApiResponse::success(['template' => $this->serializeAdmin($template)], 201);
    }

    public function update(Request $request, PosterTemplate $posterTemplate): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $this->guardAccess($admin, $posterTemplate);
        $originalCode = $posterTemplate->code;

        $data = $request->validate($this->rules(true));
        $data = $this->normalizeScope($data, $admin, $posterTemplate);
        $data['updated_by_admin_id'] = $admin->id;

        $this->assertDateRuleValid($data['date_rule'] ?? $posterTemplate->date_rule);
        $this->normalizeBackgroundValue($data);
        $this->normalizeCustomParams($data);

        DB::transaction(function () use ($data, $posterTemplate): void {
            $effectiveDefault = (bool) ($data['is_default'] ?? $posterTemplate->is_default);
            if ($effectiveDefault) {
                $this->sameScopeQuery($data['code'] ?? $posterTemplate->code, $data)
                    ->whereKeyNot($posterTemplate->id)
                    ->update(['is_default' => false]);
            }
            $posterTemplate->update($data);
        });

        foreach (array_unique([$originalCode, $posterTemplate->code]) as $code) {
            $this->service->forgetResolved($code);
        }

        return ApiResponse::success(['template' => $this->serializeAdmin($posterTemplate->fresh())]);
    }

    public function destroy(Request $request, PosterTemplate $posterTemplate): JsonResponse
    {
        $this->guardAccess($request->user(), $posterTemplate);
        $code = $posterTemplate->code;
        $wasDefault = (bool) $posterTemplate->is_default;

        DB::transaction(function () use ($posterTemplate, $code, $wasDefault): void {
            $posterTemplate->delete();
            if ($wasDefault) {
                $nextDefault = $this->sameScopeQuery($code, $posterTemplate)
                    ->where('is_active', true)
                    ->orderByDesc('priority')
                    ->orderBy('id')
                    ->first();
                $nextDefault?->update(['is_default' => true]);
            }
        });

        $this->service->forgetResolved($code);

        return ApiResponse::success(['deleted' => true]);
    }

    private function rules(bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'code' => [$required, 'string', 'max:64', Rule::in([
                PosterTemplate::CODE_COMMUNITY_POST,
                PosterTemplate::CODE_MATERIAL_SHARE,
            ])],
            'scope_type' => ['sometimes', Rule::in(['global', 'campus', 'region'])],
            'campus_id' => ['nullable', 'integer', 'min:1', Rule::exists('campuses', 'id')],
            'region_level' => ['nullable', Rule::in(['province', 'city', 'district'])],
            'region_province' => ['nullable', 'string', 'max:60'],
            'region_city' => ['nullable', 'string', 'max:60'],
            'region_district' => ['nullable', 'string', 'max:60'],
            'name' => [$required, 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'canvas_width' => ['nullable', 'integer', 'min:100', 'max:1000'],
            'canvas_height' => ['nullable', 'integer', 'min:100', 'max:1500'],
            'background_type' => [$required, Rule::in([
                PosterTemplate::BACKGROUND_GRADIENT,
                PosterTemplate::BACKGROUND_IMAGE,
                PosterTemplate::BACKGROUND_SOLID,
            ])],
            'background_value' => ['nullable', 'array'],
            'banner_config' => ['nullable', 'array'],
            'body_config' => ['nullable', 'array'],
            'qrcode_config' => ['nullable', 'array'],
            'custom_params' => ['nullable', 'array'],
            'date_rule' => ['nullable', 'array'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function normalizeScope(array $data, AdminUser $admin, ?PosterTemplate $existing = null): array
    {
        $ownershipProvided = array_key_exists('scope_type', $data);
        foreach (self::OWNERSHIP_FIELDS as $field) {
            $ownershipProvided = $ownershipProvided || array_key_exists($field, $data);
        }
        $requestedType = $data['scope_type'] ?? null;
        unset($data['scope_type']);

        if ($existing !== null && ! $ownershipProvided) {
            foreach (self::OWNERSHIP_FIELDS as $field) {
                $data[$field] = $existing->{$field};
            }

            return $data;
        }

        $type = $requestedType
            ?? $existing?->scopeType()
            ?? ($admin->isScopedAdmin() ? $admin->roleScope() : 'global');
        if ($admin->isScopedAdmin() && $admin->roleScope() !== $type) {
            throw ValidationException::withMessages(['scope_type' => ['代理只能配置自己角色范围内的海报模板，且不能修改归属层级。']]);
        }

        if ($type === Role::SCOPE_CAMPUS) {
            $campusId = isset($data['campus_id']) ? (int) $data['campus_id'] : null;
            $allowedIds = $admin->isScopedAdmin() ? $this->actorCampusIds($admin) : [];
            if ($campusId === null && count($allowedIds) === 1) {
                $campusId = $allowedIds[0];
            }
            if ($campusId === null) {
                throw ValidationException::withMessages(['campus_id' => ['学校模板必须选择所属学校。']]);
            }
            if ($admin->isScopedAdmin() && ! in_array($campusId, $allowedIds, true)) {
                throw ValidationException::withMessages(['campus_id' => ['无权配置其他学校的海报模板。']]);
            }
            $data['campus_id'] = $campusId;
            $data['region_level'] = null;
            $data['region_province'] = null;
            $data['region_city'] = null;
            $data['region_district'] = null;

            return $data;
        }

        if ($type === Role::SCOPE_REGION) {
            $assignments = $admin->isScopedAdmin() ? $admin->regionAssignments()->get() : collect();
            if (! isset($data['region_level']) && $assignments->count() === 1) {
                $assignment = $assignments->first();
                $data['region_level'] = $assignment->level;
                $data['region_province'] = $assignment->province;
                $data['region_city'] = $assignment->city;
                $data['region_district'] = $assignment->district;
            }
            $level = $data['region_level'] ?? null;
            $province = trim((string) ($data['region_province'] ?? ''));
            $city = $level === 'province' ? null : trim((string) ($data['region_city'] ?? ''));
            $district = $level === 'district' ? trim((string) ($data['region_district'] ?? '')) : null;
            if ($level === null || $province === '' || (in_array($level, ['city', 'district'], true) && ! $city) || ($level === 'district' && ! $district)) {
                throw ValidationException::withMessages(['region_level' => ['区域模板必须完整选择省、市、区县层级。']]);
            }
            if ($admin->isScopedAdmin() && ! $assignments->contains(fn (RegionAssignment $assignment): bool => $assignment->level === $level
                && $assignment->province === $province
                && ($level === 'province' || $assignment->city === $city)
                && ($level !== 'district' || $assignment->district === $district))) {
                throw ValidationException::withMessages(['region_level' => ['无权配置其他区域的海报模板。']]);
            }
            $data['campus_id'] = null;
            $data['region_level'] = $level;
            $data['region_province'] = $province;
            $data['region_city'] = $city;
            $data['region_district'] = $district;

            return $data;
        }

        if ($admin->isScopedAdmin()) {
            throw ValidationException::withMessages(['scope_type' => ['代理不能配置平台全局海报模板。']]);
        }
        foreach (self::OWNERSHIP_FIELDS as $field) {
            $data[$field] = null;
        }

        return $data;
    }

    private function guardAccess(mixed $admin, PosterTemplate $template): void
    {
        if (! $admin instanceof AdminUser || ! $admin->isScopedAdmin()) {
            return;
        }

        $allowed = $admin->roleScope() === Role::SCOPE_CAMPUS
            ? $template->campus_id !== null && in_array((int) $template->campus_id, $this->actorCampusIds($admin), true)
            : $template->region_level !== null && $admin->regionAssignments()
                ->get()
                ->contains(fn (RegionAssignment $assignment): bool => $assignment->level === $template->region_level
                    && $assignment->province === $template->region_province
                    && ($template->region_level === 'province' || $assignment->city === $template->region_city)
                    && ($template->region_level !== 'district' || $assignment->district === $template->region_district));

        abort_unless($allowed, 403, '无权操作其他学校或区域的海报模板。');
    }

    private function constrainToActor(Builder $query, AdminUser $admin): void
    {
        if (! $admin->isScopedAdmin()) {
            return;
        }
        if ($admin->roleScope() === Role::SCOPE_CAMPUS) {
            $query->whereIn('campus_id', $this->actorCampusIds($admin));

            return;
        }

        $assignments = $admin->regionAssignments()->get();
        $query->where(function (Builder $scoped) use ($assignments): void {
            if ($assignments->isEmpty()) {
                $scoped->whereRaw('1 = 0');

                return;
            }
            foreach ($assignments as $assignment) {
                $scoped->orWhere(function (Builder $region) use ($assignment): void {
                    $region->whereNull('campus_id')
                        ->where('region_level', $assignment->level)
                        ->where('region_province', $assignment->province);
                    if ($assignment->level !== 'province') {
                        $region->where('region_city', $assignment->city);
                    } else {
                        $region->whereNull('region_city');
                    }
                    if ($assignment->level === 'district') {
                        $region->where('region_district', $assignment->district);
                    } else {
                        $region->whereNull('region_district');
                    }
                });
            }
        });
    }

    /** @return array<int, int> */
    private function actorCampusIds(AdminUser $admin): array
    {
        return $admin->campuses()->pluck('campuses.id')->map(fn ($id): int => (int) $id)->all();
    }

    private function filterScopeType(Builder $query, string $type): void
    {
        if ($type === 'global') {
            $query->whereNull('campus_id')->whereNull('region_level');
        } elseif ($type === 'campus') {
            $query->whereNotNull('campus_id');
        } else {
            $query->whereNull('campus_id')->whereNotNull('region_level');
        }
    }

    private function sameScopeQuery(string $code, array|PosterTemplate $scope): Builder
    {
        $query = PosterTemplate::query()->where('code', $code);
        foreach (self::OWNERSHIP_FIELDS as $field) {
            $value = $scope instanceof PosterTemplate ? $scope->{$field} : ($scope[$field] ?? null);
            $value === null ? $query->whereNull($field) : $query->where($field, $value);
        }

        return $query;
    }

    private function resolveDefaultFlag(array &$data): void
    {
        if (! array_key_exists('is_default', $data)) {
            $hasDefault = $this->sameScopeQuery($data['code'] ?? '', $data)->where('is_default', true)->exists();
            $data['is_default'] = ! $hasDefault;
        }
    }

    /** @return Collection<int, array{level:string,province:string,city:?string,district:?string,label:string}> */
    private function regionsFromCampuses($campuses)
    {
        $regions = [];
        foreach ($campuses as $campus) {
            foreach (['district', 'city', 'province'] as $level) {
                if (blank($campus->province) || ($level !== 'province' && blank($campus->city)) || ($level === 'district' && blank($campus->district))) {
                    continue;
                }
                $city = $level === 'province' ? null : $campus->city;
                $district = $level === 'district' ? $campus->district : null;
                $key = json_encode([$level, $campus->province, $city, $district], JSON_UNESCAPED_UNICODE);
                $regions[$key] = $this->regionOption($level, $campus->province, $city, $district);
            }
        }
        $regions = collect(array_values($regions));

        return $regions->sortBy('label')->values();
    }

    /** @return array{level:string,province:string,city:?string,district:?string,label:string} */
    private function regionOption(string $level, string $province, ?string $city, ?string $district): array
    {
        $city = $level === 'province' ? null : $city;
        $district = $level === 'district' ? $district : null;

        return [
            'level' => $level,
            'province' => $province,
            'city' => $city,
            'district' => $district,
            'label' => implode(' / ', array_filter([$province, $city, $district])).'（'.match ($level) {
                'district' => '区县',
                'city' => '市级',
                default => '省级',
            }.'）',
        ];
    }

    private function assertDateRuleValid(?array $rule): void
    {
        if ($rule === null || $rule === []) {
            return;
        }
        $mode = $rule['mode'] ?? null;
        if ($mode === null) {
            throw new ValidationException(validator([], [])->errors()->add('date_rule.mode', '日期规则缺少 mode 字段。'));
        }
        if (! in_array($mode, ['range', 'monthday', 'weekday'], true)) {
            throw new ValidationException(validator([], [])->errors()->add('date_rule.mode', '日期规则 mode 非法。'));
        }

        if ($mode === 'range') {
            $ranges = $rule['ranges'] ?? [];
            foreach ($ranges as $i => $range) {
                if (empty($range['start']) || empty($range['end'])) {
                    throw new ValidationException(validator([], [])->errors()->add("date_rule.ranges.$i", '每条范围必须同时包含 start 和 end。'));
                }
            }
        }
    }

    private function normalizeBackgroundValue(array &$data): void
    {
        $type = $data['background_type'] ?? null;
        if ($type === null) {
            return;
        }
        $value = $data['background_value'] ?? null;
        if ($value === null) {
            return;
        }

        if ($type === PosterTemplate::BACKGROUND_GRADIENT && empty($value['stops'])) {
            unset($data['background_value']);
        }
        if ($type === PosterTemplate::BACKGROUND_IMAGE && empty($value['image_url'])) {
            unset($data['background_value']);
        }
        if ($type === PosterTemplate::BACKGROUND_SOLID && empty($value['color'])) {
            unset($data['background_value']);
        }
    }

    /** 规范化自定义固定参数：只允许小写 key，禁止与系统占位符重名。 */
    private function normalizeCustomParams(array &$data): void
    {
        if (! array_key_exists('custom_params', $data)) {
            return;
        }
        $params = $data['custom_params'];
        if ($params === null) {
            $data['custom_params'] = null;

            return;
        }
        if (! is_array($params)) {
            throw ValidationException::withMessages(['custom_params' => ['自定义参数格式不正确。']]);
        }

        $normalized = [];
        foreach ($params as $key => $value) {
            $key = is_string($key) ? trim($key) : '';
            if ($key === '') {
                continue;
            }
            if (! preg_match('/^[a-z][a-z0-9_]{0,31}$/', $key)) {
                throw ValidationException::withMessages(['custom_params' => ['参数名只能使用小写字母、数字和下划线，且以字母开头。']]);
            }
            if (in_array($key, self::RESERVED_PARAM_KEYS, true)) {
                throw ValidationException::withMessages(['custom_params' => ["参数名 {$key} 为系统保留参数，请更换。"] ]);
            }
            if (is_array($value) || is_object($value)) {
                throw ValidationException::withMessages(['custom_params' => ['参数值必须是文本。']]);
            }
            $value = trim((string) $value);
            if ($value === '') {
                continue;
            }
            if (mb_strlen($value) > 120) {
                throw ValidationException::withMessages(['custom_params' => ['单个参数值不能超过 120 字。']]);
            }
            $normalized[$key] = $value;
        }

        if (count($normalized) > 20) {
            throw ValidationException::withMessages(['custom_params' => ['自定义参数最多 20 个。']]);
        }

        $data['custom_params'] = $normalized === [] ? null : $normalized;
    }

    private function serializeAdmin(PosterTemplate $template): array
    {
        $template->loadMissing('campus:id,name');

        return [
            'id' => $template->id,
            'public_id' => $template->public_id,
            'code' => $template->code,
            'scope_type' => $template->scopeType(),
            'campus_id' => $template->campus_id,
            'campus_name' => $template->campus?->name,
            'region_level' => $template->region_level,
            'region_province' => $template->region_province,
            'region_city' => $template->region_city,
            'region_district' => $template->region_district,
            'name' => $template->name,
            'description' => $template->description,
            'canvas_width' => (int) $template->canvas_width,
            'canvas_height' => (int) $template->canvas_height,
            'background_type' => $template->background_type,
            'background_value' => $template->background_value,
            'banner_config' => $template->banner_config,
            'body_config' => $template->body_config,
            'qrcode_config' => $template->qrcode_config,
            'custom_params' => $template->custom_params,
            'date_rule' => $template->date_rule,
            'priority' => (int) $template->priority,
            'is_default' => (bool) $template->is_default,
            'is_active' => (bool) $template->is_active,
            'created_at' => $template->created_at?->toDateTimeString(),
            'updated_at' => $template->updated_at?->toDateTimeString(),
        ];
    }
}
