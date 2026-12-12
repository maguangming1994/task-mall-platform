<?php

namespace App\Modules\Talent\Services;

use App\Modules\Talent\Models\TalentGrowthLog;
use App\Modules\Talent\Models\TalentLevel;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Task\Models\TaskClaim;
use App\Modules\Task\Models\TaskSubmission;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * 达人成长积分与等级结算。
 *
 * 成长积分 = 接单任务次数 × 30 + 播放量(万) × 15 + 浏览量(万) × 8，只升不降。
 */
class TalentLevelService
{
    public function __construct(private readonly TalentNotificationService $notifications) {}

    public const SCORE_PER_TASK = 30;

    public const SCORE_PER_PLAY_10K = 15;

    public const SCORE_PER_VIEW_10K = 8;

    /** @var Collection<int, TalentLevel>|null */
    private ?Collection $enabledLevels = null;

    /** @var Collection<int, TalentLevel>|null */
    private ?Collection $allLevels = null;

    /** @var array<string,int>|null */
    private ?array $levelRankMap = null;

    /** @return Collection<int, TalentLevel> */
    public function levels(bool $enabledOnly = true): Collection
    {
        if ($enabledOnly && $this->enabledLevels !== null) {
            return $this->enabledLevels;
        }
        if (! $enabledOnly && $this->allLevels !== null) {
            return $this->allLevels;
        }
        $levels = TalentLevel::query()
            ->when($enabledOnly, fn ($query) => $query->where('enabled', true))
            ->orderBy('min_growth_score')
            ->orderBy('sort')
            ->get();

        return $enabledOnly ? ($this->enabledLevels = $levels) : ($this->allLevels = $levels);
    }

    /**
     * 等级排序号：积分门槛越高序号越大，用于「当前等级是否达到任务门槛」比较。
     */
    public function levelRank(?string $code): ?int
    {
        if ($code === null || $code === '') {
            return null;
        }
        $this->levelRankMap ??= $this->levels(false)
            ->sortBy('min_growth_score')
            ->values()
            ->mapWithKeys(fn (TalentLevel $level, int $index): array => [$level->code => $index])
            ->all();

        return $this->levelRankMap[$code] ?? null;
    }

    /**
     * 当前等级是否达到任务要求；要求为空视为不限等级。
     */
    public function levelAtLeast(?string $currentCode, ?string $requiredCode): bool
    {
        $requiredRank = $this->levelRank($requiredCode);
        if ($requiredRank === null) {
            // 配置了无法识别的等级编码时按“不满足”处理，避免脏数据绕过门槛。
            return false;
        }
        // 主档 level_code 为空（历史数据/未初始化）时，按当前启用的最低等级参与门槛比较，
        // 与达人中心 presentForProfile 的展示兜底保持一致，避免新入驻达人无法领取最低等级任务。
        if ($currentCode === null || $currentCode === '') {
            $currentCode = $this->resolveLevelCode(0);
        }
        $currentRank = $this->levelRank($currentCode);

        return $currentRank !== null && $currentRank >= $requiredRank;
    }

