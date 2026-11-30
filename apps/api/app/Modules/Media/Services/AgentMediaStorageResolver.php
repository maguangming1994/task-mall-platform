<?php

namespace App\Modules\Media\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Campus\Models\Campus;
use App\Modules\Media\Models\AgentMediaStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 按学校 / 代理层级解析应使用的代理 COS 存储。
 *
 * 学校命中顺序：该校绑定的校园代理 → 所属市级代理 → 所属省级代理 → 平台默认存储（返回 null，不经过区县级代理）。
 */
class AgentMediaStorageResolver
{
    /** @var array<string, AgentMediaStorage|null> */
    private array $cache = [];

    public function forCampus(?int $campusId): ?AgentMediaStorage
    {
        if ($campusId === null) {
            return null;
        }
        $key = 'campus:'.$campusId;
        if (array_key_exists($key, $this->cache)) {
            return $this->cache[$key];
        }
        $campus = Campus::query()->select(['id', 'province', 'city', 'district'])->find($campusId);
        if ($campus === null) {
            return $this->cache[$key] = null;
        }

        $campusAgentIds = $this->activeCampusAgentIds($campusId);
        if ($campusAgentIds->isNotEmpty()) {
            $storage = $this->findStorageForAdminIds($campusAgentIds);
            if ($storage !== null) {
                return $this->cache[$key] = $storage;
            }
        }

        // 校园代理未配置存储时，回退到所属市级、省级经销商，不经过区县级。
        return $this->cache[$key] = $this->forCampusRegion($campus->province, $campus->city);
    }

    private function forCampusRegion(?string $province, ?string $city): ?AgentMediaStorage
    {
        if (blank($province)) {
            return null;
        }
        if (filled($city)) {
            $found = $this->findForAssignment('city', $province, $city, null);
            if ($found !== null) {
                return $found;
            }
        }

        return $this->findForAssignment('province', $province, null, null);
    }

    public function forActor(AdminUser|User $actor): ?AgentMediaStorage
    {
        if ($actor instanceof User) {
            return $this->forCampus($actor->campus_id);
        }

        $key = 'admin:'.$actor->id;
        if (array_key_exists($key, $this->cache)) {
            return $this->cache[$key];
        }

        if ($actor->roles()->where('code', 'super_admin')->exists()) {
            return $this->cache[$key] = null;
        }

        $own = AgentMediaStorage::query()->where('admin_user_id', $actor->id)->first();
        if ($own !== null && $own->enabled && $own->isConfigured()) {
            return $this->cache[$key] = $own;
        }

        $assignments = $actor->regionAssignments()
            ->orderByRaw("case level when 'district' then 0 when 'city' then 1 else 2 end")
            ->get();
        foreach ($assignments as $assignment) {
            $found = $this->findForAssignment($assignment->level, $assignment->province, $assignment->city, $assignment->district);
            if ($found !== null) {
                return $this->cache[$key] = $found;
            }
        }

        // 校园代理自身未配置存储时，按所负责学校的层级继续回退（区县→市→省→平台）。
        $campus = $actor->campuses()->orderByDesc('admin_user_campus.is_primary')->first();
        if ($campus !== null) {
            return $this->cache[$key] = $this->forCampus($campus->id);
        }

        return $this->cache[$key] = null;
    }

    public function flush(): void
    {
        $this->cache = [];
    }

    /** @return Collection<int, int> */
    private function activeCampusAgentIds(int $campusId): Collection
    {
        return DB::table('admin_user_campus')
            ->join('admin_users', 'admin_users.id', '=', 'admin_user_campus.admin_user_id')
            ->where('admin_user_campus.campus_id', $campusId)
            ->where('admin_users.status', 'active')
            ->orderByDesc('admin_user_campus.is_primary')
            ->orderBy('admin_user_campus.admin_user_id')
            ->pluck('admin_user_campus.admin_user_id')
            ->map(fn ($id) => (int) $id)
            ->values();
    }

    /** @param Collection<int, int> $adminIds */
    private function findStorageForAdminIds(Collection $adminIds): ?AgentMediaStorage
    {
        $storages = AgentMediaStorage::query()
            ->whereIn('admin_user_id', $adminIds->all())
            ->where('enabled', true)
            ->whereNotNull('endpoint')
            ->whereNotNull('region')
            ->whereNotNull('bucket')
            ->whereNotNull('private_bucket')
            ->whereNotNull('public_base_url')
            ->whereNotNull('access_key')
            ->whereNotNull('secret_key')
            ->get()
            ->keyBy('admin_user_id');

        foreach ($adminIds as $adminId) {
            $storage = $storages->get($adminId);
            if ($storage !== null && $storage->isConfigured()) {
                return $storage;
            }
        }

        return null;
    }

    private function findForAssignment(string $level, string $province, ?string $city, ?string $district): ?AgentMediaStorage
    {
        return AgentMediaStorage::query()
            ->where('enabled', true)
            ->whereNotNull('endpoint')
            ->whereNotNull('region')
            ->whereNotNull('bucket')
            ->whereNotNull('private_bucket')
            ->whereNotNull('public_base_url')
            ->whereNotNull('access_key')
            ->whereNotNull('secret_key')
            ->whereHas('adminUser', function (Builder $query) use ($level, $province, $city, $district): void {
                $query->where('status', 'active')->whereHas('regionAssignments', function (Builder $assignment) use ($level, $province, $city, $district): void {
                    $assignment->where('level', $level)->where('province', $province);
                    if ($level !== 'province') {
                        $assignment->where('city', $city);
                    }
                    if ($level === 'district') {
                        $assignment->where('district', $district);
                    }
                });
            })
            ->orderBy('id')
            ->first();
    }
}
