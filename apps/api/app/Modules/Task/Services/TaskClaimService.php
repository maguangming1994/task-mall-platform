<?php

namespace App\Modules\Task\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Exam\Services\ExamEligibilityService;
use App\Modules\Operations\Services\ModuleGateService;
use App\Modules\Talent\Models\TalentLevel;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Models\TalentTaskCategory;
use App\Modules\Talent\Services\TalentLevelService;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskAppeal;
use App\Modules\Task\Models\TaskClaim;
use App\Modules\Task\Models\TaskDataItem;
use App\Modules\Task\Models\TaskReview;
use App\Modules\Task\Models\TaskRewardBudget;
use App\Modules\Task\Models\TaskRewardReservation;
use App\Modules\Task\Models\TaskSubmission;
use App\Modules\Task\Models\TaskVersion;
use App\Modules\Task\Support\TaskClaimState;
use App\Modules\Task\Support\TaskCycle;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TaskClaimService
{
    /**
     * 任务关闭时需要按 existing_claim_policy 结算的在途领取状态。
     * 申诉中（appealed）与申诉终结（appeal_rejected）都必须纳入，否则任务关闭后申诉单会悬挂。
     */
    private const IN_FLIGHT_CLAIM_STATUSES = ['claimed', 'withdrawn', 'submitted', 'reviewing', 'rejected', 'appealed', 'appeal_rejected'];

    public function __construct(
        private readonly TaskDataBatchService $dataBatches,
        private readonly TaskMaterialBatchService $materialBatches,
        private readonly TaskBlacklistService $blacklists,
        private readonly ModuleGateService $modules,
        private readonly ExamEligibilityService $exams,
        private readonly TaskPublicDataEvidenceService $publicData,
        private readonly TalentLevelService $talentLevels,
        private readonly TaskRewardDeliveryService $rewards,
    ) {}

    /**
     * 达人身份是否「生效」：以主档状态为准，避免停用后 is_talent 未及时同步导致误判。
     */
    public function talentActive(?User $user, ?string $profileStatus = null): bool
    {
        if ($user === null) {
            return false;
        }
        $status = $profileStatus ?? $this->talentProfileStatus($user);
        if ($status === null) {
            // 历史数据可能只有 users.is_talent 而没有主档，按标记兜底。
            return (bool) $user->is_talent;
        }

        return $status === TalentProfile::STATUS_ACTIVE;
    }

    public function talentSuspended(?User $user, ?string $profileStatus = null): bool
    {
        if ($user === null) {
            return false;
        }
        $status = $profileStatus ?? TalentProfile::query()->where('user_id', $user->id)->value('status');

        return $status === TalentProfile::STATUS_SUSPENDED;
    }

    public function talentModuleEnabled(): bool
    {
        return $this->modules->effectiveForRequest(request(), 'module_talent');
    }

    /** @var array<string,string>|null */
    private ?array $talentCategoryMap = null;

    /** @var array<string,string>|null */
    private ?array $talentLevelMap = null;

    private function talentCategoryName(?string $code): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }
        $this->talentCategoryMap ??= TalentTaskCategory::query()->pluck('name', 'code')->all();

        return $this->talentCategoryMap[$code] ?? $code;
    }

    private function talentLevelName(?string $code): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }
        $this->talentLevelMap ??= TalentLevel::query()->pluck('name', 'code')->all();

        return $this->talentLevelMap[$code] ?? $code;
    }

    private function talentProfileStatus(?User $user): ?string
    {
        return $user === null ? null : TalentProfile::query()->where('user_id', $user->id)->first()?->claimStatus();
    }

    /** @var array<int,string|null> */
    private array $talentLevelCache = [];

    private function talentLevelCode(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }
        if (! array_key_exists($user->id, $this->talentLevelCache)) {
            $this->talentLevelCache[$user->id] = TalentProfile::query()->where('user_id', $user->id)->value('level_code');
        }

        return $this->talentLevelCache[$user->id];
    }

    /** @return array<int,array<string,mixed>> */
    public function hall(array $filters = [], ?User $user = null, bool $includeTalentOnly = false): array
    {
        // 圈内任务只在圈子壳展示，不进入学校任务大厅。
        $tasks = Task::query()->where('status', 'published')->whereNull('circle_id')->latest('published_at')->get();
        $profileStatus = $this->talentProfileStatus($user);
        $moduleEnabled = $this->talentModuleEnabled();
        $userClaims = $user === null
            ? collect()
            : TaskClaim::query()->where('user_id', $user->id)->whereIn('task_id', $tasks->pluck('id'))->get();

        return $tasks
            ->map(fn (Task $task) => $this->publicTask($task, false, $user, $userClaims, $profileStatus, $moduleEnabled))
            ->filter(function (array $task) use ($filters, $moduleEnabled, $profileStatus, $includeTalentOnly): bool {
                if ($task['visibility'] !== 'public') {
                    return false;
                }
                // 达人专属任务：达人模块关闭或达人被停用时完全隐藏；其余人可见但锁定。
                if (($task['talent_only'] ?? false) && (! $moduleEnabled || $profileStatus === TalentProfile::STATUS_SUSPENDED)) {
                    return false;
                }
                // 任务大厅默认不混入达人专属任务，仅达人中心等显式包含时返回。
                if (! $includeTalentOnly && ($task['talent_only'] ?? false)) {
                    return false;
                }
                if (($filters['category'] ?? null) && $task['category'] !== $filters['category']) {
                    return false;
                }
                if (($filters['participation_mode'] ?? null) && $task['participation_mode'] !== $filters['participation_mode']) {
                    return false;
                }
                if (($filters['task_type'] ?? null) && $task['task_type'] !== $filters['task_type']) {
                    return false;
                }
                if (($filters['talent_category'] ?? null) && ($task['talent_category_code'] ?? null) !== $filters['talent_category']) {
                    return false;
                }
                // 等级筛选：只展示在所选等级下可领取的任务（未设置门槛的任务始终可见）。
                if (! empty($filters['level_code'])) {
                    $selectedRank = $this->talentLevels->levelRank($filters['level_code']);
                    $requiredRank = $this->talentLevels->levelRank($task['min_level_code'] ?? null);
                    if ($selectedRank !== null && $requiredRank !== null && $requiredRank > $selectedRank) {
                        return false;
                    }
                }
                if (($filters['reward_type'] ?? null) && ! collect($task['rewards'])->contains('type', $filters['reward_type'])) {
                    return false;
                }
                if (($filters['keyword'] ?? null) && ! str_contains(mb_strtolower($task['title'].' '.($task['description_text'] ?? strip_tags($task['description']))), mb_strtolower($filters['keyword']))) {
                    return false;
                }
                if (($filters['claimable_only'] ?? false) && ! $task['can_claim']) {
                    return false;
                }

                return true;
            })->values()->all();
    }

    /**
     * 达人专属任务：供达人中心在 module_tasks 开启时展示，只返回当前达人可参与的专属任务。
     *
     * @return array<int,array<string,mixed>>
     */
    public function talentExclusiveTasks(User $user): array
    {
        if (! $this->talentModuleEnabled() || ! $this->talentActive($user)) {
            return [];
        }

        return array_values(array_filter(
            $this->hall([], $user, true),
            fn (array $task): bool => (bool) ($task['talent_only'] ?? false),
        ));
    }

    private function canReceive(Task $task, array $content, ?User $user): bool
    {
        if (($content['dispatch_mode'] ?? 'public') === 'public') {
            return true;
        }
        if (! $user) {
            return false;
        }
        $listed = in_array($user->public_id, $content['assignee_ids'] ?? [], true);
        if (($content['dispatch_accept'] ?? '') !== 'confirm') {
            return $listed;
        }

        return ! DispatchAudience::declined($task, $user) && ($listed || DB::table('task_invitation_declines')
            ->where('task_id', $task->id)->where('replacement_id', $user->id)->exists());
    }

    /** @return array<string,mixed> */
    public function publicTask(
        Task $task,
        bool $recordView = false,
        ?User $user = null,
        ?Collection $userClaims = null,
        ?string $talentProfileStatus = null,
        ?bool $moduleEnabled = null,
    ): array {
        if ($task->status !== 'published' || $task->published_version_no === null) {
            throw ValidationException::withMessages(['task' => ['任务当前不可公开访问。']]);
        }
        $version = TaskVersion::query()->where('task_id', $task->id)->where('version_no', $task->published_version_no)->firstOrFail();
        $content = $version->content;
        if (! $this->canReceive($task, $content, $user)) {
            return ['visibility' => 'restricted'];
        }
        $publicContent = Arr::except($content, ['assignee_ids', 'reward_budgets', 'virtual_view_count', 'publisher_display_name', 'publisher_avatar_url', 'publisher_credit_score']);
        $virtualViewCount = max(0, (int) ($content['virtual_view_count'] ?? 0));
        $viewCount = (int) $task->view_count;
        if ($recordView && ($publicContent['visibility'] ?? null) === 'public') {
            Task::query()->whereKey($task->id)->increment('view_count');
            $viewCount++;
        }
        $budgets = TaskRewardBudget::query()->where('task_version_id', $version->id)->get();
        $remaining = $this->remainingSlots($budgets);
        $batchRemaining = $this->dataBatches->availableCount($version);
        if ($batchRemaining !== null) {
            $remaining = min($remaining, $batchRemaining);
        }
        $materialRemaining = $this->materialBatches->availableCount($version);
        if ($materialRemaining !== null) {
            $remaining = min($remaining, $materialRemaining);
        }
        $active = TaskClaim::query()->where('task_id', $task->id)->where('slot_status', 'reserved')->count();
        $successful = TaskClaim::query()->where('task_id', $task->id)->where('slot_status', 'consumed')->count();
        $completedClaims = TaskClaim::query()->where('task_id', $task->id)->whereNotNull('approved_at')->with('submissions')->get();
        $completionSamples = $completedClaims->map(function (TaskClaim $claim): ?float {
            $submission = $claim->submissions->whereNotNull('submitted_at')->sortBy('submitted_at')->first();
            if ($submission === null) {
                return null;
            }

            return $submission->submitted_at->diffInMinutes($claim->progress_started_at ?? $claim->created_at);
        })->filter(fn (?float $minutes) => $minutes !== null);
        $reviewSamples = TaskReview::query()
            ->join('task_claims', 'task_claims.id', '=', 'task_reviews.task_claim_id')
            ->join('task_submissions', 'task_submissions.id', '=', 'task_reviews.task_submission_id')
            ->where('task_claims.task_id', $task->id)
            ->whereNotNull('task_reviews.reviewed_at')
            ->whereNotNull('task_submissions.submitted_at')
            ->get(['task_reviews.reviewed_at', 'task_submissions.submitted_at'])
            ->map(fn ($review): float => CarbonImmutable::parse($review->reviewed_at)->diffInMinutes(CarbonImmutable::parse($review->submitted_at)));
        $reviewedClaimCount = TaskReview::query()
            ->join('task_claims', 'task_claims.id', '=', 'task_reviews.task_claim_id')
            ->where('task_claims.task_id', $task->id)
            ->distinct('task_reviews.task_claim_id')
            ->count('task_reviews.task_claim_id');
        $now = CarbonImmutable::now();
        $cycle = TaskCycle::resolve((string) $content['task_type'], $now);
        if (! empty($content['account_batch']) && isset($content['reward_quota_per_cycle'])) {
            $used = TaskClaim::query()->where('task_id', $task->id)->where('cycle_key', $cycle['key'])
                ->whereIn('slot_status', ['reserved', 'consumed'])->count();
            $remaining = min($remaining, max(0, (int) $content['reward_quota_per_cycle'] - $used));
        }
        $started = CarbonImmutable::parse($content['claim_starts_at'])->lte($now);
        $notEnded = CarbonImmutable::parse($content['claim_ends_at'])->gte($now);
        $userClaimable = $content['participation_mode'] !== 'auto_enroll';

        $campusPublisherName = trim((string) ($content['publisher_display_name'] ?? ''));
        $talentOnly = (bool) ($content['talent_only'] ?? false);
        $talentActive = $talentOnly ? $this->talentActive($user, $talentProfileStatus) : true;
        $eligibility = $this->claimEligibility(
            $task,
            $content,
            $cycle,
            $remaining,
            $started,
            $notEnded,
            $userClaimable,
            $talentActive,
            $talentOnly,
            $user,
            $userClaims,
            $talentProfileStatus,
        );

        // 阶段控制：发布人昵称/头像/认证标识在接单前必须隐藏，用模糊代称展示；素材包隐藏与否由任务主配置。
        $hasClaimed = $this->hasActiveClaim($task, $user, $userClaims);
        $materialPackVisible = $hasClaimed || ! (bool) ($content['hide_material_pack_before_claim'] ?? false);
        if (! $materialPackVisible) {
            $publicContent = $this->redactMaterialPack($publicContent);
        }
        $keyInfoHint = $materialPackVisible ? null : '接单后可查看任务素材包。';
        $realPublisherName = $campusPublisherName !== '' ? $campusPublisherName : '平台任务运营';

        return [
            'id' => $task->public_id, ...$publicContent,
            'talent_only' => (bool) ($content['talent_only'] ?? false),
            'talent_category_code' => $content['talent_category_code'] ?? null,
            'talent_category_name' => $this->talentCategoryName($content['talent_category_code'] ?? null),
            'min_level_code' => $content['min_level_code'] ?? null,
            'min_level_name' => $this->talentLevelName($content['min_level_code'] ?? null),
            'viewer_stage' => $hasClaimed ? 'claimed' : ($user === null ? 'guest' : 'unclaimed'),
            'key_info_visible' => $hasClaimed && $materialPackVisible,
            'key_info_hint' => $keyInfoHint,
            'publisher' => [
                // 接单前不下发真实 ID，避免通过公开 ID 反查发布方。
                'id' => $hasClaimed && $campusPublisherName !== '' ? DB::table('admin_users')->where('id', $task->created_by_admin_id)->value('public_id') : null,
                'publisher_type' => $campusPublisherName !== '' ? 'campus_user' : 'platform_admin',
                'display_name' => $hasClaimed ? $realPublisherName : $this->publisherAlias($content, $campusPublisherName),
                'verification_status' => $hasClaimed ? 'verified' : 'hidden',
                'publisher_badge' => $hasClaimed ? ($campusPublisherName !== '' ? '校园认证' : '平台发布') : null,
                'avatar_url' => $hasClaimed ? ($content['publisher_avatar_url'] ?? null) : null,
                'credit_score' => $hasClaimed && isset($content['publisher_credit_score']) ? (int) $content['publisher_credit_score'] : null,
                // 模糊态：前端据此隐藏认证徽标并展示「接单后可见完整信息」。
                'masked' => ! $hasClaimed,
            ],
            'publisher_hidden' => ! $hasClaimed,
            'material_pack_hidden' => ! $materialPackVisible,
            'status' => $task->status, 'published_at' => $task->published_at?->toIso8601String(), 'historical_claim_count' => TaskClaim::query()->where('task_id', $task->id)->count(),
            'is_platform_wide' => (bool) $task->is_platform_wide,
            'active_reservation_count' => $active, 'successful_reward_count' => $successful, 'remaining_reward_slots' => $remaining,
            'account_batch' => $content['account_batch'] ?? [],
            'cycle_key' => $cycle['key'],
            'completed_user_count' => $completedClaims->count(),
            'pass_rate_percent' => $reviewedClaimCount === 0 ? null : (int) round($completedClaims->count() / $reviewedClaimCount * 100),
            'average_completion_minutes' => $completionSamples->isEmpty() ? null : (int) round($completionSamples->average()),
            'average_review_minutes' => $reviewSamples->isEmpty() ? null : (int) round($reviewSamples->average()),
            'view_count' => $viewCount + $virtualViewCount,
            'current_cycle' => [
                'key' => $cycle['key'],
                'starts_at' => $cycle['starts_at']?->toIso8601String(),
                'ends_at' => $cycle['ends_at']?->toIso8601String(),
                'progress_target' => max(1, (int) ($content['progress_target'] ?? 1)),
                'progress_event_type' => $content['progress_event_type'] ?? null,
            ],
            'eligibility' => [
                'status' => $eligibility['can_claim'] ? 'eligible' : 'ineligible',
                'message' => $eligibility['message'] ?? '领取时将重新校验账号、周期、名额和全部奖励预算。',
            ],
            'can_claim' => $eligibility['can_claim'],
            'claim_unavailable_reason' => $eligibility['reason'],
            'claim_block_message' => $eligibility['message'],
            'training' => $eligibility['training'] ?? null,
            'requires_talent' => $talentOnly,
            'talent_module_enabled' => $moduleEnabled ?? $this->talentModuleEnabled(),
            'can_report' => true, 'placements' => [], 'current_published_version' => $version->version_no,
        ];
    }

    /**
     * 列表与详情共用的个性化领取资格判定。
     *
     * 用户应在看到「我要接单」之前就得到真实结论，因此这里按「时间 → 达人资格 → 账号 →
     * 手机/学校 → 黑名单 → 本周期已领 → 周期/总名额」的顺序逐项判定，并返回可解释原因。
     *
     * @param  array<string,mixed>  $content
     * @param  array<string,mixed>  $cycle
     * @return array{can_claim:bool,reason:?string,message:?string}
     */
    private function claimEligibility(
        Task $task,
        array $content,
        array $cycle,
        int $remaining,
        bool $started,
        bool $notEnded,
        bool $userClaimable,
        bool $talentActive,
        bool $talentOnly,
        ?User $user,
        ?Collection $userClaims,
        ?string $talentProfileStatus = null,
    ): array {
        if (! $started) {
            return $this->blockClaim('not_started', '领取尚未开始，请留意开放时间。');
        }
        if (! $notEnded) {
            return $this->blockClaim('ended', '领取已结束。');
        }
        if ($talentOnly && ! $talentActive) {
            return $this->blockClaim('talent_required', '该任务为达人专属，完成达人认证后可解锁。');
        }
        if (! $userClaimable) {
            return $this->blockClaim('ineligible', '该任务由系统自动加入，无需手动领取。');
        }
        if ($user === null) {
            return $this->blockClaim('login_required', '登录后可领取任务。');
        }
        if ($user->status !== 'active') {
            return $this->blockClaim('account_disabled', '账号已停用，暂不可领取任务。');
        }
        if ($user->phone_verified_at === null) {
            return $this->blockClaim('phone_unverified', '请先绑定并验证手机号。');
        }
        if ($this->blacklists->isBlacklisted($user)) {
            return $this->blockClaim('blacklisted', '该账号已被限制领取任务，请联系平台管理员。');
        }

        // 最低参与等级：未设置门槛的任务不受影响；设置后必须同时满足达人身份与等级要求。
        $minLevelCode = trim((string) ($content['min_level_code'] ?? ''));
        if ($minLevelCode !== '') {
            $levelName = $this->talentLevels->levelName($minLevelCode);
            $levelLabel = rtrim('Lv.'.preg_replace('/^L/i', '', $minLevelCode).' '.($levelName ?? ''));
            if (! $this->talentActive($user, $talentProfileStatus)) {
                return $this->blockClaim('level_required', "该任务要求 {$levelLabel} 及以上，完成达人认证并达到等级后可领取。");
            }
            if (! $this->talentLevels->levelAtLeast($this->talentLevelCode($user), $minLevelCode)) {
                return $this->blockClaim('level_required', "当前等级不足，该任务要求 {$levelLabel} 及以上。");
            }
        }

        $claims = $this->userTaskClaims($task, $user, $userClaims);
        if (in_array($content['dispatch_accept'] ?? '', ['direct', 'confirm'], true) && $claims->isNotEmpty()) {
            return $this->blockClaim('already_claimed_cycle', '本次指派已接单。');
        }
        $cycleKey = (string) $cycle['key'];
        if ($claims->where('cycle_key', $cycleKey)->count() >= ($content['account_batch']['limit'] ?? 1)) {
            return $this->blockClaim('already_claimed_cycle', '本周期已领取过该任务，取消后也不能重新领取。');
        }
        $cycleLimit = $content['reward_quota_per_cycle'] ?? null;
        if ($cycleLimit !== null) {
            $used = $claims
                ->where('cycle_key', $cycleKey)
                ->whereIn('slot_status', ['reserved', 'consumed'])
                ->count();
            if ($used >= (int) $cycleLimit) {
                return $this->blockClaim('cycle_quota_exhausted', '本周期奖励名额已满，下个周期再来。');
            }
        }
        if ($remaining < 1) {
            return $this->blockClaim('quota_exhausted', '任务名额已满。');
        }

        $training = $this->exams->check($user, (string) ($content['category'] ?? ''), $user->campus_id);
        if ($training['required'] && ! $training['passed']) {
            return [
                'can_claim' => false,
                'reason' => 'training_required',
                'message' => $training['message'],
                'training' => $training,
            ];
        }

        return ['can_claim' => true, 'reason' => null, 'message' => null, 'training' => $training];
    }

    /** @return array{can_claim:bool,reason:string,message:string} */
    private function blockClaim(string $reason, string $message): array
    {
        return ['can_claim' => false, 'reason' => $reason, 'message' => $message];
    }

    /** @return Collection<int,TaskClaim> */
    private function userTaskClaims(Task $task, User $user, ?Collection $userClaims): Collection
    {
        if ($userClaims !== null) {
            return $userClaims->where('task_id', $task->id)->values();
        }

        return TaskClaim::query()->where('task_id', $task->id)->where('user_id', $user->id)->get();
    }

    /**
     * 是否存在有效接单记录；已取消/已过期视为未接单。
     */
    private function hasActiveClaim(Task $task, ?User $user, ?Collection $userClaims): bool
    {
        if ($user === null) {
            return false;
        }

        return $this->userTaskClaims($task, $user, $userClaims)
            ->contains(fn (TaskClaim $claim): bool => ! in_array($claim->status, ['cancelled', 'expired'], true));
    }

    /**
     * 未接单时对外展示的发布人模糊代称。
     *
     * 任务主可自定义（例如「蜜雪冰城」→「某知名奶茶」）；未设置时按发布来源兜底，
     * 避免真实品牌名、头像与认证标识在接单前泄露。
     *
     * @param  array<string, mixed>  $content
     */
    private function publisherAlias(array $content, string $campusPublisherName): string
    {
        $alias = trim((string) ($content['publisher_alias'] ?? ''));
        if ($alias !== '') {
            return $alias;
        }

        return $campusPublisherName !== '' ? '某校园任务主' : '某知名品牌方';
    }

    /**
     * 移除任务素材包：步骤示例图 / 示例视频 / 外链 / 复制口令，以及附件集合。
     *
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    private function redactMaterialPack(array $content): array
    {
        foreach (['materials', 'material_pack', 'attachments', 'reference_images'] as $key) {
            if (array_key_exists($key, $content)) {
                $content[$key] = [];
            }
        }

        $steps = $content['steps'] ?? null;
        if (is_array($steps)) {
            $content['steps'] = array_map(function ($step) {
                if (! is_array($step)) {
                    return $step;
                }
                $step['example_image_url'] = null;
                $step['example_video_url'] = null;
                $step['link_url'] = null;
                $step['copy_text'] = null;

                return $step;
            }, $steps);
        }

        return $content;
    }

    /** 供系统自动报名前预判等级门槛，避免不满足条件时抛异常中断外部事件。 */
    public function levelRequirementMet(User $user, Task $task): bool
    {
        if ($task->published_version_no === null) {
            return false;
        }
        $content = TaskVersion::query()
            ->where('task_id', $task->id)
            ->where('version_no', $task->published_version_no)
            ->value('content');
        $minLevelCode = trim((string) (is_array($content) ? ($content['min_level_code'] ?? '') : ''));

        return $minLevelCode === ''
            || ($this->talentActive($user) && $this->talentLevels->levelAtLeast($this->talentLevelCode($user), $minLevelCode));
    }

    public function claim(User $user, Task $task, string $idempotencyKey, string $source = 'user', ?object $account = null, ?string $batch = null, ?int $batchPosition = null): TaskClaim
    {
        $hash = $this->fingerprint('task-claim:'.$user->id.':'.$task->id.':'.$idempotencyKey);
        $existing = TaskClaim::query()->where('claim_idempotency_key_hash', $hash)->first();
        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($user, $task, $hash, $source, $account, $batch, $batchPosition): TaskClaim {
            $lockedTask = Task::query()->lockForUpdate()->findOrFail($task->id);
            // 同键请求可能在本次等待任务锁时已完成。
            $existing = TaskClaim::query()->where('claim_idempotency_key_hash', $hash)->first();
            if ($existing !== null) {
                return $existing;
            }
            if ($lockedTask->status !== 'published' || $lockedTask->published_version_no === null) {
                throw ValidationException::withMessages(['task' => ['任务当前不可领取。']]);
            }
            if ($user->status !== 'active' || $user->phone_verified_at === null) {
                throw ValidationException::withMessages(['user' => ['领取任务前需要启用账号并绑定已验证手机号。']]);
            }
            if ($source === 'user' && $this->blacklists->isBlacklisted($user)) {
                throw ValidationException::withMessages(['user' => ['该账号已被限制领取任务，请联系平台管理员。']]);
            }
            $version = TaskVersion::query()->where('task_id', $lockedTask->id)->where('version_no', $lockedTask->published_version_no)->firstOrFail();
            $content = $version->content;
            if (! $this->canReceive($lockedTask, $content, $user)) {
                throw ValidationException::withMessages(['task' => ['该任务仅限指定用户领取。']]);
            }
            unset($content['assignee_ids']);
            $this->exams->assertQualified($user, (string) ($content['category'] ?? ''), $user->campus_id);
            if ((bool) ($content['talent_only'] ?? false)) {
                if (! $this->talentModuleEnabled()) {
                    throw ValidationException::withMessages(['task' => ['达人模块未开放，暂不可领取达人专属任务。']]);
                }
                if (! $this->talentActive($user)) {
                    throw ValidationException::withMessages(['task' => ['该任务仅限正常状态的达人领取，停用达人无法领取。']]);
                }
            }
            $minLevelCode = trim((string) ($content['min_level_code'] ?? ''));
            if ($minLevelCode !== '') {
                if (! $this->talentActive($user)) {
                    throw ValidationException::withMessages(['task' => ['该任务设置了参与等级，完成达人认证并达到等级后才可领取。']]);
                }
                if (! $this->talentLevels->levelAtLeast($this->talentLevelCode($user), $minLevelCode)) {
                    $levelName = $this->talentLevels->levelName($minLevelCode);
                    $levelLabel = rtrim('Lv.'.preg_replace('/^L/i', '', $minLevelCode).' '.($levelName ?? ''));
                    throw ValidationException::withMessages(['task' => ["当前等级不足，该任务要求 {$levelLabel} 及以上。"]]);
                }
            }
            $mode = $content['participation_mode'];
            if (($source === 'user' && ! in_array($mode, ['claim_and_submit', 'claim_and_auto_verify'], true)) || ($source === 'system' && $mode !== 'auto_enroll')) {
                throw ValidationException::withMessages(['task' => ['该参与方式不允许当前领取动作。']]);
            }
            $now = CarbonImmutable::now();
            if (CarbonImmutable::parse($content['claim_starts_at'])->gt($now) || CarbonImmutable::parse($content['claim_ends_at'])->lt($now)) {
                throw ValidationException::withMessages(['task' => ['当前不在领取时间内。']]);
            }
            $cycle = TaskCycle::resolve((string) $content['task_type'], $now);
            $cycleKey = $cycle['key'];
            $rule = $content['account_batch'] ?? [];
            if ((! empty($rule)) !== ($account !== null)) {
                throw ValidationException::withMessages(['task' => ['请按任务要求选择平台账号。']]);
            }
            if (in_array($content['dispatch_accept'] ?? '', ['direct', 'confirm'], true)
                && TaskClaim::query()->where('task_id', $lockedTask->id)->where('user_id', $user->id)->exists()) {
                throw ValidationException::withMessages(['task' => ['本次指派已接单。']]);
            }
            $sameCycle = TaskClaim::query()->where('task_id', $lockedTask->id)->where('user_id', $user->id)->where('cycle_key', $cycleKey);
            if ($sameCycle->count() >= ($rule['limit'] ?? 1) || ($account !== null && $sameCycle->where('task_account_id', $account->id)->exists())) {
                throw ValidationException::withMessages(['task' => ['本周期已经领取过，取消后也不能重新领取。']]);
            }
            $cycleLimit = $content['reward_quota_per_cycle'] ?? null;
            if ($cycleLimit !== null && TaskClaim::query()->where('task_id', $lockedTask->id)->where('cycle_key', $cycleKey)->whereIn('slot_status', ['reserved', 'consumed'])->count() >= $cycleLimit) {
                throw ValidationException::withMessages(['task' => ['本周期奖励名额已满。']]);
            }
            $budgets = TaskRewardBudget::query()->where('task_version_id', $version->id)->orderBy('id')->lockForUpdate()->get();
            if ($budgets->isEmpty() || $this->remainingSlots($budgets) < 1) {
                throw ValidationException::withMessages(['task' => ['任务名额或奖励预算已用尽。']]);
            }
            $deadline = $now->addHours((int) $content['completion_window_hours']);
            $globalDeadline = CarbonImmutable::parse($content['submit_ends_at']);
            if ($globalDeadline->lt($deadline)) {
                $deadline = $globalDeadline;
            }
            if ($cycle['ends_at'] !== null && $cycle['ends_at']->lt($deadline)) {
                $deadline = $cycle['ends_at'];
            }
            $claim = TaskClaim::query()->create([
                'task_id' => $lockedTask->id, 'task_version_id' => $version->id, 'user_id' => $user->id,
                'enrollment_source' => $source, 'cycle_key' => $cycleKey,
                ...($account !== null ? ['task_account_id' => $account->id, 'batch_ref' => $batch] : []),
                'cycle_starts_at' => $cycle['starts_at'], 'cycle_ends_at' => $cycle['ends_at'],
                'task_snapshot' => ['task_id' => $lockedTask->public_id, 'version_no' => $version->version_no, ...$content,
                    ...($batch ? ['batch_position' => $batchPosition] : []),
                    'selected_account' => $account ? ['id' => $account->public_id, 'platform' => $account->platform, 'nickname' => $account->nickname, 'handle' => $account->handle] : null],
                'execution_status' => TaskClaimState::EXECUTION_RESERVED, 'review_status' => null,
                'progress_current' => 0, 'progress_target' => max(1, (int) ($content['progress_target'] ?? 1)),
                'completion_deadline_at' => $deadline, 'claim_idempotency_key_hash' => $hash,
            ]);
            $this->dataBatches->allocateForClaim($claim, $version);
            $this->materialBatches->allocateForClaim($claim, $version);
            foreach ($budgets as $budget) {
                $available = $budget->locked_amount - $budget->reserved_amount - $budget->issued_amount - $budget->released_amount;
                if ($available < $budget->unit_amount) {
                    throw ValidationException::withMessages(['task' => ['一个或多个奖励组件预算不足。']]);
                }
                $budget->update(['reserved_amount' => $budget->reserved_amount + $budget->unit_amount, 'version' => $budget->version + 1]);
                TaskRewardReservation::query()->create([
                    'task_claim_id' => $claim->id, 'task_reward_budget_id' => $budget->id,
                    'reward_sequence' => $budget->reward_sequence, 'asset_type' => $budget->asset_type, 'amount' => $budget->unit_amount,
                    'idempotency_key_hash' => $this->fingerprint('reservation:'.$claim->id.':'.$budget->reward_sequence), 'reserved_at' => now(),
                ]);
            }
            $this->recordChange($claim, null, 'claimed', $source === 'user' ? 'claim' : 'auto_enroll', '成功占用名额并预留全部奖励。', $source, $user->id, $hash);

            return $claim->fresh('reservations');
        });
    }

    public function cancel(User $user, TaskClaim $claim, string $reason, string $idempotencyKey): TaskClaim
    {
        $hash = $this->fingerprint('task-claim-cancel:'.$claim->id.':'.$idempotencyKey);
        if (DB::table('task_claim_status_changes')->where('idempotency_key_hash', $hash)->exists()) {
            return $claim->fresh();
        }

        return DB::transaction(function () use ($user, $claim, $reason, $hash): TaskClaim {
            $locked = TaskClaim::query()->where('user_id', $user->id)->lockForUpdate()->findOrFail($claim->id);
            // 在领取记录锁内复核，避免并发重试被误判为二次取消。
            if (DB::table('task_claim_status_changes')->where('task_claim_id', $locked->id)
                ->where('idempotency_key_hash', $hash)->exists()) {
                return $locked->fresh('reservations');
            }
            if ($locked->status !== 'claimed' || $locked->progress_started_at !== null || $locked->submission_count > 0 || $locked->cancel_count >= 1) {
                throw ValidationException::withMessages(['claim' => ['当前用户任务不能取消。']]);
            }
            $this->releaseReservations($locked);
            $this->dataBatches->releaseForClaim($locked);
            $this->materialBatches->releaseForClaim($locked, 'user_cancel');
            $locked->update(['status' => 'cancelled', 'execution_status' => TaskClaimState::EXECUTION_ABANDONED, 'review_status' => TaskClaimState::REVIEW_VOIDED, 'slot_status' => 'released', 'cancel_count' => $locked->cancel_count + 1, 'cancelled_at' => now()]);
            $this->recordChange($locked, 'claimed', 'cancelled', 'cancel', $reason, 'user', $user->id, $hash);

            return $locked->fresh('reservations');
        });
    }

    public function cancelByAdmin(AdminUser $admin, TaskClaim $claim, string $reason, string $idempotencyKey): TaskClaim
    {
        $hash = $this->fingerprint('task-claim-admin-cancel:'.$claim->id.':'.$idempotencyKey);
        if (DB::table('task_claim_status_changes')->where('idempotency_key_hash', $hash)->exists()) {
            return $claim->fresh();
        }

        return DB::transaction(function () use ($admin, $claim, $reason, $hash): TaskClaim {
            $locked = TaskClaim::query()->lockForUpdate()->findOrFail($claim->id);
            if (! in_array($locked->status, ['claimed', 'withdrawn', 'submitted', 'reviewing', 'rejected'], true)) {
                throw ValidationException::withMessages(['claim' => ['当前任务状态不允许后台取消。']]);
            }
            $from = $locked->status;
            // 后台取消后，待审核/审核中的提交立即退出审核队列并失去审核占用。
            // 提交状态用 cancelled 与用户主动撤回（withdrawn）区分，避免用户端误显示「已撤回」。
            TaskSubmission::query()
                ->where('task_claim_id', $locked->id)
                ->whereIn('status', ['submitted', 'reviewing'])
                ->update([
                    'status' => 'cancelled', 'withdrawn_at' => now(),
                    'reviewer_admin_id' => null, 'review_assigned_at' => null, 'review_lock_expires_at' => null,
                ]);
            $this->releaseReservations($locked);
            $this->dataBatches->releaseForClaim($locked);
            $this->materialBatches->releaseForClaim($locked, 'admin_cancel');
            $locked->update([
                'status' => 'cancelled', 'execution_status' => TaskClaimState::EXECUTION_TERMINATED,
                'review_status' => TaskClaimState::REVIEW_VOIDED, 'slot_status' => 'released', 'cancelled_at' => now(),
            ]);
            $this->recordChange($locked, $from, 'cancelled', 'admin_cancel', $reason, 'admin', $admin->id, $hash);

            return $locked->fresh('reservations');
        });
    }

    /**
     * 后台关闭任务时，按 existing_claim_policy 结算在途领取记录，避免死单与资金锁死。
     *
     * - continue：不处理，已领取用户按原截止时间继续履约（保持现状）。
     * - terminate_without_compensation：终止在途领取，释放奖励预留与名额，不发奖。
     * - terminate_with_compensation：终止在途领取并视为通过，发放预留奖励作为补偿。
     *
     * 申诉中的领取同样属于在途：任务关闭后申诉单不能悬挂，必须与其领取记录一并终结。
     *
     * @return array<int, int> 受影响的用户 ID（用于通知）
     */
    public function settleInFlightForClosedTask(Task $task, AdminUser $admin, string $policy, string $reason, string $idempotencyKey): array
    {
        if ($policy === 'continue') {
            return [];
        }
        $compensate = $policy === 'terminate_with_compensation';
        $affected = [];
        $compensatedClaimIds = [];

        TaskClaim::query()
            ->where('task_id', $task->id)
            ->where('slot_status', '!=', 'released')
            ->whereIn('status', self::IN_FLIGHT_CLAIM_STATUSES)
            ->orderBy('id')
            ->get(['id', 'user_id', 'status'])
            ->each(function (TaskClaim $claim) use ($admin, $reason, $idempotencyKey, $compensate, &$affected, &$compensatedClaimIds): void {
                DB::transaction(function () use ($claim, $admin, $reason, $idempotencyKey, $compensate, &$affected, &$compensatedClaimIds): void {
                    $locked = TaskClaim::query()->lockForUpdate()->findOrFail($claim->id);
                    if ($locked->slot_status === 'released' || ! in_array($locked->status, self::IN_FLIGHT_CLAIM_STATUSES, true)) {
                        return;
                    }
                    $from = $locked->status;
                    // 终止时把待审核/审核中的提交立即移出审核队列。
                    TaskSubmission::query()
                        ->where('task_claim_id', $locked->id)
                        ->whereIn('status', ['submitted', 'reviewing'])
                        ->update([
                            'status' => 'cancelled', 'withdrawn_at' => now(),
                            'reviewer_admin_id' => null, 'review_assigned_at' => null, 'review_lock_expires_at' => null,
                        ]);
                    // 未处理的申诉单随任务关闭终结，避免申诉队列里长期悬挂。
                    TaskAppeal::query()
                        ->where('task_claim_id', $locked->id)
                        ->where('status', 'submitted')
                        ->update([
                            'status' => 'cancelled', 'decision' => 'cancelled', 'result_reason' => $reason,
                            'reviewer_admin_id' => $admin->id, 'reviewed_at' => now(), 'updated_at' => now(),
                        ]);
                    if ($compensate) {
                        $locked->update([
                            'status' => 'approved', 'execution_status' => TaskClaimState::EXECUTION_COMPLETED,
                            'review_status' => TaskClaimState::REVIEW_APPROVED, 'slot_status' => 'consumed', 'approved_at' => now(),
                        ]);
                        $this->recordChange($locked, $from, 'approved', 'close_compensate', $reason, 'admin', $admin->id, $this->fingerprint('task-close-compensate:'.$locked->id.':'.$idempotencyKey));
                        $this->materialBatches->consumeForClaim($locked);
                        $compensatedClaimIds[] = $locked->id;
                    } else {
                        $this->releaseReservations($locked);
                        $this->dataBatches->releaseForClaim($locked);
                        $this->materialBatches->releaseForClaim($locked, 'task_closed');
                        $locked->update([
                            'status' => 'cancelled', 'execution_status' => TaskClaimState::EXECUTION_TERMINATED,
                            'review_status' => TaskClaimState::REVIEW_VOIDED, 'slot_status' => 'released', 'cancelled_at' => now(),
                        ]);
                        $this->recordChange($locked, $from, 'cancelled', 'close_terminate', $reason, 'admin', $admin->id, $this->fingerprint('task-close-terminate:'.$locked->id.':'.$idempotencyKey));
                    }
                    $affected[] = $locked->user_id;
                });
            });

        if ($compensate && $compensatedClaimIds !== []) {
            // 奖励发放放在事务外，复用失败重试机制；仅对本次补偿的领取记录发奖。
            TaskClaim::query()->whereIn('id', $compensatedClaimIds)
                ->orderBy('id')->get()
                ->each(fn (TaskClaim $claim) => $this->rewards->deliverForClaim($claim));
        }

        return array_values(array_unique($affected));
    }

    public function expireDue(): int
    {
        $count = 0;
        TaskClaim::query()->whereIn('status', ['claimed', 'withdrawn'])->where('completion_deadline_at', '<=', now())->eachById(function (TaskClaim $claim) use (&$count): void {
            DB::transaction(function () use ($claim, &$count): void {
                $locked = TaskClaim::query()->lockForUpdate()->findOrFail($claim->id);
                if (! in_array($locked->status, ['claimed', 'withdrawn'], true)
                    || $locked->completion_deadline_at->isFuture() || $locked->hasOutstandingRejection()) {
                    return;
                }
                $from = $locked->status;
                $hash = $this->fingerprint('task-claim-expire:'.$locked->id);
                $this->releaseReservations($locked);
                $this->dataBatches->releaseForClaim($locked);
                $this->materialBatches->releaseForClaim($locked, 'claim_expired');
                $locked->update(['status' => 'expired', 'execution_status' => TaskClaimState::EXECUTION_EXPIRED, 'review_status' => TaskClaimState::REVIEW_VOIDED, 'slot_status' => 'released']);
                $this->recordChange($locked, $from, 'expired', 'expire', '超过实际完成期限，系统释放名额和奖励预留。', 'system', null, $hash);
                $count++;
            });
        });

        return $count;
    }

    public function releaseAfterFinalRejection(TaskClaim $claim, string $reason, string $eventKey): TaskClaim
    {
        return DB::transaction(function () use ($claim, $reason, $eventKey): TaskClaim {
            $locked = TaskClaim::query()->lockForUpdate()->findOrFail($claim->id);
            if ($locked->slot_status === 'released') {
                return $locked;
            }
            if (! $locked->hasOutstandingRejection() && ! in_array($locked->status, ['appealed', 'appeal_rejected'], true)) {
                throw ValidationException::withMessages(['claim' => ['只有最终驳回的任务可以释放预留。']]);
            }
            $this->releaseReservations($locked);
            $this->dataBatches->releaseForClaim($locked);
            $this->materialBatches->releaseForClaim($locked, 'final_rejection');
            $from = $locked->status;
            $locked->update(['status' => 'appeal_rejected', 'execution_status' => TaskClaimState::EXECUTION_TERMINATED, 'review_status' => TaskClaimState::REVIEW_REJECTED, 'slot_status' => 'released']);
            $this->recordChange($locked, $from, 'appeal_rejected', 'final_rejection', $reason, 'system', null, $this->fingerprint('final-reject:'.$locked->id.':'.$eventKey));

            return $locked->fresh('reservations');
        });
    }

    /** 用户查看素材打点：只有真正看过素材才会影响 usage_based 的回收判断。 */
    public function markMaterialViewed(User $user, TaskClaim $claim): array
    {
        return DB::transaction(function () use ($user, $claim) {
            $locked = TaskClaim::where('user_id', $user->id)->lockForUpdate()->findOrFail($claim->id);

            return $this->materialBatches->markViewed($locked);
        });
    }

    /** @return array<string,mixed> */
    public function presentClaim(TaskClaim $claim): array
    {
        $latestSubmission = $claim->submissions()->latest('submission_no')->first();
        $latestReview = $claim->reviews()->latest('reviewed_at')->first();
        $dataItem = TaskDataItem::query()->where('allocated_task_claim_id', $claim->id)->first();
        $workflow = $this->claimWorkflow($claim, $latestSubmission);

        return [
            'id' => $claim->public_id, 'task_id' => $claim->task_snapshot['task_id'], 'title' => $claim->task_snapshot['title'],
            'description' => $claim->task_snapshot['description'] ?? '',
            'description_text' => $claim->task_snapshot['description_text'] ?? strip_tags((string) ($claim->task_snapshot['description'] ?? '')),
            'talent_only' => (bool) ($claim->task_snapshot['talent_only'] ?? false),
            'business_scenario' => $claim->task_snapshot['business_scenario'] ?? 'platform_task',
            'project_name' => $claim->task_snapshot['project_name'] ?? null,
            'cover_image_url' => $claim->task_snapshot['cover_image_url'] ?? null,
            'supported_devices' => $claim->task_snapshot['supported_devices'] ?? ['android', 'ios'],
            'category' => $claim->task_snapshot['category'] ?? 'campaign', 'task_type' => $claim->task_snapshot['task_type'] ?? 'one_time',
            'tags' => $claim->task_snapshot['tags'] ?? [], 'steps' => $claim->task_snapshot['steps'] ?? [], 'rules' => $claim->task_snapshot['rules'] ?? [],
            'attachment_rules' => $claim->task_snapshot['attachment_rules'] ?? [],
            'public_data_verification' => $claim->task_snapshot['public_data_verification'] ?? ['enabled' => false, 'relative_threshold_percent' => 20, 'absolute_threshold' => 10],
            'participation_mode' => $claim->task_snapshot['participation_mode'] ?? null,
            'enrollment_source' => $claim->enrollment_source, 'cycle_key' => $claim->cycle_key,
            'cycle_starts_at' => $claim->cycle_starts_at?->toIso8601String(),
            'cycle_ends_at' => $claim->cycle_ends_at?->toIso8601String(),
            'progress' => [
                'current' => (int) $claim->progress_current,
                'target' => max(1, (int) $claim->progress_target),
                'percent' => min(100, (int) floor(((int) $claim->progress_current / max(1, (int) $claim->progress_target)) * 100)),
                'last_progress_at' => $claim->last_progress_at?->toIso8601String(),
            ],
            'status' => $claim->status,
            'execution_status' => $claim->execution_status, 'execution_status_label' => TaskClaimState::executionLabel($claim->execution_status),
            'review_status' => $claim->review_status, 'review_status_label' => TaskClaimState::reviewLabel($claim->review_status),
            'workflow' => $workflow,
            'batch_ref' => $claim->batch_ref, 'selected_account' => $claim->task_snapshot['selected_account'] ?? null,
            'slot_status' => $claim->slot_status, 'cancel_count' => $claim->cancel_count,
            'submission_count' => $claim->submission_count, 'submission_limit' => $claim->task_snapshot['submission_limit'],
            'appeal_count' => $claim->appeal_count, 'appeal_limit' => $claim->task_snapshot['appeal_limit'] ?? 1, 'reward_status' => $claim->reward_status,
            'completion_deadline_at' => $claim->completion_deadline_at?->toIso8601String(),
            'progress_started_at' => $claim->progress_started_at?->toIso8601String(),
            'rewards' => $claim->task_snapshot['rewards'], 'created_at' => $claim->created_at?->toIso8601String(),
            'data_item' => $dataItem === null ? null : [
                'id' => $dataItem->public_id,
                'row_no' => $dataItem->row_no,
                'payload' => $dataItem->mapped_payload,
            ],
            // 任务素材组：本次领取专属的一组图片，不同人不同组，发布方改素材也不影响已领取快照。
            'material_set' => $this->materialBatches->presentClaimSet($claim),
            'current_submission' => $latestSubmission === null ? null : [
                'id' => $latestSubmission->public_id, 'submission_no' => $latestSubmission->submission_no, 'status' => $latestSubmission->status,
                'submitted_at' => $latestSubmission->submitted_at?->toIso8601String(), 'review_due_at' => $latestSubmission->review_due_at?->toIso8601String(),
                'review_started_at' => $latestSubmission->review_started_at?->toIso8601String(),
                'revision_step_ids' => $latestSubmission->revision_step_ids ?? [],
                'public_data_verification' => $this->publicData->presentForSubmission($latestSubmission),
            ],
            'last_review' => $latestReview === null ? null : [
                'decision' => $latestReview->decision, 'reason_code' => $latestReview->reason_code, 'note' => $latestReview->note,
                'reviewed_at' => $latestReview->reviewed_at?->toIso8601String(),
                'step_results' => $latestReview->stepReviews()->orderBy('id')->get()->map(fn ($step) => [
                    'step_id' => $step->step_id, 'step_title' => $step->step_title, 'decision' => $step->decision,
                    'reason_code' => $step->reason_code, 'note' => $step->note,
                ])->values()->all(),
            ],
        ];
    }

    public function hasSubmissionWindow(TaskClaim $claim): bool
    {
        return ($claim->task_snapshot['participation_mode'] ?? null) === 'claim_and_submit'
            && $claim->submission_count < (int) ($claim->task_snapshot['submission_limit'] ?? 3)
            && $claim->completion_deadline_at?->isFuture();
    }

    public function appealDeadline(TaskClaim $claim): ?CarbonInterface
    {
        $review = TaskReview::query()->where('task_claim_id', $claim->id)
            ->where('decision', 'reject')->latest('id')->first();

        return $review?->reviewed_at?->copy()->addDays((int) ($claim->task_snapshot['appeal_deadline_days'] ?? 7));
    }

    /** @return array<string,mixed> */
    public function claimWorkflow(TaskClaim $claim, ?TaskSubmission $latestSubmission): array
    {
        $allStepIds = collect($claim->task_snapshot['steps'] ?? [])->pluck('id')->filter()->values()->all();
        $revisionStepIds = array_values(array_unique($latestSubmission?->revision_step_ids ?? []));
        $deadlineActive = $claim->completion_deadline_at?->isFuture() ?? false;
        $mode = $claim->task_snapshot['participation_mode'] ?? null;
        $automatic = in_array($mode, ['claim_and_auto_verify', 'auto_enroll'], true);
        $canSubmit = in_array($claim->status, ['claimed', 'withdrawn', 'rejected'], true)
            && $this->hasSubmissionWindow($claim);
        $canWithdraw = $claim->status === 'submitted'
            && $latestSubmission !== null
            && $latestSubmission->review_started_at === null;
        $appealLimit = (int) ($claim->task_snapshot['appeal_limit'] ?? 1);
        $appealDeadline = $claim->hasOutstandingRejection() ? $this->appealDeadline($claim) : null;
        $canAppeal = ! $canSubmit
            && $appealDeadline?->isFuture()
            && $claim->appeal_count < $appealLimit;
        $canCancel = $claim->status === 'claimed'
            && $claim->progress_started_at === null
            && $claim->submission_count === 0
            && $claim->cancel_count < 1;

        $primaryAction = match (true) {
            $canSubmit && $revisionStepIds !== [] => ['code' => 'resubmit_failed_steps', 'label' => '补交未通过步骤'],
            $canSubmit => ['code' => 'submit', 'label' => '提交审核'],
            $canWithdraw => ['code' => 'withdraw', 'label' => '撤回本次提交'],
            $canAppeal => ['code' => 'appeal', 'label' => '申请复核'],
            $claim->status === 'approved' => ['code' => 'view_rewards', 'label' => '查看奖励到账'],
            $automatic && $claim->status === 'claimed' && $deadlineActive => ['code' => 'wait', 'label' => '等待系统核验'],
            default => ['code' => 'wait', 'label' => '等待处理'],
        };

        $message = match ($primaryAction['code']) {
            'resubmit_failed_steps' => '只需补交未通过步骤；已通过材料会由系统沿用，请勿重复提交。',
            'submit' => '按步骤完成材料后提交，审核开始前可以撤回，但不会返还提交次数。',
            'withdraw' => '材料正在排队，审核员接单前仍可撤回修改。',
            'appeal' => ($deadlineActive ? '提交次数已用完。' : '补交期限已过。').'如有异议，可申请其他审核员复核。',
            'wait' => match (true) {
                $claim->status === 'appealed' => '申诉复核中，请等待其他审核员处理。',
                $claim->status === 'appeal_rejected' => '审核已结束，无法继续补交或申诉。',
                $appealDeadline && ! $appealDeadline->isFuture() => '申诉期限已过，无法继续申请复核。',
                in_array($claim->status, ['submitted', 'reviewing'], true) => '材料已提交，请等待审核结果。',
                $automatic && $claim->status === 'claimed' && $deadlineActive => '请在截止前完成任务要求，系统会自动核验进度，无需上传材料。',
                default => '当前任务暂无可执行操作。',
            },
            'view_rewards' => '任务已通过，奖励组件将分别发放并显示到账结果。',
        };

        return [
            'primary_action' => $primaryAction,
            'appeal_deadline_at' => $appealDeadline?->toIso8601String(),
            'allowed_actions' => array_values(array_filter([
                $canSubmit ? ($revisionStepIds === [] ? 'submit' : 'resubmit_failed_steps') : null,
                $canWithdraw ? 'withdraw' : null,
                $canAppeal ? 'appeal' : null,
                $canCancel ? 'cancel' : null,
                $claim->status === 'approved' ? 'view_rewards' : null,
            ])),
            'editable_step_ids' => $canSubmit ? ($revisionStepIds === [] ? $allStepIds : $revisionStepIds) : [],
            'locked_step_ids' => $revisionStepIds === [] ? [] : array_values(array_diff($allStepIds, $revisionStepIds)),
            'revision_only' => $canSubmit && $revisionStepIds !== [],
            'message' => $message,
        ];
    }

    private function remainingSlots(Collection $budgets): int
    {
        if ($budgets->isEmpty()) {
            return 0;
        }

        return (int) $budgets->map(function (TaskRewardBudget $budget): int {
            if ($budget->unit_amount < 1) {
                return 0;
            }
            $available = $budget->locked_amount - $budget->reserved_amount - $budget->issued_amount - $budget->released_amount;

            return max(0, intdiv($available, $budget->unit_amount));
        })->min();
    }

    private function cycleKey(string $taskType, CarbonImmutable $now): string
    {
        $cn = $now->setTimezone('Asia/Shanghai');

        return match ($taskType) {
            'one_time' => 'once',
            'milestone' => 'milestone',
            'weekly' => $cn->format('o-\WW'),
            'monthly' => $cn->format('Y-m'),
            'daily' => $cn->format('Y-m-d'),
            'repeatable' => 'repeat-'.$cn->format('Y-m-d'),
            default => throw ValidationException::withMessages(['task' => ['任务周期类型无效。']]),
        };
    }

    private function releaseReservations(TaskClaim $claim): void
    {
        TaskRewardReservation::query()->where('task_claim_id', $claim->id)->where('status', 'reserved')->orderBy('id')->lockForUpdate()->get()
            ->each(function (TaskRewardReservation $reservation): void {
                $budget = TaskRewardBudget::query()->lockForUpdate()->findOrFail($reservation->task_reward_budget_id);
                if ($budget->reserved_amount < $reservation->amount) {
                    throw new \RuntimeException('Task reward reservation and budget summary mismatch.');
                }
                $budget->update(['reserved_amount' => $budget->reserved_amount - $reservation->amount, 'version' => $budget->version + 1]);
                $reservation->update(['status' => 'released', 'settled_at' => now()]);
            });
    }

    private function recordChange(TaskClaim $claim, ?string $from, string $to, string $action, string $reason, string $actorType, ?int $actorId, string $hash): void
    {
        $fromStates = $from === null ? ['execution_status' => null, 'review_status' => null] : TaskClaimState::fromLegacy($from);
        $toStates = TaskClaimState::fromLegacy($to);
        DB::table('task_claim_status_changes')->insert([
            'task_claim_id' => $claim->id, 'from_status' => $from, 'to_status' => $to, 'action' => $action,
            'from_execution_status' => $fromStates['execution_status'], 'to_execution_status' => $toStates['execution_status'],
            'from_review_status' => $fromStates['review_status'], 'to_review_status' => $toStates['review_status'],
            'reason' => $reason, 'actor_type' => $actorType, 'actor_id' => $actorId, 'idempotency_key_hash' => $hash,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function fingerprint(string $value): string
    {
        return hash_hmac('sha256', $value, hash('sha256', (string) config('admin_auth.hash_secret')));
    }
}
