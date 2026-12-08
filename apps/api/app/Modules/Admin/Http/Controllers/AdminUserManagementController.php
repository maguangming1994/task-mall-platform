<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminSession;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Admin\Services\AdminAuthService;
use App\Modules\Admin\Services\AdminMfaService;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Campus\Models\Campus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminUserManagementController extends Controller
{
    public function index(Request $request, AdminAuthService $auth): JsonResponse
    {
        $data = $request->validate(['status' => ['sometimes', 'in:active,disabled'], 'keyword' => ['sometimes', 'string', 'max:100']]);
        $items = AdminUser::query()->where('is_service_account', false)->with('roles')->withCount(['sessions as active_sessions_count' => fn ($query) => $query->whereNull('revoked_at')->where('expires_at', '>', now())])
            ->when(isset($data['status']), fn ($query) => $query->where('status', $data['status']))
            ->when(isset($data['keyword']), fn ($query) => $query->where(fn ($nested) => $nested->where('account', 'like', '%'.$data['keyword'].'%')->orWhere('display_name', 'like', '%'.$data['keyword'].'%')))
            ->orderBy('account')->get()->map(fn (AdminUser $admin) => [...$auth->present($admin), 'active_sessions_count' => $admin->active_sessions_count, 'last_login_at' => $admin->last_login_at?->toIso8601String()]);

        return ApiResponse::success(['items' => $items]);
    }

    public function store(Request $request, AdminAuthService $auth, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'account' => ['required', 'string', 'min:3', 'max:100', 'regex:/^[a-zA-Z0-9._-]+$/', 'unique:admin_users,account'],
            'display_name' => ['required', 'string', 'max:80'],
            'email' => ['sometimes', 'nullable', 'email', 'max:191', 'unique:admin_users,email'],
            'password' => ['required', 'string', 'min:12', 'max:200'],
            'role_codes' => ['required', 'array', 'min:1'],
            'role_codes.*' => ['string', Rule::exists('roles', 'code')],
            'campus_ids' => ['sometimes', 'array'],
            'campus_ids.*' => ['string', 'distinct', Rule::exists('campuses', 'public_id')->where('status', 'active')],
        ]);
        $roleScope = $this->roleScopeFor($data['role_codes']);
        $campusIds = $data['campus_ids'] ?? [];
        $this->assertCampusAssignment($roleScope, $campusIds);
        $this->assertAssignableCampuses($request, $campusIds);
        /** @var AdminUser $actor */
        $actor = $request->user();
        $admin = DB::transaction(function () use ($data, $roleScope, $campusIds): AdminUser {
            $admin = AdminUser::query()->create([
                'account' => mb_strtolower($data['account']), 'display_name' => $data['display_name'], 'email' => $data['email'] ?? null,
                'password' => $data['password'], 'status' => 'active', 'requires_mfa' => false,
            ]);
            $admin->roles()->sync(Role::query()->whereIn('code', $data['role_codes'])->pluck('id'));
            if ($roleScope === Role::SCOPE_CAMPUS) {
                $this->syncCampuses($admin, $campusIds);
            }

            return $admin;
        });
        $presented = $auth->present($admin);
        $audit->record($actor, 'admin_user.create', 'admin_user', $admin->public_id, null, $presented);

        return ApiResponse::success($presented, 201, '管理员账号已创建。');
    }

    public function roles(Request $request, AdminUser $adminUser, AdminAuthService $auth, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'role_codes' => ['required', 'array', 'min:1'],
            'role_codes.*' => ['string', Rule::exists('roles', 'code')],
            'campus_ids' => ['sometimes', 'array'],
            'campus_ids.*' => ['string', 'distinct', Rule::exists('campuses', 'public_id')->where('status', 'active')],
            'reason' => ['required', 'string', 'min:4', 'max:500'],
        ]);
        /** @var AdminUser $actor */
        $actor = $request->user();
        if ($actor->is($adminUser) && ! in_array('super_admin', $data['role_codes'], true) && $adminUser->roles()->where('code', 'super_admin')->exists()) {
            throw ValidationException::withMessages(['role_codes' => ['不能移除自己当前的超级管理员角色。']]);
        }
        $roleScope = $this->roleScopeFor($data['role_codes']);
        $campusIds = $data['campus_ids'] ?? [];
        if ($actor->isScopedAdmin() && in_array($roleScope, [Role::SCOPE_GLOBAL, Role::SCOPE_REGION], true)) {
            throw ValidationException::withMessages(['role_codes' => ['本校范围的管理员只能分配本校范围的角色。']]);
        }
        $this->assertCampusAssignment($roleScope, $campusIds, $adminUser->campuses()->count());
        $this->assertAssignableCampuses($request, $campusIds);
        $before = $auth->present($adminUser);
        $adminUser->roles()->sync(Role::query()->whereIn('code', $data['role_codes'])->pluck('id'));
        if ($roleScope === Role::SCOPE_CAMPUS && $campusIds !== []) {
            $this->syncCampuses($adminUser, $campusIds);
        }
        $after = $auth->present($adminUser->fresh());
        $audit->record($actor, 'admin_user.roles_update', 'admin_user', $adminUser->public_id, $before, $after, $data['reason']);

        return ApiResponse::success($after);
    }

    public function status(Request $request, AdminUser $adminUser, AdminAuthService $auth, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:active,disabled'], 'reason' => ['required', 'string', 'min:4', 'max:500']]);
        /** @var AdminUser $actor */
        $actor = $request->user();
        if ($actor->is($adminUser) && $data['status'] === 'disabled') {
            throw ValidationException::withMessages(['status' => ['不能停用当前登录账号。']]);
        }
        $before = $auth->present($adminUser);
        DB::transaction(function () use ($adminUser, $data): void {
            $adminUser->update(['status' => $data['status']]);
            if ($data['status'] === 'disabled') {
                AdminSession::query()->where('admin_user_id', $adminUser->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'revoke_reason' => 'account_disabled', 'updated_at' => now()]);
            }
        });
        $after = $auth->present($adminUser->fresh());
        $audit->record($actor, 'admin_user.status_update', 'admin_user', $adminUser->public_id, $before, $after, $data['reason']);

        return ApiResponse::success($after);
    }

    public function revokeSessions(Request $request, AdminUser $adminUser, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:4', 'max:500']]);
        /** @var AdminUser $actor */
        $actor = $request->user();
        $count = AdminSession::query()->where('admin_user_id', $adminUser->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'revoke_reason' => 'admin_revoked', 'updated_at' => now()]);
        $audit->record($actor, 'admin_user.sessions_revoke', 'admin_user', $adminUser->public_id, null, ['revoked_count' => $count], $data['reason']);

        return ApiResponse::success(['revoked_count' => $count]);
    }

    public function resetMfa(Request $request, AdminUser $adminUser, AdminMfaService $mfa, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:4', 'max:500']]);
        /** @var AdminUser $actor */
        $actor = $request->user();
        $mfa->reset($adminUser);
        AdminSession::query()->where('admin_user_id', $adminUser->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'revoke_reason' => 'mfa_reset', 'updated_at' => now()]);
        $audit->record($actor, 'admin_user.mfa_reset', 'admin_user', $adminUser->public_id, null, ['requires_mfa' => false], $data['reason']);

        return ApiResponse::success(['requires_mfa' => false]);
    }

    public function resetPassword(Request $request, AdminUser $adminUser, AdminAuthService $auth, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'min:12', 'max:200', 'regex:/[A-Za-z]/', 'regex:/[0-9]/'],
            'reason' => ['required', 'string', 'min:4', 'max:500'],
        ]);
        /** @var AdminUser $actor */
        $actor = $request->user();
        if ($adminUser->is_service_account) {
            throw ValidationException::withMessages(['password' => ['服务账号不支持重置密码。']]);
        }
        if ($actor->is($adminUser)) {
            throw ValidationException::withMessages(['password' => ['不能在此重置自己的密码，请使用右上角「修改密码」。']]);
        }

        $before = $auth->present($adminUser);
        DB::transaction(function () use ($adminUser, $data): void {
            $adminUser->update(['password' => $data['password']]);
            AdminSession::query()->where('admin_user_id', $adminUser->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'revoke_reason' => 'password_reset', 'updated_at' => now()]);
        });
        $after = $auth->present($adminUser->fresh());
        $audit->record($actor, 'admin_user.password_reset', 'admin_user', $adminUser->public_id, $before, $after, $data['reason']);

        return ApiResponse::success(['password_reset' => true]);
    }

    /** 角色合并后的作用范围：全局优先，其次区域，最后本校。 */
    private function roleScopeFor(array $roleCodes): string
    {
        $scopes = Role::query()->whereIn('code', $roleCodes)->pluck('scope');
        if ($scopes->contains(Role::SCOPE_GLOBAL)) {
            return Role::SCOPE_GLOBAL;
        }
        if ($scopes->contains(Role::SCOPE_REGION)) {
            return Role::SCOPE_REGION;
        }
        if ($scopes->contains(Role::SCOPE_CAMPUS)) {
            return Role::SCOPE_CAMPUS;
        }

        return Role::SCOPE_GLOBAL;
    }

    /** @param array<int, string> $campusIds */
    private function assertCampusAssignment(string $scope, array $campusIds, int $existingCount = 0): void
    {
        if ($scope === Role::SCOPE_CAMPUS && $campusIds === [] && $existingCount === 0) {
            throw ValidationException::withMessages(['campus_ids' => ['本校范围的角色必须至少分配一个学校。']]);
        }
    }

    /** @param array<int, string> $publicIds */
    private function assertAssignableCampuses(Request $request, array $publicIds): void
    {
        if ($publicIds === []) {
            return;
        }
        $allowed = [];
        $regional = $request->attributes->get('regional_campus_scope_ids');
        $campusId = $request->attributes->get('campus_database_id');
        if (is_array($regional)) {
            $allowed = array_map('intval', $regional);
        } elseif ($request->attributes->get('campus_context_strict') === true && is_int($campusId)) {
            $allowed = [$campusId];
        }
        if ($allowed === []) {
            return;
        }
        $ids = Campus::query()->whereIn('public_id', $publicIds)->pluck('id')->map(fn ($id) => (int) $id);
        if ($ids->diff($allowed)->isNotEmpty()) {
            throw ValidationException::withMessages(['campus_ids' => ['只能分配当前账号权限范围内的学校。']]);
        }
    }

    /** @param array<int, string> $publicIds */
    private function syncCampuses(AdminUser $admin, array $publicIds): void
    {
        if ($publicIds === []) {
            return;
        }
        $ids = Campus::query()->whereIn('public_id', $publicIds)->pluck('id')->values();
        $sync = [];
        foreach ($ids as $index => $id) {
            $sync[$id] = ['is_primary' => $index === 0];
        }
        $admin->campuses()->sync($sync);
    }
}
