<?php

namespace App\Modules\Store\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminSession;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreMember;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 店长PC账号：账号为手机号，首次登录默认密码 123456，并要求登录后立即修改。
 * 只有同时是有效门店 owner/manager 的平台用户才会被开通后台账号。
 */
class StoreManagerAccountService
{
    public function __construct(private readonly PhoneVerificationService $phones) {}

    public function findUserByPhone(string $phone): ?User
    {
        $phone = trim($phone);
        if (preg_match('/^1[3-9]\d{9}$/', $phone) !== 1) {
            return null;
        }

        return User::query()
            ->withoutGlobalScope('admin_campus')
            ->where('phone_hash', $this->phones->phoneHash($phone))
            ->first();
    }

    /** @return Collection<int, StoreMember> */
    public function managedMemberships(User $user): Collection
    {
        return StoreMember::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->whereIn('role', [StoreMember::ROLE_OWNER, StoreMember::ROLE_MANAGER])
            ->whereHas('store')
            ->with('store')
            ->get();
    }

    public function hasManagedStore(User $user): bool
    {
        return Store::query()->where('owner_user_id', $user->id)->exists()
            || StoreMember::query()
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->whereIn('role', [StoreMember::ROLE_OWNER, StoreMember::ROLE_MANAGER])
                ->whereHas('store')
                ->exists();
    }

    public function ensureAdminForPhone(string $phone): ?AdminUser
    {
        $user = $this->findUserByPhone($phone);

        return $user === null ? null : $this->ensureAdminForUser($user, $phone);
    }

    public function ensureAdminForUser(User $user, string $phone): ?AdminUser
    {
        if ($user->status !== 'active' || ! $this->hasManagedStore($user)) {
            return null;
        }

        $account = mb_strtolower(trim($phone));
        $existing = AdminUser::query()->where('account', $account)->first();
        if ($existing !== null) {
            return (int) $existing->user_id === (int) $user->id ? $existing : null;
        }

        return DB::transaction(function () use ($user, $account): AdminUser {
            $nickname = trim((string) $user->nickname);
            $admin = AdminUser::query()->create([
                'user_id' => $user->id,
                'account' => $account,
                'display_name' => mb_substr($nickname !== '' ? $nickname : '门店店长', 0, 80),
                'password' => '123456',
                'status' => 'active',
                'is_service_account' => false,
                'requires_mfa' => false,
                'must_change_password' => true,
            ]);
            $roleId = Role::query()->where('code', 'store_manager')->value('id');
            if ($roleId !== null) {
                $admin->roles()->syncWithoutDetaching([$roleId]);
            }

            return $admin;
        });
    }

    /** 平台管理员重置为默认密码，并强制下次登录修改；同时踢掉已登录的PC会话。 */
    public function resetToDefault(AdminUser $admin): void
    {
        DB::transaction(function () use ($admin): void {
            $admin->update(['password' => '123456', 'must_change_password' => true]);
            AdminSession::query()
                ->where('admin_user_id', $admin->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'revoke_reason' => 'password_reset', 'updated_at' => now()]);
        });
    }
}
