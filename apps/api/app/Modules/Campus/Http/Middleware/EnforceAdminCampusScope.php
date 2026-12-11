<?php

namespace App\Modules\Campus\Http\Middleware;

use App\Common\Support\ApiResponse;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\Campus\Services\RegionAgentScope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceAdminCampusScope
{
    public function __construct(private readonly RegionAgentScope $regions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user();
        if (! $admin instanceof AdminUser) {
            return ApiResponse::error('ADMIN_AUTH_REQUIRED', '请先登录管理后台。', 401);
        }

        $scopes = $admin->roles()->pluck('scope');
        $hasGlobal = $scopes->contains(Role::SCOPE_GLOBAL);
        $isCampusScoped = ! $hasGlobal && $scopes->contains(Role::SCOPE_CAMPUS);
        $isRegionScoped = ! $hasGlobal && $scopes->contains(Role::SCOPE_REGION);
        $isScopedAgent = $isCampusScoped || $isRegionScoped;
        if ($isRegionScoped && $request->is('api/v1/admin/dealer-procurement', 'api/v1/admin/dealer-procurement/*')) {
            return $next($request);
        }
        $requestedId = $request->attributes->get('campus_database_id');
        $assigned = collect();

        if ($isCampusScoped) {
            $assigned = $admin->campuses()->pluck('campuses.id');
        }
        if ($isRegionScoped) {
            $assigned = $assigned->merge($this->regions->campusIds($admin))->unique()->values();
            $request->attributes->set('regional_campus_scope_ids', $assigned->map(fn ($id) => (int) $id)->all());
        }

        // 地推运营：区域/学校代理按权限范围内的全部学校聚合查询。
        if ($isScopedAgent && $request->is('api/v1/admin/push', 'api/v1/admin/push/*')) {
            $request->attributes->set('campus_scope_ids', $assigned->map(fn ($id) => (int) $id)->all());
        }

        if ($isScopedAgent) {
            if ($assigned->isEmpty()) {
                if ($request->is('api/v1/admin/me', 'api/v1/admin/navigation', 'api/v1/admin/auth/*')) {
                    return $next($request);
                }

                return ApiResponse::error('CAMPUS_NOT_ASSIGNED', '当前账号尚未分配学校或区域。', 403);
            }
            if (! is_int($requestedId)) {
                $primaryId = $isCampusScoped
                    ? $admin->campuses()->wherePivot('is_primary', true)->value('campuses.id')
                    : null;
                $requestedId = (int) ($primaryId ?? $assigned->first());
            }
            if (! $assigned->contains($requestedId)) {
                return ApiResponse::error('CAMPUS_SCOPE_DENIED', '当前账号无权管理该学校。', 403);
            }
        }

        if (is_int($requestedId)) {
            $request->attributes->set('campus_database_id', $requestedId);
            $request->attributes->set('campus_context_strict', true);
        }

        $routeCampus = $request->route('campus');
        if ($isScopedAgent && $routeCampus instanceof Campus) {
            $allowed = $isRegionScoped
                ? $assigned->contains($routeCampus->id)
                : $routeCampus->id === $requestedId;
            if (! $allowed) {
                return ApiResponse::error('CAMPUS_SCOPE_DENIED', '当前账号无权管理该学校。', 403);
            }
        }

        return $next($request);
    }
}