    public function levelName(?string $code): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }

        return $this->levels(false)->firstWhere('code', $code)?->name;
    }

    /** @return list<array<string, mixed>> */
    public function levelsPayload(): array
    {
        return $this->levels()->map(fn (TalentLevel $level) => [
            'code' => $level->code,
            'name' => $level->name,
            'min_growth_score' => $level->min_growth_score,
            'benefits' => $level->benefits ?? [],
            'sort' => $level->sort,
        ])->values()->all();
    }

    public function calculateScore(int $acceptedTaskCount, int $playCount, int $viewCount): int
    {
        $acceptedTaskCount = max(0, $acceptedTaskCount);
        $playCount = max(0, $playCount);
        $viewCount = max(0, $viewCount);

        return $acceptedTaskCount * self::SCORE_PER_TASK
            + intdiv($playCount, 10000) * self::SCORE_PER_PLAY_10K
            + intdiv($viewCount, 10000) * self::SCORE_PER_VIEW_10K;
    }

    /**
     * 按积分解析等级；传入当前等级时保证只升不降。
     */
    public function resolveLevelCode(int $score, ?string $currentCode = null): string
    {
        $levels = $this->levels();
        if ($levels->isEmpty()) {
            return $currentCode ?: 'L1';
        }

        $candidate = $levels->first();
        foreach ($levels as $level) {
            if ($score >= $level->min_growth_score) {
                $candidate = $level;
            }
        }

        if ($currentCode === null) {
            return $candidate->code;
        }
        // 当前等级可能已被后台停用，仍需参与“只升不降”比较。
        $current = $this->levels(false)->firstWhere('code', $currentCode);
        if ($current === null) {
            return $candidate->code;
        }

        return $current->min_growth_score > $candidate->min_growth_score ? $current->code : $candidate->code;
    }

    /**
     * 审核通过后按任务领取维度幂等入账，同一单只累计一次。
     */
    public function creditForClaim(TaskClaim $claim, ?TaskSubmission $submission = null): ?TalentGrowthLog
    {
        $profileId = TalentProfile::query()->where('user_id', $claim->user_id)->value('id');
        if ($profileId === null) {
            return null;
        }
        if (TalentGrowthLog::query()->where('source_type', 'task_claim')->where('source_id', $claim->id)->exists()) {
            return null;
        }

        $submission ??= TaskSubmission::query()
            ->where('task_claim_id', $claim->id)
            ->where('status', 'approved')
            ->latest('submission_no')
            ->first();

        $log = DB::transaction(function () use ($profileId, $claim, $submission): TalentGrowthLog {
            $profile = TalentProfile::query()->lockForUpdate()->findOrFail($profileId);
            $existing = TalentGrowthLog::query()
                ->where('source_type', 'task_claim')
                ->where('source_id', $claim->id)
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                return $existing;
            }

            $playDelta = max(0, (int) ($submission?->play_count ?? 0));
            $viewDelta = max(0, (int) ($submission?->view_count ?? 0));
            $acceptedBefore = (int) $profile->accepted_task_count;
            $acceptedAfter = $acceptedBefore + 1;
            $scoreBefore = $this->calculateScore($acceptedBefore, (int) $profile->total_play_count, (int) $profile->total_view_count);
            $scoreAfter = $this->calculateScore(
                $acceptedAfter,
                (int) $profile->total_play_count + $playDelta,
                (int) $profile->total_view_count + $viewDelta,
            );
            $levelBefore = $profile->level_code ?: $this->resolveLevelCode($scoreBefore);
            $levelAfter = $this->resolveLevelCode($scoreAfter, $levelBefore);
            $title = trim((string) ($claim->task_snapshot['title'] ?? ''));

            $attributes = [
                'accepted_task_count' => $acceptedAfter,
                'total_play_count' => (int) $profile->total_play_count + $playDelta,
                'total_view_count' => (int) $profile->total_view_count + $viewDelta,
                'growth_score' => $scoreAfter,
                'level_code' => $levelAfter,
            ];
            if ($levelAfter !== $levelBefore) {
                $attributes['level_updated_at'] = now();
            }
            $profile->update($attributes);

            return TalentGrowthLog::query()->create([
                'talent_profile_id' => $profile->id,
                'task_claim_id' => $claim->id,
                'task_submission_id' => $submission?->id,
                'source_type' => 'task_claim',
                'source_id' => $claim->id,
                'accepted_task_delta' => 1,
                'play_count_delta' => $playDelta,
                'view_count_delta' => $viewDelta,
                'score_delta' => max(0, $scoreAfter - $scoreBefore),
                'growth_score_after' => $scoreAfter,
                'level_code_before' => $levelBefore,
                'level_code_after' => $levelAfter,
                'remark' => $title === '' ? '任务审核通过，成长积分入账。' : '任务「'.$title.'」审核通过，成长积分入账。',
            ]);
        });

        if ($log->level_code_before !== $log->level_code_after) {
            $profile = TalentProfile::query()->find($log->talent_profile_id);
            if ($profile !== null) {
                $this->notifications->levelUpgraded($profile, (string) $log->level_code_before, (string) $log->level_code_after);
            }
        }

        return $log;
    }

    /**
     * 对账补偿：审核已通过但因瞬时故障未入账成长积分的领取单，重新走幂等入账。
     * creditForClaim 以 (source_type, source_id) 幂等，重复调用安全。
     */
    public function reconcileDue(int $limit = 100): int
    {
        $credited = 0;
        TaskClaim::query()
            ->where('status', 'approved')
            ->whereNotNull('approved_at')
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))
                ->from('talent_growth_logs')
                ->whereColumn('talent_growth_logs.source_id', 'task_claims.id')
                ->where('talent_growth_logs.source_type', 'task_claim'))
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->each(function (TaskClaim $claim) use (&$credited): void {
                try {
                    if ($this->creditForClaim($claim) !== null) {
                        $credited++;
                    }
                } catch (Throwable $exception) {
                    report($exception);
                }
            });

        return $credited;
    }

    /**
     * 按已通过任务重新校准单个达人的累计数据（只升不降）。
     *
     * 与 creditForClaim 共用主档行锁，避免批量重算读到过期等级后把并发入账的结果写回旧值；
     * 聚合积分低于当前已达成等级的积分门槛时保留当前等级，growth_score 仍记录真实积分。
     */
    public function reconcile(TalentProfile $profile): TalentProfile
    {
        if ($profile->user_id === null) {
            return $profile;
        }

        [$fresh, $levelBefore, $levelAfter] = DB::transaction(function () use ($profile): array {
            $locked = TalentProfile::query()->lockForUpdate()->findOrFail($profile->id);
            if ($locked->user_id === null) {
                return [$locked->fresh(), null, null];
            }

            $accepted = (int) TaskClaim::query()->where('user_id', $locked->user_id)->whereNotNull('approved_at')->count();
            $aggregate = TaskSubmission::query()
                ->where('user_id', $locked->user_id)
                ->where('status', 'approved')
                ->selectRaw('COALESCE(SUM(play_count), 0) as play_total, COALESCE(SUM(view_count), 0) as view_total')
                ->first();
            $play = (int) ($aggregate->play_total ?? 0);
            $view = (int) ($aggregate->view_total ?? 0);
            $score = $this->calculateScore($accepted, $play, $view);
            $levelBefore = $locked->level_code;
            // resolveLevelCode 按积分门槛取较高等级，聚合结果低于当前等级时保留当前等级。
            $level = $this->resolveLevelCode($score, $levelBefore);

            $attributes = [
                'accepted_task_count' => $accepted,
                'total_play_count' => $play,
                'total_view_count' => $view,
                'growth_score' => $score,
                'level_code' => $level,
            ];
            if ($level !== $levelBefore) {
                $attributes['level_updated_at'] = now();
            }
            $locked->update($attributes);

            return [$locked->fresh(), $levelBefore, $level];
        });

        if ($fresh !== null && $levelAfter !== null && $levelAfter !== $levelBefore) {
            $this->notifications->levelUpgraded($fresh, (string) $levelBefore, (string) $levelAfter);
        }

        return $fresh ?? $profile;
    }

    public function reconcileAll(): int
    {
        $count = 0;
        TalentProfile::query()->whereNotNull('user_id')->orderBy('id')->each(function (TalentProfile $profile) use (&$count): void {
            $this->reconcile($profile);
            $count++;
        });

        return $count;
    }

    /**
     * 达人中心等级卡片数据。
     *
     * @return array<string, mixed>
     */
    public function presentForProfile(TalentProfile $profile): array
    {
        $levels = $this->levels();
        $allLevels = $this->levels(false);
        $score = (int) $profile->growth_score;
        $levelCode = $profile->level_code ?: $this->resolveLevelCode($score);
        $current = $allLevels->firstWhere('code', $levelCode) ?? $levels->first();
        $next = $current === null
            ? null
            : $levels->first(fn (TalentLevel $level) => $level->min_growth_score > $current->min_growth_score);
        // 当前等级可能已被后台停用，仍需在等级阶梯中展示，避免回退成低等级。
        $displayLevels = $current !== null && ! $levels->contains('code', $current->code)
            ? $levels->concat([$current])->sortBy('min_growth_score')->values()
            : $levels;

        $progress = 0.0;
        if ($next !== null && $current !== null) {
            $span = max(1, $next->min_growth_score - $current->min_growth_score);
            $progress = min(100, max(0, round(($score - $current->min_growth_score) / $span * 100, 1)));
        } elseif ($current !== null) {
            $progress = 100.0;
        }

        $recent = TalentGrowthLog::query()
            ->where('talent_profile_id', $profile->id)
            ->latest('id')
            ->limit(10)
            ->get();

        return [
            'code' => $current?->code,
            'name' => $current?->name,
            'score' => $score,
            'progress_percent' => $progress,
            'next' => $next === null ? null : [
                'code' => $next->code,
                'name' => $next->name,
                'min_growth_score' => $next->min_growth_score,
                'remaining' => max(0, $next->min_growth_score - $score),
            ],
            'accepted_task_count' => (int) $profile->accepted_task_count,
            'total_play_count' => (int) $profile->total_play_count,
            'total_view_count' => (int) $profile->total_view_count,
            'breakdown' => [
                'task_score' => (int) $profile->accepted_task_count * self::SCORE_PER_TASK,
                'play_score' => intdiv((int) $profile->total_play_count, 10000) * self::SCORE_PER_PLAY_10K,
                'view_score' => intdiv((int) $profile->total_view_count, 10000) * self::SCORE_PER_VIEW_10K,
            ],
            'levels' => $displayLevels->map(fn (TalentLevel $level) => [
                'code' => $level->code,
                'name' => $level->name,
                'min_growth_score' => $level->min_growth_score,
                'benefits' => $level->benefits ?? [],
                'unlocked' => $score >= $level->min_growth_score,
                'current' => $level->code === $current?->code,
            ])->values()->all(),
            'recent_logs' => $recent->map(fn (TalentGrowthLog $log) => [
                'id' => $log->id,
                'score_delta' => $log->score_delta,
                'accepted_task_delta' => $log->accepted_task_delta,
                'play_count_delta' => $log->play_count_delta,
                'view_count_delta' => $log->view_count_delta,
                'growth_score_after' => $log->growth_score_after,
                'level_code_before' => $log->level_code_before,
                'level_code_after' => $log->level_code_after,
                'remark' => $log->remark,
                'created_at' => $log->created_at?->toIso8601String(),
            ])->values()->all(),
            'rule' => [
                'task_score' => self::SCORE_PER_TASK,
                'play_score_per_10k' => self::SCORE_PER_PLAY_10K,
                'view_score_per_10k' => self::SCORE_PER_VIEW_10K,
            ],
        ];
    }
}
