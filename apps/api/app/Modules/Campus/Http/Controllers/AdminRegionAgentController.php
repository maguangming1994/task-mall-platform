<?php

namespace App\Modules\Campus\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Campus\Models\Campus;
use App\Modules\Campus\Models\RegionAssignment;
use App\Modules\Campus\Services\RegionAgentScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminRegionAgentController extends Controller
{
    public function __construct(private readonly RegionAgentScope $regions) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'keyword' => ['sometimes', 'string', 'max:100'],
            'status' => ['sometimes', 'in:active,disabled'],
            'level' => ['sometimes', 'in:province,city,district'],
            'assignment' => ['sometimes', 'in:assigned,unassigned'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'page_size' => ['sometimes', 'integer', 'min:10', 'max:100'],
        ]);

        $base = AdminUser::query()->whereHas('roles', fn (Builder $query) => $query->where('code', 'region_agent'));
        $query = clone $base;
        $query
            ->when(isset($filters['keyword']), function (Builder $query) use ($filters): void {
                $keyword = '%'.trim($filters['keyword']).'%';
                $query->where(fn (Builder $nested) => $nested
                    ->where('account', 'like', $keyword)
                    ->orWhere('display_name', 'like', $keyword)
                    ->orWhere('email', 'like', $keyword));
            })
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(isset($filters['level']), fn (Builder $query) => $query->whereHas(
                'regionAssignments',
                fn (Builder $assignments) => $assignments->where('level', $filters['level']),
            ))
            ->when(($filters['assignment'] ?? null) === 'assigned', fn (Builder $query) => $query->has('regionAssignments'))
            ->when(($filters['assignment'] ?? null) === 'unassigned', fn (Builder $query) => $query->doesntHave('regionAssignments'));

        $paginator = $query
            ->with(['roles', 'regionAssignments'])
            ->orderBy('display_name')
            ->paginate((int) ($filters['page_size'] ?? 20));

        $summary = [
            'total' => (clone $base)->count(),
            'active' => (clone $base)->where('status', 'active')->count(),
            'unassigned' => (clone $base)->doesntHave('regionAssignments')->count(),
            'province_agents' => (clone $base)->whereHas('regionAssignments', fn (Builder $query) => $query->where('level', 'province'))->count(),
            'city_agents' => (clone $base)->whereHas('regionAssignments', fn (Builder $query) => $query->where('level', 'city'))->count(),
            'district_agents' => (clone $base)->whereHas('regionAssignments', fn (Builder $query) => $query->where('level', 'district'))->count(),
        ];

        return ApiResponse::success([
            'items' => $paginator->getCollection()->map(fn (AdminUser $admin) => $this->present($admin))->values(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
            'summary' => $summary,
        ]);
    }

    public function regionOptions(): JsonResponse
    {
        $items = Campus::query()
            ->select(['province', 'city', 'district'])
            ->whereNotNull('province')
            ->where('province', '<>', '')
            ->distinct()
            ->orderBy('province')
            ->orderBy('city')
            ->orderBy('district')
            ->get()
            ->map(fn (Campus $campus) => [
                'province' => $campus->province,
                'city' => $campus->city,
                'district' => $campus->district,
            ])->values();

        return ApiResponse::success(['items' => $items]);
    }

    public function assignments(Request $request, AdminUser $adminUser, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'assignments' => ['present', 'array', 'max:100'],
            'assignments.*.level' => ['required', 'in:province,city,district'],
            'assignments.*.province' => ['required', 'string', 'max:60'],
            'assignments.*.city' => ['sometimes', 'nullable', 'string', 'max:60'],
            'assignments.*.district' => ['sometimes', 'nullable', 'string', 'max:60'],
            'reason' => ['required', 'string', 'min:4', 'max:500'],
        ]);

        if ($adminUser->status !== 'active' || ! $adminUser->roles()->where('code', 'region_agent')->exists()) {
            throw ValidationException::withMessages(['assignments' => ['只能为状态正常且具有“省市区经销商”角色的账号分配区域。']]);
        }

        $normalized = $this->normalizeAssignments($data['assignments']);
        $adminUser->load('regionAssignments');
        $before = $this->assignmentData($adminUser);

        DB::transaction(function () use ($adminUser, $normalized): void {
            $adminUser->regionAssignments()->delete();
            $adminUser->regionAssignments()->createMany($normalized);
        });

        $after = $this->present($adminUser->fresh()->load(['roles', 'regionAssignments']));
        /** @var AdminUser $actor */
        $actor = $request->user();
        $audit->record($actor, 'region_agent.assignments_update', 'admin_user', $adminUser->public_id, $before, $after, $data['reason']);

        return ApiResponse::success($after, 200, '省市区经销商负责范围已更新。');
    }

    /** @param array<int, array<string, mixed>> $assignments
     *  @return array<int, array{level: string, province: string, city: ?string, district: ?string}>
     */
    private function normalizeAssignments(array $assignments): array
    {
        $normalized = [];
        $unique = [];

        foreach ($assignments as $index => $assignment) {
            $level = (string) $assignment['level'];
            $province = trim((string) $assignment['province']);
            $city = $level === 'province' ? null : trim((string) ($assignment['city'] ?? ''));
            $district = $level === 'district' ? trim((string) ($assignment['district'] ?? '')) : null;

            if (in_array($level, ['city', 'district'], true) && ($city === null || $city === '')) {
                throw ValidationException::withMessages(["assignments.{$index}.city" => ['市级和区县级经销商必须选择城市。']]);
            }
            if ($level === 'district' && ($district === null || $district === '')) {
                throw ValidationException::withMessages(["assignments.{$index}.district" => ['区县级经销商必须选择区县。']]);
            }

            $key = json_encode([$level, $province, $city, $district], JSON_UNESCAPED_UNICODE);
            if (isset($unique[$key])) {
                throw ValidationException::withMessages(["assignments.{$index}" => ['存在重复的负责区域，请合并后再保存。']]);
            }
            $unique[$key] = true;

            $exists = Campus::query()
                ->where('province', $province)
                ->when($city !== null, fn (Builder $query) => $query->where('city', $city))
                ->when($district !== null, fn (Builder $query) => $query->where('district', $district))
                ->exists();
            if (! $exists) {
                throw ValidationException::withMessages(["assignments.{$index}.province" => ['所选区域暂未匹配学校，请先完善学校的省市区信息。']]);
            }

            $normalized[] = ['level' => $level, 'province' => $province, 'city' => $city, 'district' => $district];
        }

        return $normalized;
    }

    /** @return array<string, mixed> */
    private function present(AdminUser $admin): array
    {
        $campusIds = $this->regions->campusIds($admin);

        return [
            'id' => $admin->public_id,
            'account' => $admin->account,
            'display_name' => $admin->display_name,
            'email' => $admin->email,
            'status' => $admin->status,
            'requires_mfa' => $admin->requires_mfa,
            'last_login_at' => $admin->last_login_at?->toIso8601String(),
            'campuses_count' => $campusIds->count(),
            'covered_users_count' => $campusIds->isEmpty() ? 0 : DB::table('users')->whereIn('campus_id', $campusIds)->count(),
            'assignments' => $this->assignmentData($admin),
        ];
    }

    /** @return array<int, array<string, string|null>> */
    private function assignmentData(AdminUser $admin): array
    {
        $admin->loadMissing('regionAssignments');

        return $admin->regionAssignments->map(fn (RegionAssignment $assignment) => [
            'level' => $assignment->level,
            'province' => $assignment->province,
            'city' => $assignment->city,
            'district' => $assignment->district,
            'label' => $assignment->label(),
        ])->values()->all();
    }
}
