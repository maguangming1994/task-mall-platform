<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Http\Middleware\RequirePlatformAdmin;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Talent\Jobs\RecalculateTalentLevelsJob;
use App\Modules\Talent\Models\TalentGrowthLog;
use App\Modules\Talent\Models\TalentLevel;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Services\TalentLevelService;
use App\Modules\Task\Models\TaskAppeal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminTalentLevelController extends Controller
{
    public function index(Request $request, TalentLevelService $levels): JsonResponse
    {
        $campusId = $this->campusId($request);
        $items = TalentLevel::query()->orderBy('min_growth_score')->orderBy('sort')->get()->map(fn (TalentLevel $level) => [
            'id' => $level->id,
            'code' => $level->code,
            'name' => $level->name,
            'min_growth_score' => $level->min_growth_score,
            'benefits' => $level->benefits ?? [],
            'sort' => $level->sort,
            'enabled' => $level->enabled,
            'created_at' => $level->created_at?->toIso8601String(),
        ]);

        // 等级分布统计：Lv.4+ 按积分门槛排序后的第 4 级及以上计算，兼容后台自定义等级数量。
        $levelCodesFromLv4 = $levels->levels(false)
            ->sortBy('min_growth_score')
            ->values()
            ->slice(3)
            ->pluck('code')
            ->all();

        $profileQuery = TalentProfile::query()
            ->when($campusId !== null, fn ($query) => $query->where('campus_id', $campusId));

        return ApiResponse::success([
            'items' => $items,
            'stats' => [
                'total' => (clone $profileQuery)->count(),
                'level_4_plus' => $levelCodesFromLv4 === [] ? 0 : (clone $profileQuery)->whereIn('level_code', $levelCodesFromLv4)->count(),
                'upgraded_this_month' => (clone $profileQuery)
                    ->whereNotNull('level_updated_at')
                    ->where('level_updated_at', '>=', now()->startOfMonth())
                    ->count(),
                'pending_appeals' => TaskAppeal::query()
                    ->where('status', 'submitted')
                    ->when($campusId !== null, fn ($query) => $query->whereHas(
                        'claim.task',
                        fn ($taskQuery) => $taskQuery->where('campus_id', $campusId),
                    ))
                    ->count(),
            ],
            'weights' => [
                'task_score' => TalentLevelService::SCORE_PER_TASK,
                'play_score_per_10k' => TalentLevelService::SCORE_PER_PLAY_10K,
                'view_score_per_10k' => TalentLevelService::SCORE_PER_VIEW_10K,
            ],
        ]);
    }

    /**
     * 全量成长积分流水，供等级规则页「查看积分流水」弹窗使用。
     */
    public function growthLogs(Request $request): JsonResponse
    {
        $data = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'page_size' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $pageSize = (int) ($data['page_size'] ?? 20);
        $campusId = $this->campusId($request);
        $paginator = TalentGrowthLog::query()
            ->with('profile:id,public_id,display_name')
            ->when($campusId !== null, fn ($query) => $query->whereHas(
                'profile',
                fn ($profileQuery) => $profileQuery->where('campus_id', $campusId),
            ))
            ->latest('id')
            ->paginate($pageSize);

        $items = collect($paginator->items())->map(fn (TalentGrowthLog $log) => [
            'id' => $log->id,
            'talent_profile_id' => $log->profile?->public_id,
            'talent_name' => $log->profile?->display_name,
            'score_delta' => $log->score_delta,
            'accepted_task_delta' => $log->accepted_task_delta,
            'play_count_delta' => $log->play_count_delta,
            'view_count_delta' => $log->view_count_delta,
            'growth_score_after' => $log->growth_score_after,
            'level_code_before' => $log->level_code_before,
            'level_code_after' => $log->level_code_after,
            'remark' => $log->remark,
            'created_at' => $log->created_at?->toIso8601String(),
        ])->values()->all();

        return ApiResponse::success([
            'items' => $items,
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * 修改等级门槛后立即按历史已通过任务重算，避免等待每日 00:20 的定时任务。
     */
    public function recalculate(Request $request, TalentLevelService $levels, AuditLogger $audit): JsonResponse
    {
        if ($denied = $this->platformOnly($request)) {
            return $denied;
        }
        if (config('queue.default') === 'sync') {
            $count = $levels->reconcileAll();
            $audit->record($request->user(), 'talent.level.recalculate', 'talent_level', null, null, ['profile_count' => $count], '立即重算达人等级。');

            return ApiResponse::success(['profile_count' => $count, 'queued' => false]);
        }

        RecalculateTalentLevelsJob::dispatch();
        $audit->record($request->user(), 'talent.level.recalculate', 'talent_level', null, null, ['queued' => true], '已提交达人等级重算任务。');

        return ApiResponse::success(['profile_count' => null, 'queued' => true]);
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        if ($denied = $this->platformOnly($request)) {
            return $denied;
        }
        $data = $this->validated($request, null);
        $level = TalentLevel::query()->create($data);
        $audit->record($request->user(), 'talent.level.create', 'talent_level', (string) $level->id, null, $data);

        return ApiResponse::success(['level' => $this->present($level)], 201);
    }

    public function update(Request $request, TalentLevel $level, AuditLogger $audit): JsonResponse
    {
        if ($denied = $this->platformOnly($request)) {
            return $denied;
        }
        $before = $this->present($level);
        $data = $this->validated($request, $level);
        // 等级编码被积分流水与达人档案引用，创建后不允许修改。
        $data['code'] = $level->code;
        $level->update($data);
        $audit->record($request->user(), 'talent.level.update', 'talent_level', (string) $level->id, $before, $this->present($level->fresh()));

        return ApiResponse::success(['level' => $this->present($level->fresh())]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?TalentLevel $level): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:24', 'alpha_dash', Rule::unique('talent_levels', 'code')->ignore($level?->id)],
            'name' => ['required', 'string', 'max:40'],
            'min_growth_score' => ['required', 'integer', 'min:0', 'max:100000000'],
            'benefits' => ['sometimes', 'array', 'max:20'],
            'benefits.*' => ['string', 'max:100'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'enabled' => ['sometimes', 'boolean'],
        ]);
    }

    /** @return array<string, mixed> */
    private function present(TalentLevel $level): array
    {
        return [
            'id' => $level->id,
            'code' => $level->code,
            'name' => $level->name,
            'min_growth_score' => $level->min_growth_score,
            'benefits' => $level->benefits ?? [],
            'sort' => $level->sort,
            'enabled' => $level->enabled,
        ];
    }

    /**
     * 等级规则是平台级全局配置（影响所有校区达人），校区代理与区域经销商只读。
     */
    private function platformOnly(Request $request): ?JsonResponse
    {
        $admin = $request->user();
        if ($admin instanceof AdminUser && RequirePlatformAdmin::isCampusAgent($admin)) {
            return ApiResponse::error('PLATFORM_ADMIN_REQUIRED', '该操作仅平台管理员可执行，校园代理和省市区经销商仅可查看。', 403);
        }

        return null;
    }

    private function campusId(Request $request): ?int
    {
        $campusId = $request->attributes->get('campus_database_id');

        return is_int($campusId) ? $campusId : null;
    }
}
