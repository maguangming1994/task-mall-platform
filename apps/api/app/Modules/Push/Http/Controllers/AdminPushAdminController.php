<?php

namespace App\Modules\Push\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminSession;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Campus\Models\Campus;
use App\Modules\Campus\Services\RegionAgentScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * 区域/学校代理维护本区域内的地推运营账号。
 *
 * 该接口只允许操作仅持有地推角色的后台账号，避免代理借机创建或提升平台级管理员。
 */
class AdminPushAdminController extends Controller
{
    private const PUSH_ROLE_CODES = ['push_operator', 'region_push_operator', 'campus_push_operator'];

    private const CAMPUS_ROLE = 'campus_push_operator';

    private const REGION_ROLE = 'region_push_operator';

    public function __construct(private readonly RegionAgentScope $regions) {}

    public function campusOptions(Request $request): JsonResponse
    {
        $allowed = $this->allowedCampusIds($request);
        $items = Campus::query()
            ->where('status', 'active')
            ->when($allowed !== null, fn ($query) => $query->whereIn('id', $allowed))
            ->orderBy('province')
            ->orderBy('city')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Campus $campus) => [
                'id' => $campus->public_id,
                'name' => $campus->name,
                'province' => $campus->province,
                'city' => $campus->city,
                'district' => $campus->district,
            ])->values();

        return ApiResponse::success(['items' => $items]);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'keyword' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'in:active,disabled'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'page_size' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        /** @var AdminUser $actor */
        $actor = $request->user();
        $allowed = $this->allowedCampusIds($request);

        $accounts = AdminUser::query()
            ->where('is_service_account', false)
            ->whereHas('roles', fn ($query) => $query->whereIn('code', self::PUSH_ROLE_CODES))
            ->when($filters['keyword'] ?? null, fn ($query, $keyword) => $query->where(
                fn ($nested) => $nested->where('account', 'like', "%{$keyword}%")->orWhere('display_name', 'like', "%{$keyword}%"),
            ))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->with(['roles', 'campuses', 'regionAssignments'])
            ->orderBy('account')
            ->get()
            ->filter(fn (AdminUser $account) => $this->isManageable($actor, $account, $allowed))
            ->values();

        $page = (int) ($filters['page'] ?? 1);
        $pageSize = (int) ($filters['page_size'] ?? 20);
        $total = $accounts->count();
        $items = $accounts->slice(($page - 1) * $pageSize, $pageSize)->values();

        return ApiResponse::success([
            'items' => $items->map(fn (AdminUser $account) => $this->present($account))->values(),
            'pagination' => [
                'page' => $page,
                'page_size' => $pageSize,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $pageSize)),
            ],
        ]);
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $actor */
        $actor = $request->user();
        $data = $request->validate([
            'account' => ['required', 'string', 'min:3', 'max:100', 'regex:/^[a-zA-Z0-9._-]+$/', 'unique:admin_users,account'],
            'display_name' => ['required', 'string', 'max:80'],
            'email' => ['sometimes', 'nullable', 'email', 'max:191', 'unique:admin_users,email'],
            'password' => ['required', 'string', 'min:12', 'max:200', 'regex:/[A-Za-z]/', 'regex:/[0-9]/'],
            'scope' => ['required', 'in:campus,region'],
            'campus_id' => ['required_if:scope,campus', 'nullable', 'string', Rule::exists('campuses', 'public_id')->where('status', 'active')],
            'regions' => ['sometimes', 'array'],
            'regions.*.level' => ['required', 'in:province,city,district'],
            'regions.*.province' => ['required', 'string', 'max:60'],
            'regions.*.city' => ['sometimes', 'nullable', 'string', 'max:60'],
            'regions.*.district' => ['sometimes', 'nullable', 'string', 'max:60'],
        ]);

        $assignment = $this->resolveAssignment($actor, $data, $this->allowedCampusIds($request));
        $account = DB::transaction(function () use ($data, $assignment): AdminUser {
            $account = AdminUser::query()->create([
                'account' => mb_strtolower($data['account']),
                'display_name' => $data['display_name'],
                'email' => $data['email'] ?? null,
                'password' => $data['password'],
                'status' => 'active',
                'requires_mfa' => false,
            ]);
            $this->applyAssignment($account, $assignment);

            return $account;
        });

        $presented = $this->present($account->fresh()->load(['roles', 'campuses', 'regionAssignments']));
        $audit->record($actor, 'push_admin.create', 'admin_user', $account->public_id, null, $presented);

        return ApiResponse::success($presented, 201, '本区域地推运营账号已创建。');
    }

    public function roles(Request $request, AdminUser $adminUser, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $actor */
        $actor = $request->user();
        $this->assertManageable($actor, $adminUser);
        $data = $request->validate([
            'scope' => ['required', 'in:campus,region'],
            'campus_id' => ['required_if:scope,campus', 'nullable', 'string', Rule::exists('campuses', 'public_id')->where('status', 'active')],
            'regions' => ['sometimes', 'array'],
            'regions.*.level' => ['required', 'in:province,city,district'],
            'regions.*.province' => ['required', 'string', 'max:60'],
            'regions.*.city' => ['sometimes', 'nullable', 'string', 'max:60'],
            'regions.*.district' => ['sometimes', 'nullable', 'string', 'max:60'],
            'reason' => ['required', 'string', 'min:4', 'max:500'],
        ]);
        $assignment = $this->resolveAssignment($actor, $data, $this->allowedCampusIds($request));
        $before = $this->present($adminUser);
        DB::transaction(fn () => $this->applyAssignment($adminUser, $assignment));
        $after = $this->present($adminUser->fresh()->load(['roles', 'campuses', 'regionAssignments']));
        $audit->record($actor, 'push_admin.roles_update', 'admin_user', $adminUser->public_id, $before, $after, $data['reason']);

        return ApiResponse::success($after);
    }

    public function status(Request $request, AdminUser $adminUser, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $actor */
        $actor = $request->user();
        if ($actor->is($adminUser)) {
            throw ValidationException::withMessages(['status' => ['不能在此停用当前登录账号。']]);
        }
        $this->assertManageable($actor, $adminUser);
        $data = $request->validate([
            'status' => ['required', 'in:active,disabled'],
            'reason' => ['required', 'string', 'min:4', 'max:500'],
        ]);
        $before = $this->present($adminUser);
        DB::transaction(function () use ($adminUser, $data): void {
            $adminUser->update(['status' => $data['status']]);
            if ($data['status'] === 'disabled') {
                AdminSession::query()
                    ->where('admin_user_id', $adminUser->id)
                    ->whereNull('revoked_at')
                    ->update(['revoked_at' => now(), 'revoke_reason' => 'account_disabled', 'updated_at' => now()]);
            }
        });
        $after = $this->present($adminUser->fresh());
        $audit->record($actor, 'push_admin.status_update', 'admin_user', $adminUser->public_id, $before, $after, $data['reason']);

        return ApiResponse::success($after);
    }

    public function password(Request $request, AdminUser $adminUser, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $actor */
        $actor = $request->user();
        if ($actor->is($adminUser)) {
            throw ValidationException::withMessages(['password' => ['不能在此重置自己的密码，请使用右上角「修改密码」。']]);
        }
        $this->assertManageable($actor, $adminUser);
        $data = $request->validate([
            'password' => ['required', 'string', 'min:12', 'max:200', 'regex:/[A-Za-z]/', 'regex:/[0-9]/'],
            'reason' => ['required', 'string', 'min:4', 'max:500'],
        ]);
        DB::transaction(function () use ($adminUser, $data): void {
            $adminUser->update(['password' => $data['password']]);
            AdminSession::query()
                ->where('admin_user_id', $adminUser->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'revoke_reason' => 'password_reset', 'updated_at' => now()]);
        });
        $audit->record($actor, 'push_admin.password_reset', 'admin_user', $adminUser->public_id, null, ['password_reset' => true], $data['reason']);

        return ApiResponse::success(['password_reset' => true]);
    }

    /**
     * 当前账号可管理的学校 id；null 表示全局账号不设学校限制。
     *
     * @return array<int, int>|null
     */
    private function allowedCampusIds(Request $request): ?array
    {
        $actor = $request->user();
        if ($actor->hasGlobalRoleScope()) {
            return null;
        }
        $scopes = $actor->roles()->pluck('scope');
        if ($scopes->contains(Role::SCOPE_REGION)) {
            return $this->regions->campusIds($actor)->map(fn ($id) => (int) $id)->all();
        }

        return $actor->campuses()->pluck('campuses.id')->map(fn ($id) => (int) $id)->all();
    }

    private function actorIsRegionScoped(AdminUser $actor): bool
    {
        return ! $actor->hasGlobalRoleScope() && $actor->roles()->where('scope', Role::SCOPE_REGION)->exists();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{role: string, campus_id: int|null, regions: array<int, array<string, mixed>>}
     */
    private function resolveAssignment(AdminUser $actor, array $data, ?array $allowed): array
    {
        if (($data['scope'] ?? null) === 'region') {
            if (! $actor->hasGlobalRoleScope() && ! $this->actorIsRegionScoped($actor)) {
                throw ValidationException::withMessages(['scope' => ['学校代理不能创建区域范围的地推账号。']]);
            }
            $regions = $this->resolveRegions($actor, $data['regions'] ?? [], $allowed);
            if ($regions === []) {
                throw ValidationException::withMessages(['regions' => ['区域地推账号至少需要一个负责区域。']]);
            }

            return ['role' => self::REGION_ROLE, 'campus_id' => null, 'regions' => $regions];
        }

        $campus = Campus::query()->where('public_id', $data['campus_id'] ?? '')->first();
        if ($campus === null) {
            throw ValidationException::withMessages(['campus_id' => ['请选择要管理的地推学校。']]);
        }
        if ($allowed !== null && ! in_array((int) $campus->id, $allowed, true)) {
            throw ValidationException::withMessages(['campus_id' => ['只能选择当前账号权限范围内的学校。']]);
        }

        return ['role' => self::CAMPUS_ROLE, 'campus_id' => (int) $campus->id, 'regions' => []];
    }

    /**
     * 区域代理默认继承自己的负责区域；全局账号需显式传入区域。
     *
     * @param  array<int, array<string, mixed>>  $input
     * @param  array<int, int>|null  $allowed  当前账号可管理的学校 id；null 表示全局账号不设限
     * @return array<int, array<string, mixed>>
     */
    private function resolveRegions(AdminUser $actor, array $input, ?array $allowed): array
    {
        if ($input === [] && $this->actorIsRegionScoped($actor)) {
            $actor->loadMissing('regionAssignments');

            return $actor->regionAssignments->map(fn ($assignment) => [
                'level' => $assignment->level,
                'province' => $assignment->province,
                'city' => $assignment->city,
                'district' => $assignment->district,
            ])->values()->all();
        }

        $normalized = [];
        foreach ($input as $index => $region) {
            $level = (string) $region['level'];
            $province = trim((string) $region['province']);
            $city = $level === 'province' ? null : trim((string) ($region['city'] ?? ''));
            $district = $level === 'district' ? trim((string) ($region['district'] ?? '')) : null;
            if ($level !== 'province' && ($city === null || $city === '')) {
                throw ValidationException::withMessages(["regions.{$index}.city" => ['市级和区县级区域必须选择城市。']]);
            }
            if ($level === 'district' && ($district === null || $district === '')) {
                throw ValidationException::withMessages(["regions.{$index}.district" => ['区县级区域必须选择区县。']]);
            }
            $regionCampusIds = Campus::query()
                ->where('province', $province)
                ->when($city !== null, fn ($query) => $query->where('city', $city))
                ->when($district !== null, fn ($query) => $query->where('district', $district))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            if ($regionCampusIds === []) {
                throw ValidationException::withMessages(["regions.{$index}.province" => ['所选区域暂未匹配学校。']]);
            }
            // 区域代理只能把账号分配到自身管辖范围内的区域，防止越权扩区；全局账号 $allowed 为 null 不设限。
            if ($allowed !== null && array_diff($regionCampusIds, $allowed) !== []) {
                throw ValidationException::withMessages(["regions.{$index}.province" => ['只能选择当前账号权限范围内的区域。']]);
            }
            $normalized[] = ['level' => $level, 'province' => $province, 'city' => $city, 'district' => $district];
        }

        return $normalized;
    }

    /** @param array{role: string, campus_id: int|null, regions: array<int, array<string, mixed>>} $assignment */
    private function applyAssignment(AdminUser $account, array $assignment): void
    {
        $role = Role::query()->where('code', $assignment['role'])->firstOrFail();
        $account->roles()->sync([$role->id]);
        if ($assignment['role'] === self::CAMPUS_ROLE) {
            $account->campuses()->sync([$assignment['campus_id'] => ['is_primary' => true]]);
            $account->regionAssignments()->delete();

            return;
        }
        $account->campuses()->sync([]);
        $account->regionAssignments()->delete();
        $account->regionAssignments()->createMany($assignment['regions']);
    }

    private function assertManageable(AdminUser $actor, AdminUser $account): void
    {
        if (! $this->isManageable($actor, $account, $this->allowedCampusIds(request()))) {
            abort(403, '无权管理该地推运营账号。');
        }
    }

    private function isManageable(AdminUser $actor, AdminUser $account, ?array $allowed): bool
    {
        $account->loadMissing(['roles', 'campuses', 'regionAssignments']);
        $roleCodes = $account->roles->pluck('code');
        // 只允许维护纯地推账号，避免通过该入口改动平台管理员或代理账号。
        if ($roleCodes->isEmpty() || $roleCodes->diff(self::PUSH_ROLE_CODES)->isNotEmpty()) {
            return false;
        }
        if ($actor->is($account)) {
            return false;
        }
        if ($allowed === null) {
            return true;
        }
        if ($roleCodes->contains(self::REGION_ROLE)) {
            if (! $this->actorIsRegionScoped($actor)) {
                return false;
            }
            $actorKeys = $this->assignmentKeys($actor);
            $accountKeys = $this->assignmentKeys($account);

            return $accountKeys !== [] && array_diff($accountKeys, $actorKeys) === [];
        }
        $campusIds = $account->campuses->pluck('id')->map(fn ($id) => (int) $id);

        return $campusIds->isNotEmpty() && $campusIds->diff($allowed)->isEmpty();
    }

    /** @return array<int, string> */
    private function assignmentKeys(AdminUser $account): array
    {
        $account->loadMissing('regionAssignments');

        return $account->regionAssignments
            ->map(fn ($assignment) => implode('|', [$assignment->level, $assignment->province, $assignment->city, $assignment->district]))
            ->sort()
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function present(AdminUser $account): array
    {
        $account->loadMissing(['roles', 'campuses', 'regionAssignments']);
        $role = $account->roles->first(fn (Role $item) => in_array($item->code, self::PUSH_ROLE_CODES, true));

        return [
            'id' => $account->public_id,
            'account' => $account->account,
            'display_name' => $account->display_name,
            'email' => $account->email,
            'status' => $account->status,
            'role_code' => $role?->code,
            'role_name' => $role?->name,
            'role_scope' => $role?->scope,
            'campuses' => $account->campuses->map(fn (Campus $campus) => [
                'id' => $campus->public_id,
                'name' => $campus->name,
            ])->values(),
            'regions' => $account->regionAssignments->map(fn ($assignment) => [
                'level' => $assignment->level,
                'label' => $assignment->label(),
            ])->values(),
            'last_login_at' => $account->last_login_at?->toIso8601String(),
        ];
    }
}
