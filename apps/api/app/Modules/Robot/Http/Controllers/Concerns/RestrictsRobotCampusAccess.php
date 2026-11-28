<?php

namespace App\Modules\Robot\Http\Controllers\Concerns;

use App\Modules\Admin\Models\AdminUser;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * 机器人模块的代理限制：校园代理与区域代理只能管理各自覆盖学校的机器人数据。
 */
trait RestrictsRobotCampusAccess
{
    protected function isCampusAgent(Request $request): bool
    {
        $admin = $request->user();
        if (! $admin instanceof AdminUser) {
            return false;
        }
        if ($admin->roles()->where('code', 'super_admin')->exists()) {
            return false;
        }

        return $admin->roles()->whereIn('code', ['campus_agent', 'region_agent'])->exists();
    }

    /** @return Collection<int, int> */
    protected function agentCampusIds(Request $request): Collection
    {
        $admin = $request->user();
        if (! $admin instanceof AdminUser) {
            return collect();
        }

        $campusIds = $admin->campuses()->pluck('campuses.id');
        $regionalIds = $request->attributes->get('regional_campus_scope_ids');

        return is_array($regionalIds)
            ? $campusIds->merge($regionalIds)->map(fn ($id) => (int) $id)->unique()->values()
            : $campusIds;
    }
}
