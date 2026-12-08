<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Permission;
use App\Modules\Admin\Models\Role;
use App\Modules\Audit\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminRoleController extends Controller
{
    public function index(): JsonResponse
    {
        $items = Role::query()->with('permissions')->orderBy('code')->get()->map(fn (Role $role) => [
            'code' => $role->code, 'name' => $role->name, 'description' => $role->description,
            'system_role' => $role->system_role, 'scope' => $role->scope, 'permissions' => $role->permissions->pluck('code')->sort()->values(),
            'permission_items' => $role->permissions->sortBy('code')->values()->map(fn ($permission) => [
                'code' => $permission->code,
                'name' => $permission->name,
                'group' => $permission->group,
            ]),
        ]);

        return ApiResponse::success(['items' => $items]);
    }

    public function permissions(): JsonResponse
    {
        return ApiResponse::success(['items' => Permission::query()->orderBy('group')->orderBy('code')->get()->map(fn (Permission $permission) => [
            'code' => $permission->code,
            'name' => $permission->name,
            'group' => $permission->group,
            'description' => $permission->description,
        ])]);
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $this->validateRole($request, true);
        /** @var AdminUser $actor */ $actor = $request->user();
        $scope = $data['scope'] ?? Role::SCOPE_GLOBAL;
        if (in_array('rbac.manage', $data['permission_codes'], true) && $scope !== Role::SCOPE_GLOBAL) {
            throw ValidationException::withMessages(['scope' => ['角色管理权限只能授予全局范围的角色。']]);
        }
        if ($actor->isScopedAdmin() && $scope === Role::SCOPE_GLOBAL) {
            throw ValidationException::withMessages(['scope' => ['本校范围的管理员不能创建全局角色。']]);
        }
        $data['scope'] = $scope;
        $role = DB::transaction(function () use ($data): Role {
            $role = Role::query()->create([
                'code' => mb_strtolower($data['code']),
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'system_role' => false,
                'scope' => $data['scope'] ?? Role::SCOPE_GLOBAL,
            ]);
            $role->permissions()->sync(Permission::query()->whereIn('code', $data['permission_codes'])->pluck('id'));

            return $role;
        });
        $after = $this->present($role->fresh('permissions'));
        $audit->record($actor, 'admin_role.create', 'role', $role->code, null, $after, $data['reason']);

        return ApiResponse::success($after, 201, '角色已创建。');
    }

    public function update(Request $request, Role $role, AuditLogger $audit): JsonResponse
    {
        $data = $this->validateRole($request, false);
        /** @var AdminUser $actor */ $actor = $request->user();
        $nextScope = $data['scope'] ?? $role->scope;
        if (in_array('rbac.manage', $data['permission_codes'], true) && $nextScope !== Role::SCOPE_GLOBAL) {
            throw ValidationException::withMessages(['scope' => ['角色管理权限只能授予全局范围的角色。']]);
        }
        if ($actor->isScopedAdmin() && ($nextScope === Role::SCOPE_GLOBAL || $role->scope === Role::SCOPE_GLOBAL)) {
            throw ValidationException::withMessages(['scope' => ['本校范围的管理员不能创建或修改全局角色。']]);
        }
        if ($role->system_role && $nextScope !== $role->scope) {
            throw ValidationException::withMessages(['scope' => ['系统内置角色的作用范围不可修改。']]);
        }
        if ($nextScope === Role::SCOPE_CAMPUS && $role->scope !== Role::SCOPE_CAMPUS) {
            $hasUnassignedAdmin = $role->adminUsers()->whereDoesntHave('campuses')->exists();
            if ($hasUnassignedAdmin) {
                throw ValidationException::withMessages(['scope' => ['该角色已有管理员未绑定学校，请先为其分配学校后再切换为本校范围。']]);
            }
        }
        $permissionCodes = collect($data['permission_codes'])->sort()->values();
        if ($role->code === 'super_admin') {
            $allPermissionCodes = Permission::query()->pluck('code')->sort()->values();
            if ($permissionCodes->all() !== $allPermissionCodes->all()) {
                throw ValidationException::withMessages(['permission_codes' => ['超级管理员必须保留全部系统权限。']]);
            }
        }
        if ($role->adminUsers()->whereKey($actor->id)->exists() && ! $permissionCodes->contains('rbac.manage')) {
            $hasOtherRbacRole = $actor->roles()->where('roles.id', '<>', $role->id)->whereHas('permissions', fn ($query) => $query->where('code', 'rbac.manage'))->exists();
            if (! $hasOtherRbacRole) {
                throw ValidationException::withMessages(['permission_codes' => ['不能通过修改当前角色移除自己的角色管理权限。']]);
            }
        }

        $before = $this->present($role->load('permissions'));
        DB::transaction(function () use ($role, $data, $nextScope): void {
            $role->update(['name' => $data['name'], 'description' => $data['description'] ?? null, 'scope' => $nextScope]);
            $role->permissions()->sync(Permission::query()->whereIn('code', $data['permission_codes'])->pluck('id'));
        });
        $after = $this->present($role->fresh('permissions'));
        $audit->record($actor, 'admin_role.update', 'role', $role->code, $before, $after, $data['reason']);

        return ApiResponse::success($after);
    }

    /** @return array<string,mixed> */
    private function validateRole(Request $request, bool $creating): array
    {
        return $request->validate([
            'code' => [$creating ? 'required' : 'sometimes', 'string', 'min:3', 'max:50', 'regex:/^[a-z][a-z0-9_]+$/', $creating ? Rule::unique('roles', 'code') : Rule::unique('roles', 'code')->ignore($request->route('role'))],
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'scope' => ['sometimes', $creating ? Rule::in(['global', 'campus']) : Rule::in(['global', 'campus', 'region'])],
            'permission_codes' => ['required', 'array', 'min:1'],
            'permission_codes.*' => ['string', 'distinct', Rule::exists('permissions', 'code')],
            'reason' => ['required', 'string', 'min:4', 'max:500'],
        ]);
    }

    /** @return array<string,mixed> */
    private function present(Role $role): array
    {
        return [
            'code' => $role->code,
            'name' => $role->name,
            'description' => $role->description,
            'system_role' => $role->system_role,
            'scope' => $role->scope,
            'permissions' => $role->permissions->pluck('code')->sort()->values(),
            'permission_items' => $role->permissions->sortBy('code')->values()->map(fn ($permission) => ['code' => $permission->code, 'name' => $permission->name, 'group' => $permission->group]),
        ];
    }
}
