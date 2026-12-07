<?php

namespace App\Modules\Talent\Services;

use App\Models\User;
use App\Modules\Talent\Models\TalentAccount;
use App\Modules\Talent\Models\TalentApplication;
use App\Modules\Talent\Models\TalentApplicationAccount;
use App\Modules\Talent\Models\TalentProfile;
use Illuminate\Validation\ValidationException;

class TalentSelfService
{
    public function __construct(private readonly TalentDictionaryService $dictionary) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateProfile(User $user, array $data): TalentProfile
    {
        $profile = $this->profile($user);

        $profile->fill(array_filter([
            'display_name' => isset($data['display_name']) ? trim((string) $data['display_name']) : null,
            'gender' => $data['gender'] ?? null,
            'intro' => $data['intro'] ?? null,
            'avatar_url' => $data['avatar_url'] ?? null,
        ], fn ($value) => $value !== null));

        if (! empty($data['wechat'])) {
            $profile->wechat_encrypted = (string) $data['wechat'];
        }
        if (! empty($data['phone'])) {
            $profile->phone_encrypted = (string) $data['phone'];
        }
        $profile->save();

        return $profile->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addAccount(User $user, array $data): TalentAccount
    {
        $profile = $this->profile($user);
        $platformCode = (string) $data['platform_code'];
        $accountId = trim((string) $data['account_id']);
        $fingerprint = $this->dictionary->fingerprint($platformCode, $accountId);

        if (TalentAccount::query()->where('account_fingerprint', $fingerprint)->exists()) {
            throw ValidationException::withMessages(['account_id' => ['该平台账号已被绑定。']]);
        }
        $this->assertNotInPendingApplication($fingerprint);

        $isFirst = $profile->accounts()->count() === 0;
        $account = TalentAccount::query()->create([
            'talent_profile_id' => $profile->id,
            'platform_code' => $platformCode,
            'account_nickname' => $data['account_nickname'] ?? null,
            'account_id' => $accountId,
            'homepage_url' => $data['homepage_url'] ?? null,
            'follower_count' => (int) ($data['follower_count'] ?? 0),
            'like_count' => (int) ($data['like_count'] ?? 0),
            'collect_count' => (int) ($data['collect_count'] ?? 0),
            'is_primary' => $isFirst,
            'status' => 'active',
            'data_snapshot_at' => now(),
            'account_fingerprint' => $fingerprint,
        ]);

        if ($isFirst) {
            $profile->forceFill(['primary_platform_code' => $platformCode])->save();
        }
        $this->recalculateTotals($profile);

        return $account->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateAccount(User $user, TalentAccount $account, array $data): TalentAccount
    {
        $profile = $this->profile($user);
        $this->assertOwned($profile, $account);

        $platformCode = isset($data['platform_code']) ? (string) $data['platform_code'] : $account->platform_code;
        $accountId = isset($data['account_id']) ? trim((string) $data['account_id']) : $account->account_id;
        $fingerprint = $this->dictionary->fingerprint($platformCode, $accountId);

        $duplicated = TalentAccount::query()
            ->where('account_fingerprint', $fingerprint)
            ->where('id', '!=', $account->id)
            ->exists();
        if ($duplicated) {
            throw ValidationException::withMessages(['account_id' => ['该平台账号已被绑定。']]);
        }
        $this->assertNotInPendingApplication($fingerprint);

        $account->fill(array_filter([
            'platform_code' => $platformCode,
            'account_id' => $accountId,
            'account_nickname' => $data['account_nickname'] ?? null,
            'homepage_url' => $data['homepage_url'] ?? null,
            'follower_count' => isset($data['follower_count']) ? (int) $data['follower_count'] : null,
            'like_count' => isset($data['like_count']) ? (int) $data['like_count'] : null,
            'collect_count' => isset($data['collect_count']) ? (int) $data['collect_count'] : null,
        ], fn ($value) => $value !== null));
        $account->account_fingerprint = $fingerprint;
        $account->data_snapshot_at = now();
        $account->save();

        if (! empty($data['is_primary'])) {
            $profile->accounts()->where('id', '!=', $account->id)->update(['is_primary' => false]);
            $account->forceFill(['is_primary' => true])->save();
            $profile->forceFill(['primary_platform_code' => $platformCode])->save();
        } elseif ($account->is_primary) {
            $profile->forceFill(['primary_platform_code' => $platformCode])->save();
        }

        $this->recalculateTotals($profile);

        return $account->fresh();
    }

    public function deleteAccount(User $user, TalentAccount $account): void
    {
        $profile = $this->profile($user);
        $this->assertOwned($profile, $account);

        if ($account->is_primary) {
            throw ValidationException::withMessages(['account' => ['主营账号不可删除，请先将其他账号设为主营。']]);
        }
        if ($profile->accounts()->count() <= 1) {
            throw ValidationException::withMessages(['account' => ['至少保留一个平台账号。']]);
        }

        $account->delete();
        $this->recalculateTotals($profile);
    }

    private function profile(User $user): TalentProfile
    {
        $profile = TalentProfile::query()->where('user_id', $user->id)->first();
        if ($profile === null) {
            throw ValidationException::withMessages(['profile' => ['你还没有达人身份。']]);
        }
        if ($profile->status !== TalentProfile::STATUS_ACTIVE) {
            throw ValidationException::withMessages(['profile' => ['达人账号已停用，暂不可修改。']]);
        }

        return $profile;
    }

    private function assertOwned(TalentProfile $profile, TalentAccount $account): void
    {
        if ((int) $account->talent_profile_id !== (int) $profile->id) {
            throw ValidationException::withMessages(['account' => ['账号不存在。']]);
        }
    }

    private function assertNotInPendingApplication(string $fingerprint): void
    {
        $exists = TalentApplicationAccount::query()
            ->where('fingerprint', $fingerprint)
            ->whereHas('application', fn ($query) => $query->where('status', TalentApplication::STATUS_PENDING))
            ->exists();
        if ($exists) {
            throw ValidationException::withMessages(['account_id' => ['该平台账号已在其他人的入驻申请中。']]);
        }
    }

    private function recalculateTotals(TalentProfile $profile): void
    {
        $accounts = $profile->accounts()->get();
        $profile->forceFill([
            'follower_count' => (int) $accounts->sum('follower_count'),
            'like_count' => (int) $accounts->sum('like_count'),
            'collect_count' => (int) $accounts->sum('collect_count'),
        ])->save();
    }
}
