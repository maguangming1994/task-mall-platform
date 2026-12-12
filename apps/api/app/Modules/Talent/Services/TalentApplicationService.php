<?php

namespace App\Modules\Talent\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Talent\Models\TalentAccount;
use App\Modules\Talent\Models\TalentApplication;
use App\Modules\Talent\Models\TalentApplicationAccount;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Models\TalentProfileType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TalentApplicationService
{
    public function __construct(
        private readonly TalentDictionaryService $dictionary,
        private readonly TalentNotificationService $notifications,
        private readonly PhoneVerificationService $phones,
        private readonly TalentLevelService $talentLevels,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function apply(User $user, array $data): TalentApplication
    {
        if (TalentProfile::query()->where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages(['application' => ['你已拥有达人身份（含停用状态），如需恢复请联系平台管理员。']]);
        }
        if ($user->identityVerification()->first()?->status !== 'verified') {
            throw ValidationException::withMessages(['real_name' => ['请先完成实名认证后再申请。']]);
        }
        if ($user->campus_id === null) {
            throw ValidationException::withMessages(['campus' => ['请先绑定学校后再申请。']]);
        }

        $pending = TalentApplication::query()
            ->where('user_id', $user->id)
            ->where('status', TalentApplication::STATUS_PENDING)
            ->exists();
        if ($pending) {
            throw ValidationException::withMessages(['application' => ['你已有入驻申请正在审核中。']]);
        }

        $platformCodes = $this->dictionary->platformCodes();
        $typeCodes = $this->dictionary->typeCodes();

        $primaryPlatform = (string) $data['primary_platform_code'];
        if (! in_array($primaryPlatform, $platformCodes, true)) {
            throw ValidationException::withMessages(['primary_platform_code' => ['主营平台无效。']]);
        }

        $talentTypes = array_values(array_unique(array_map('strval', $data['talent_types'] ?? [])));
        if ($talentTypes === []) {
            throw ValidationException::withMessages(['talent_types' => ['请至少选择一个达人类型。']]);
        }
        foreach ($talentTypes as $typeCode) {
            if (! in_array($typeCode, $typeCodes, true)) {
                throw ValidationException::withMessages(['talent_types' => ['达人类型包含无效值。']]);
            }
        }

        $accounts = $data['accounts'] ?? [];
        if (! is_array($accounts) || $accounts === []) {
            throw ValidationException::withMessages(['accounts' => ['请至少填写一个平台账号。']]);
        }

        $fingerprints = [];
        $normalized = [];
        foreach ($accounts as $index => $account) {
            $platformCode = (string) ($account['platform_code'] ?? '');
            $accountId = trim((string) ($account['account_id'] ?? ''));
            if (! in_array($platformCode, $platformCodes, true)) {
                throw ValidationException::withMessages(["accounts.{$index}.platform_code" => ['平台无效。']]);
            }
            if ($accountId === '') {
                throw ValidationException::withMessages(["accounts.{$index}.account_id" => ['请填写达人 ID。']]);
            }
            $fingerprint = $this->dictionary->fingerprint($platformCode, $accountId);
            if (in_array($fingerprint, $fingerprints, true)) {
                throw ValidationException::withMessages(['accounts' => ['同一平台账号不可重复提交。']]);
            }
            $fingerprints[] = $fingerprint;
            $normalized[] = [
                'platform_code' => $platformCode,
                'account_nickname' => $account['account_nickname'] ?? null,
                'account_id' => $accountId,
                'homepage_url' => $account['homepage_url'] ?? null,
                'follower_count' => (int) ($account['follower_count'] ?? 0),
                'like_count' => (int) ($account['like_count'] ?? 0),
                'collect_count' => (int) ($account['collect_count'] ?? 0),
                'fingerprint' => $fingerprint,
            ];
        }

        if (TalentAccount::query()->whereIn('account_fingerprint', $fingerprints)->exists()) {
            throw ValidationException::withMessages(['accounts' => ['该平台账号已被其他达人绑定，请勿重复提交。']]);
        }
        $pendingDuplicate = TalentApplicationAccount::query()
            ->whereIn('fingerprint', $fingerprints)
            ->whereHas('application', fn ($query) => $query->whereIn('status', [
                TalentApplication::STATUS_PENDING,
                TalentApplication::STATUS_APPROVED,
            ]))
            ->exists();
        if ($pendingDuplicate) {
            throw ValidationException::withMessages(['accounts' => ['该平台账号已在其他申请中，请勿重复提交。']]);
        }

        $phone = (string) $data['phone'];
        $phoneCode = (string) ($data['phone_verification_code'] ?? '');
        // 手机号必须通过短信验证码校验，避免填写他人号码或未验证号码进入审核。
        if ($phoneCode === '' || ! $this->phones->verify($phone, 'talent_apply', $phoneCode)) {
            throw ValidationException::withMessages(['phone_verification_code' => ['手机验证码无效或已过期，请重新获取。']]);
        }

        $application = DB::transaction(function () use ($user, $data, $primaryPlatform, $talentTypes, $normalized): TalentApplication {
            $application = TalentApplication::query()->create([
                'user_id' => $user->id,
                'campus_id' => (int) $user->campus_id,
                'status' => TalentApplication::STATUS_PENDING,
                'primary_platform_code' => $primaryPlatform,
                'nickname' => (string) $data['nickname'],
                'gender' => (string) ($data['gender'] ?? 'unknown'),
                'talent_types' => $talentTypes,
                'wechat_encrypted' => (string) $data['wechat'],
                'wechat_hash' => hash('sha256', (string) $data['wechat']),
                'phone_encrypted' => (string) $data['phone'],
                'phone_hash' => hash('sha256', (string) $data['phone']),
                'phone_verified_at' => now(),
                'intro' => $data['intro'] ?? null,
                'materials' => $data['materials'] ?? [],
            ]);

            foreach ($normalized as $account) {
                $application->accounts()->create($account);
            }

            return $application;
        });

        $this->notifications->submitted($application);

        return $application->load('accounts');
    }

    /**
     * 用户撤回审核中的入驻申请；已审核的申请不可撤回。
     */
    public function withdraw(User $user, TalentApplication $application): TalentApplication
    {
        return DB::transaction(function () use ($user, $application): TalentApplication {
            $locked = TalentApplication::query()->lockForUpdate()->findOrFail($application->id);
            if ((int) $locked->user_id !== (int) $user->id) {
                throw ValidationException::withMessages(['application' => ['申请不存在。']]);
            }
            if ($locked->status !== TalentApplication::STATUS_PENDING) {
                throw ValidationException::withMessages(['application' => ['仅审核中的申请可以撤回。']]);
            }
            $locked->forceFill([
                'status' => TalentApplication::STATUS_WITHDRAWN,
                'reviewed_at' => now(),
            ])->save();

            return $locked->fresh();
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function mine(User $user): array
    {
        return TalentApplication::query()
            ->with('accounts')
            ->where('user_id', $user->id)
            ->latest('id')
            ->get()
            ->map(fn (TalentApplication $application) => $this->present($application))
            ->values()
            ->all();
    }

    public function review(AdminUser $admin, TalentApplication $application, string $decision, ?string $remark = null): TalentApplication
    {
        if (! in_array($decision, ['approve', 'reject'], true)) {
            throw ValidationException::withMessages(['decision' => ['审核结论无效。']]);
        }
        if ($decision === 'reject' && ($remark === null || trim($remark) === '')) {
            throw ValidationException::withMessages(['remark' => ['驳回时必须填写原因。']]);
        }

        // 通过/驳回统一在事务内先锁定申请行，避免并发审核各自基于过期状态写入而互相覆盖结论。
        $reviewed = DB::transaction(function () use ($admin, $application, $decision, $remark): TalentApplication {
            $application = TalentApplication::query()->lockForUpdate()->findOrFail($application->id);
            if ($application->status !== TalentApplication::STATUS_PENDING) {
                throw ValidationException::withMessages(['application' => ['该申请已处理。']]);
            }

            if ($decision === 'reject') {
                $application->forceFill([
                    'status' => TalentApplication::STATUS_REJECTED,
                    'reviewer_id' => $admin->id,
                    'review_remark' => $remark,
                    'reviewed_at' => now(),
                ])->save();

                return $application->fresh();
            }

            $user = User::query()->findOrFail($application->user_id);
            $existing = TalentProfile::query()->where('user_id', $user->id)->exists();
            if ($existing) {
                throw ValidationException::withMessages(['application' => ['该用户已拥有达人主档。']]);
            }

            $accounts = $application->accounts()->get();
            $profile = TalentProfile::query()->create([
                'user_id' => $user->id,
                'campus_id' => $application->campus_id,
                'source' => 'application',
                'display_name' => $application->nickname,
                'gender' => $application->gender,
                'primary_platform_code' => $application->primary_platform_code,
                'wechat_encrypted' => $application->wechat_encrypted,
                'phone_encrypted' => $application->phone_encrypted,
                'intro' => $application->intro,
                'status' => TalentProfile::STATUS_ACTIVE,
                'follower_count' => (int) $accounts->sum('follower_count'),
                'like_count' => (int) $accounts->sum('like_count'),
                'collect_count' => (int) $accounts->sum('collect_count'),
                'growth_score' => 0,
                // 新入驻达人初始化为当前启用的最低等级，避免 level_code 落库为 NULL
                // 导致任务大厅 min_level 门槛（levelAtLeast）判定失败。
                'level_code' => $this->talentLevels->resolveLevelCode(0),
                'approved_at' => now(),
                'approved_by_admin_id' => $admin->id,
            ]);

            foreach ($accounts as $account) {
                TalentAccount::query()->create([
                    'talent_profile_id' => $profile->id,
                    'platform_code' => $account->platform_code,
                    'account_nickname' => $account->account_nickname,
                    'account_id' => $account->account_id,
                    'homepage_url' => $account->homepage_url,
                    'follower_count' => $account->follower_count,
                    'like_count' => $account->like_count,
                    'collect_count' => $account->collect_count,
                    'is_primary' => $account->platform_code === $profile->primary_platform_code,
                    'status' => 'active',
                    'data_snapshot_at' => now(),
                    'account_fingerprint' => $account->fingerprint,
                ]);
            }

            foreach (array_unique($application->talent_types ?? []) as $typeCode) {
                TalentProfileType::query()->create([
                    'talent_profile_id' => $profile->id,
                    'type_code' => $typeCode,
                ]);
            }

            $application->forceFill([
                'status' => TalentApplication::STATUS_APPROVED,
                'reviewer_id' => $admin->id,
                'review_remark' => null,
                'reviewed_at' => now(),
            ])->save();

            $user->forceFill([
                'is_talent' => true,
                'talent_approved_at' => now(),
            ])->save();

            return $application->fresh();
        });

        $this->notifications->reviewed($reviewed, $decision === 'approve');

        return $reviewed;
    }

    /**
     * @return array<string, mixed>
     */
    public function present(TalentApplication $application, bool $sensitive = false): array
    {
        $application->loadMissing(['accounts', 'user', 'reviewer']);
        $typeMap = $this->dictionary->typeMap();
        $platformMap = $this->dictionary->platformMap();

        return [
            'id' => $application->public_id,
            'nickname' => $application->nickname,
            'gender' => $application->gender,
            'primary_platform_code' => $application->primary_platform_code,
            'primary_platform_name' => $platformMap[$application->primary_platform_code] ?? null,
            'talent_types' => array_values(array_map(
                fn (string $code) => ['code' => $code, 'name' => $typeMap[$code] ?? $code],
                $application->talent_types ?? [],
            )),
            'intro' => $application->intro,
            'materials' => $application->materials ?? [],
            'status' => $application->status,
            'review_remark' => $application->review_remark,
            'reviewed_at' => $application->reviewed_at?->toIso8601String(),
            'created_at' => $application->created_at?->toIso8601String(),
            'wechat' => $sensitive ? $application->wechat_encrypted : $this->maskContact($application->wechat_encrypted),
            'phone' => $sensitive ? $application->phone_encrypted : $this->maskContact($application->phone_encrypted),
            'phone_verified' => $application->phone_verified_at !== null,
            'phone_verified_at' => $application->phone_verified_at?->toIso8601String(),
            'accounts' => $application->accounts->map(fn (TalentApplicationAccount $account) => [
                'platform_code' => $account->platform_code,
                'platform_name' => $platformMap[$account->platform_code] ?? $account->platform_code,
                'account_nickname' => $account->account_nickname,
                'account_id' => $account->account_id,
                'homepage_url' => $account->homepage_url,
                'follower_count' => $account->follower_count,
                'like_count' => $account->like_count,
                'collect_count' => $account->collect_count,
            ])->values()->all(),
            'user' => $application->user === null ? null : [
                'id' => $application->user->public_id,
                'nickname' => $application->user->nickname,
            ],
            'reviewer' => $application->reviewer?->display_name,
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
