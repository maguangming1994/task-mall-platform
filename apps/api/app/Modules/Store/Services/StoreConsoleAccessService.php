<?php

namespace App\Modules\Store\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Campus\Services\RegionAgentScope;
use App\Modules\Store\Models\Store;

/**
 * 平台管理员进入单店控制台的校区范围校验。
 * 全局管理员不受限制；校区代理/区域代理只能操作授权校区内的门店。
 */
class StoreConsoleAccessService
{
    public function __construct(private readonly RegionAgentScope $regionScope) {}

    public function allows(AdminUser $admin, Store $store): bool
    {
        if (! $admin->isScopedAdmin()) {
            return true;
        }

        $campusIds = $admin->campuses()->pluck('campuses.id');
        if ($this->regionScope->isRegionAgent($admin)) {
            $campusIds = $campusIds
                ->merge($this->regionScope->campuses($admin)->pluck('id'))
                ->unique()
                ->values();
        }

        if ($campusIds->isEmpty()) {
            return false;
        }

        return $store->activeCampuses()->whereIn('campus_id', $campusIds)->exists();
    }
}
