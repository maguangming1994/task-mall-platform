<?php

namespace App\Modules\Campus\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Campus\Models\Campus;
use App\Modules\Campus\Models\RegionAssignment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class RegionAgentScope
{
    public function isRegionAgent(AdminUser $admin): bool
    {
        return ! $admin->roles()->where('code', 'super_admin')->exists()
            && $admin->roles()->where('code', 'region_agent')->exists();
    }

    public function campusQuery(AdminUser $admin): Builder
    {
        $admin->loadMissing('regionAssignments');
        $assignments = $admin->regionAssignments;

        return Campus::query()->where(function (Builder $query) use ($assignments): void {
            if ($assignments->isEmpty()) {
                $query->whereRaw('1 = 0');

                return;
            }

            foreach ($assignments as $assignment) {
                /** @var RegionAssignment $assignment */
                $query->orWhere(function (Builder $region) use ($assignment): void {
                    $region->where('province', $assignment->province);
                    if (in_array($assignment->level, ['city', 'district'], true)) {
                        $region->where('city', $assignment->city);
                    }
                    if ($assignment->level === 'district') {
                        $region->where('district', $assignment->district);
                    }
                });
            }
        });
    }

    /** @return Collection<int, int> */
    public function campusIds(AdminUser $admin): Collection
    {
        return $this->campusQuery($admin)->pluck('id')->map(fn ($id) => (int) $id)->values();
    }

    /** @return Collection<int, Campus> */
    public function campuses(AdminUser $admin): Collection
    {
        return $this->campusQuery($admin)
            ->orderBy('province')
            ->orderBy('city')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }
}
