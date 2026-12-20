<?php

namespace App\Modules\Talent\Services;

use App\Models\User;
use App\Modules\Operations\Services\ModuleGateService;
use App\Modules\Talent\Models\TalentAccount;
use App\Modules\Talent\Models\TalentApplication;
use App\Modules\Talent\Models\TalentBusinessRecord;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Models\TalentProfileType;
use App\Modules\Talent\Models\TalentSettlement;
use App\Modules\Task\Services\TaskClaimService;

class TalentQueryService
{
    public const STAGE_LABELS = [
        TalentBusinessRecord::STAGE_CONTACTED => '已建联',
        TalentBusinessRecord::STAGE_REPORTED => '已提报',
        TalentBusinessRecord::STAGE_COOPERATING => '合作中',
        TalentBusinessRecord::STAGE_COMPLETED => '已完成',
        TalentBusinessRecord::STAGE_CANCELLED => '已取消',
    ];

    public function __construct(
        private readonly TalentApplicationService $applications,
        private readonly TalentDictionaryService $dictionary,
        private readonly TaskClaimService $claims,
        private readonly ModuleGateService $modules,
        private readonly TalentProfileChangeService $changes,
        private readonly TalentLevelService $levels,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function adminApplications(array $filters, bool $sensitive): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $size = min(50, max(1, (int) ($filters['page_size'] ?? 10)));

        $query = TalentApplication::query()->with(['accounts', 'user', 'reviewer'])->latest('id');
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['platform_code'])) {
            $query->where('primary_platform_code', $filters['platform_code']);
        }
        if (! empty($filters['type_code'])) {
            $query->whereJsonContains('talent_types', $filters['type_code']);
        }
        if (! empty($filters['keyword'])) {
            $keyword = $filters['keyword'];
            $query->where(function ($builder) use ($keyword): void {
                $builder->where('nickname', 'like', "%{$keyword}%")
                    ->orWhereHas('user', fn ($userQuery) => $userQuery->where('nickname', 'like', "%{$keyword}%"));
            });
        }
        $campusId = request()->attributes->get('campus_database_id');
        if (is_int($campusId)) {
            $query->where('campus_id', $campusId);
        }

        $total = (clone $query)->count();
        $items = $query->forPage($page, $size)->get();

        return [
            'items' => $items->map(fn (TalentApplication $application) => $this->applications->present($application, $sensitive))->values()->all(),
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function adminProfiles(array $filters, bool $sensitive): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $size = min(50, max(1, (int) ($filters['page_size'] ?? 10)));

        $query = TalentProfile::query()->with(['accounts', 'types', 'user'])->latest('id');
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['platform_code'])) {
            $query->where('primary_platform_code', $filters['platform_code']);
        }
        if (! empty($filters['type_code'])) {
            $query->whereHas('types', fn ($typeQuery) => $typeQuery->where('type_code', $filters['type_code']));
        }
        if (! empty($filters['keyword'])) {
            $keyword = $filters['keyword'];
            $query->where(function ($builder) use ($keyword): void {
                $builder->where('display_name', 'like', "%{$keyword}%")
                    ->orWhereHas('user', fn ($userQuery) => $userQuery->where('nickname', 'like', "%{$keyword}%"))
                    ->orWhereHas('accounts', fn ($accountQuery) => $accountQuery->where('account_id', 'like', "%{$keyword}%"));
            });
        }
        if (isset($filters['min_followers']) && $filters['min_followers'] !== '') {
            $query->where('follower_count', '>=', (int) $filters['min_followers']);
        }
        $campusId = request()->attributes->get('campus_database_id');
        if (is_int($campusId)) {
            $query->where('campus_id', $campusId);
        }

        $total = (clone $query)->count();
        $items = $query->forPage($page, $size)->get();

        return [
            'items' => $items->map(fn (TalentProfile $profile) => $this->presentProfile($profile, $sensitive))->values()->all(),
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentProfile(TalentProfile $profile, bool $sensitive = false): array
    {
        $profile->loadMissing(['accounts', 'types', 'user']);
        $typeMap = $this->dictionary->typeMap();
        $platformMap = $this->dictionary->platformMap();
        $level = $this->levels->levels(false)->firstWhere('code', $profile->level_code);

        return [
            'id' => $profile->public_id,
            'display_name' => $profile->display_name,
            'gender' => $profile->gender,
            'source' => $profile->source,
            'primary_platform_code' => $profile->primary_platform_code,
            'primary_platform_name' => $platformMap[$profile->primary_platform_code] ?? null,
            'status' => $profile->status,
            'claim_status' => $profile->claimStatus(),
            'certification_expires_at' => $profile->certification_expires_at?->format('Y-m-d H:i'),
            'reauthorization_pending' => $profile->reauthorization_requested_at !== null,
            'authorization_invalid' => $profile->authorization_invalidated_at !== null,
            'terminated' => $profile->cooperation_terminated_at !== null,
            'level_code' => $profile->level_code,
            'level_name' => $level?->name,
            'growth_score' => (int) $profile->growth_score,
            'accepted_task_count' => (int) $profile->accepted_task_count,
            'total_play_count' => (int) $profile->total_play_count,
            'total_view_count' => (int) $profile->total_view_count,
            'intro' => $profile->intro,
            'avatar_url' => $profile->avatar_url,
            'follower_count' => $profile->follower_count,
            'like_count' => $profile->like_count,
            'collect_count' => $profile->collect_count,
            'approved_at' => $profile->approved_at?->toIso8601String(),
            'created_at' => $profile->created_at?->toIso8601String(),
            'wechat' => $sensitive ? $profile->wechat_encrypted : $this->maskContact($profile->wechat_encrypted),
            'phone' => $sensitive ? $profile->phone_encrypted : $this->maskContact($profile->phone_encrypted),
            'types' => $profile->types->map(fn (TalentProfileType $type) => [
                'code' => $type->type_code,
                'name' => $typeMap[$type->type_code] ?? $type->type_code,
            ])->values()->all(),
            'accounts' => $profile->accounts->map(fn (TalentAccount $account) => [
                'id' => $account->public_id,
                'platform_code' => $account->platform_code,
                'platform_name' => $platformMap[$account->platform_code] ?? $account->platform_code,
                'account_nickname' => $account->account_nickname,
                'account_id' => $account->account_id,
                'homepage_url' => $account->homepage_url,
                'follower_count' => $account->follower_count,
                'like_count' => $account->like_count,
                'collect_count' => $account->collect_count,
                'is_primary' => $account->is_primary,
                'status' => $account->status,
            ])->values()->all(),
            'user' => $profile->user === null ? null : [
                'id' => $profile->user->public_id,
                'nickname' => $profile->user->nickname,
            ],
        ];
    }

    /**
     * 达人端达人中心：只暴露合作标题、周期、结算状态与到手金额。
     *
     * @return array<string, mixed>
     */
    public function talentCenter(User $user): array
    {
        $profile = TalentProfile::query()->with(['accounts', 'types'])->where('user_id', $user->id)->first();
        $latestApplication = TalentApplication::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();

        $talentStatus = $this->talentStatus($profile, $latestApplication);
        $isTalent = $profile !== null && $profile->status === TalentProfile::STATUS_ACTIVE;
        $pendingProfileChange = $this->changes->pendingFor($user);
        // 达人中心与任务模块联动：模块开启且达人正常时，直接返回可参与的专属任务。
        $exclusiveTasks = $isTalent && $this->modules->effectiveForRequest(request(), 'module_tasks')
            ? $this->claims->talentExclusiveTasks($user)
            : [];

        if ($profile === null) {
            return [
                'is_talent' => false,
                'talent_status' => $talentStatus,
                'can_manage' => false,
                'profile' => null,
                'level' => null,
                'application' => $latestApplication === null ? null : $this->applications->present($latestApplication),
                'cooperations' => [],
                'earnings' => ['total_credited_cents' => 0, 'items' => []],
                'exclusive_tasks' => [],
                'pending_profile_change' => $pendingProfileChange,
            ];
        }

        $records = TalentBusinessRecord::query()
            ->where('talent_profile_id', $profile->id)
            ->latest('id')
            ->get();
        $settlements = TalentSettlement::query()
            ->where('talent_profile_id', $profile->id)
            ->where('status', TalentSettlement::STATUS_CREDITED)
            ->latest('id')
            ->get();
        $settlementByRecord = TalentSettlement::query()
            ->where('talent_profile_id', $profile->id)
            ->get()
            ->keyBy('business_record_id');

        $cooperations = $records->map(function (TalentBusinessRecord $record) use ($settlementByRecord): array {
            $settlement = $settlementByRecord->get($record->id);

            return [
                'id' => $record->public_id,
                'title' => $record->title,
                'stage' => $record->stage,
                'stage_label' => self::STAGE_LABELS[$record->stage] ?? $record->stage,
                'cooperation_start_at' => $record->cooperation_start_at?->toIso8601String(),
                'cooperation_end_at' => $record->cooperation_end_at?->toIso8601String(),
                'settlement_status' => $settlement?->status,
                'settled_amount_cents' => $settlement?->status === TalentSettlement::STATUS_CREDITED ? $settlement->amount_cents : 0,
            ];
        })->values()->all();

        return [
            'is_talent' => $isTalent,
            'talent_status' => $talentStatus,
            'claim_notice' => $profile->claimNotice(),
            'can_manage' => $isTalent,
            'profile' => $this->presentProfile($profile, true),
            'level' => $this->levels->presentForProfile($profile),
            'application' => $latestApplication === null ? null : $this->applications->present($latestApplication),
            'cooperations' => $cooperations,
            'earnings' => [
                'total_credited_cents' => (int) $settlements->sum('amount_cents'),
                'items' => $settlements->map(fn (TalentSettlement $settlement) => [
                    'id' => $settlement->public_id,
                    'settlement_no' => $settlement->settlement_no,
                    'amount_cents' => $settlement->amount_cents,
                    'credited_at' => $settlement->credited_at?->toIso8601String(),
                ])->values()->all(),
            ],
            'exclusive_tasks' => $exclusiveTasks,
            'pending_profile_change' => $pendingProfileChange,
        ];
    }

    /**
     * 达人态：none/pending/rejected/active/suspended，供前端展示停用态与禁用管理入口。
     */
    private function talentStatus(?TalentProfile $profile, ?TalentApplication $application): string
    {
        if ($profile !== null) {
            return $profile->status === TalentProfile::STATUS_ACTIVE ? 'active' : 'suspended';
        }
        if ($application !== null && $application->status === TalentApplication::STATUS_PENDING) {
            return 'pending';
        }
        if ($application !== null && $application->status === TalentApplication::STATUS_REJECTED) {
            return 'rejected';
        }

        return 'none';
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function adminBusinessRecords(array $filters, bool $sensitive): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $size = min(50, max(1, (int) ($filters['page_size'] ?? 10)));

        $query = TalentBusinessRecord::query()->with('profile')->latest('id');
        if (! empty($filters['stage'])) {
            $query->where('stage', $filters['stage']);
        }
        if (! empty($filters['talent_profile_id'])) {
            $query->whereHas('profile', fn ($profileQuery) => $profileQuery->where('public_id', $filters['talent_profile_id']));
        }
        if (! empty($filters['keyword'])) {
            $keyword = $filters['keyword'];
            $query->where(function ($builder) use ($keyword): void {
                $builder->where('title', 'like', "%{$keyword}%")
                    ->orWhereHas('profile', fn ($profileQuery) => $profileQuery->where('display_name', 'like', "%{$keyword}%"));
            });
        }
        $campusId = request()->attributes->get('campus_database_id');
        if (is_int($campusId)) {
            $query->where('campus_id', $campusId);
        }

        $total = (clone $query)->count();
        $items = $query->forPage($page, $size)->get();

        return [
            'items' => $items->map(fn (TalentBusinessRecord $record) => $this->presentBusinessRecord($record, $sensitive))->values()->all(),
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total],
        ];
    }

    /**
     * 后台商务合作记录（含内部字段，默认脱敏敏感联系方式）。
     *
     * @return array<string, mixed>
     */
    public function presentBusinessRecord(TalentBusinessRecord $record, bool $sensitive = false): array
    {
        $record->loadMissing(['profile']);
        $platformMap = $this->dictionary->platformMap();

        return [
            'id' => $record->public_id,
            'title' => $record->title,
            'stage' => $record->stage,
            'stage_label' => self::STAGE_LABELS[$record->stage] ?? $record->stage,
            'report_at' => $record->report_at?->toIso8601String(),
            'report_platform_code' => $record->report_platform_code,
            'report_platform_name' => $record->report_platform_code === null ? null : ($platformMap[$record->report_platform_code] ?? $record->report_platform_code),
            'cooperation_start_at' => $record->cooperation_start_at?->toIso8601String(),
            'cooperation_end_at' => $record->cooperation_end_at?->toIso8601String(),
            'cooperation_platform_codes' => $record->cooperation_platform_codes ?? [],
            'pricing_mode' => $record->pricing_mode,
            'price_cents' => $record->price_cents,
            'commission_rate_bps' => $record->commission_rate_bps,
            'settlement_basis_cents' => $record->settlement_basis_cents,
            'bd_wechat' => $sensitive ? $record->bd_wechat_encrypted : $this->maskContact($record->bd_wechat_encrypted),
            'internal_remark' => $record->internal_remark,
            'created_at' => $record->created_at?->toIso8601String(),
            'talent' => $record->profile === null ? null : [
                'id' => $record->profile->public_id,
                'display_name' => $record->profile->display_name,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<int, string|int>>
     */
    public function exportRows(array $filters, bool $sensitive): array
    {
        $query = TalentProfile::query()->with(['accounts', 'types'])->latest('id');
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['platform_code'])) {
            $query->where('primary_platform_code', $filters['platform_code']);
        }
        if (! empty($filters['type_code'])) {
            $query->whereHas('types', fn ($typeQuery) => $typeQuery->where('type_code', $filters['type_code']));
        }
        if (! empty($filters['keyword'])) {
            $keyword = $filters['keyword'];
            $query->where(function ($builder) use ($keyword): void {
                $builder->where('display_name', 'like', "%{$keyword}%")
                    ->orWhereHas('accounts', fn ($accountQuery) => $accountQuery->where('account_id', 'like', "%{$keyword}%"));
            });
        }
        if (isset($filters['min_followers']) && $filters['min_followers'] !== '') {
            $query->where('follower_count', '>=', (int) $filters['min_followers']);
        }
        $campusId = request()->attributes->get('campus_database_id');
        if (is_int($campusId)) {
            $query->where('campus_id', $campusId);
        }

        return $query->get()->map(function (TalentProfile $profile) use ($sensitive): array {
            $data = $this->presentProfile($profile, $sensitive);

            return [
                $data['display_name'],
                ['female' => '女', 'male' => '男', 'org' => '机构'][$data['gender']] ?? '保密',
                $data['primary_platform_name'] ?? $data['primary_platform_code'],
                implode(' / ', array_column($data['types'], 'name')),
                $data['follower_count'],
                $data['like_count'],
                $data['collect_count'],
                $data['wechat'] ?? '',
                $data['phone'] ?? '',
                $data['status'],
                $data['approved_at'] ?? '',
                count($data['accounts']),
            ];
        })->values()->all();
    }

    /**
     * 达人运营概览：主档、申请、结算与平台/类型分布。
     *
     * @return array<string, mixed>
     */
    public function report(): array
    {
        $campusId = request()->attributes->get('campus_database_id');
        $profileQuery = TalentProfile::query();
        $applicationQuery = TalentApplication::query();
        $settlementQuery = TalentSettlement::query();
        if (is_int($campusId)) {
            $profileQuery->where('campus_id', $campusId);
            $applicationQuery->where('campus_id', $campusId);
            $settlementQuery->where('campus_id', $campusId);
        }

        $platformMap = $this->dictionary->platformMap();
        $platformCounts = (clone $profileQuery)
            ->selectRaw('primary_platform_code, count(*) as total')
            ->groupBy('primary_platform_code')
            ->pluck('total', 'primary_platform_code');

        $typeCounts = TalentProfileType::query()
            ->when(is_int($campusId), fn ($query) => $query->whereIn(
                'talent_profile_id',
                TalentProfile::query()->where('campus_id', $campusId)->select('id'),
            ))
            ->selectRaw('type_code, count(*) as total')
            ->groupBy('type_code')
            ->orderByDesc('total')
            ->limit(10)
            ->pluck('total', 'type_code');

        $typeMap = $this->dictionary->typeMap();

        return [
            'total_profiles' => (clone $profileQuery)->count(),
            'active_profiles' => (clone $profileQuery)->where('status', TalentProfile::STATUS_ACTIVE)->count(),
            'suspended_profiles' => (clone $profileQuery)->where('status', TalentProfile::STATUS_SUSPENDED)->count(),
            'total_followers' => (int) (clone $profileQuery)->sum('follower_count'),
            'new_this_month' => (clone $profileQuery)->where('created_at', '>=', now()->startOfMonth())->count(),
            'pending_applications' => (clone $applicationQuery)->where('status', TalentApplication::STATUS_PENDING)->count(),
            'pending_settlements' => (clone $settlementQuery)->whereIn('status', [
                TalentSettlement::STATUS_PENDING,
                TalentSettlement::STATUS_APPROVED,
            ])->count(),
            'credited_amount_cents' => (int) (clone $settlementQuery)->where('status', TalentSettlement::STATUS_CREDITED)->sum('amount_cents'),
            'platforms' => $platformCounts->map(fn ($total, $code) => [
                'code' => $code,
                'name' => $platformMap[$code] ?? $code,
                'total' => (int) $total,
            ])->values()->all(),
            'types' => $typeCounts->map(fn ($total, $code) => [
                'code' => $code,
                'name' => $typeMap[$code] ?? $code,
                'total' => (int) $total,
            ])->values()->all(),
        ];
    }

    private function maskContact(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }
        $length = mb_strlen($value);
        if ($length <= 2) {
            return str_repeat('*', $length);
        }

        return mb_substr($value, 0, 1).str_repeat('*', max(1, $length - 2)).mb_substr($value, -1);
    }
}
