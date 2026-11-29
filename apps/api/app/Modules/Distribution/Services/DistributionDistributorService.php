<?php

namespace App\Modules\Distribution\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Distribution\Models\DistributionApplication;
use App\Modules\Distribution\Models\DistributionDistributor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DistributionDistributorService
{
    public function __construct(private readonly DistributionSettingService $settings) {}

    public function rowFor(User $user): ?DistributionDistributor
    {
        return DistributionDistributor::query()->where('user_id', $user->id)->first();
    }

    /**
     * 有效分销员：status=active 且未过期。
     */
    public function activeFor(User $user): ?DistributionDistributor
    {
        $row = $this->rowFor($user);

        return $row !== null && $row->isPayable() ? $row : null;
    }

    /**
     * 是否可作为佣金受益人：从未成为分销员视为可结算（兼容旧分享链路），
     * 一旦存在分销员行，则必须处于 active 且未过期。
     */
    public function payable(int $userId): bool
    {
        $row = DistributionDistributor::query()->where('user_id', $userId)->first();

        return $row === null || $row->isPayable();
    }

    /**
     * 有效上级分销员（用于二级佣金）。
     */
    public function activeParent(?int $userId): ?DistributionDistributor
    {
        if ($userId === null || $userId <= 0) {
            return null;
        }
        $row = DistributionDistributor::query()->where('user_id', $userId)->first();

        return $row !== null && $row->isPayable() ? $row : null;
    }

    /**
     * @param  array{real_name:string,contact_phone:string,message?:string|null,invite_code?:string|null}  $data
     */
    public function apply(User $user, array $data): DistributionApplication
    {
        if ($this->rowFor($user) !== null) {
            throw ValidationException::withMessages(['distribution' => ['你已经是分销员。']]);
        }
        $pending = DistributionApplication::query()
            ->where('user_id', $user->id)
            ->where('status', DistributionApplication::STATUS_PENDING)
            ->exists();
        if ($pending) {
            throw ValidationException::withMessages(['distribution' => ['已有待审核的申请，请耐心等待。']]);
        }

        $inviteCode = Str::upper(trim((string) ($data['invite_code'] ?? '')));
        if ($inviteCode === '' && $this->settings->inviteBindRequired()) {
            throw ValidationException::withMessages(['invite_code' => ['请填写邀请码以绑定上级分销员。']]);
        }
        $parentUserId = $inviteCode === '' ? null : $this->resolveParentUserId($user, $inviteCode);

        $application = DistributionApplication::query()->create([
            'user_id' => $user->id,
            'campus_id' => $user->campus_id,
            'invite_code' => $inviteCode === '' ? null : $inviteCode,
            'parent_user_id' => $parentUserId,
            'real_name' => (string) $data['real_name'],
            'contact_phone' => (string) $data['contact_phone'],
            'message' => $data['message'] ?? null,
            'status' => DistributionApplication::STATUS_PENDING,
        ]);

        if (! $this->settings->requiresReview()) {
            $this->approve($application, null);
        }

        return $application->refresh();
    }

    private function resolveParentUserId(User $user, string $inviteCode): int
    {
        $parent = DistributionDistributor::query()->where('invite_code', $inviteCode)->first();
        if ($parent === null) {
            throw ValidationException::withMessages(['invite_code' => ['邀请码不存在。']]);
        }
        if (! $parent->isPayable()) {
            throw ValidationException::withMessages(['invite_code' => ['邀请码所属分销员已失效。']]);
        }
        if ((int) $parent->user_id === (int) $user->id) {
            throw ValidationException::withMessages(['invite_code' => ['不能绑定自己为上级。']]);
        }
        // 防环：上级的上级不能是本申请人
        if ((int) ($parent->parent_user_id ?? 0) === (int) $user->id) {
            throw ValidationException::withMessages(['invite_code' => ['邀请关系会形成环，请更换邀请码。']]);
        }

        return (int) $parent->user_id;
    }

    public function approve(DistributionApplication $application, ?AdminUser $admin): DistributionDistributor
    {
        return DB::transaction(function () use ($application, $admin): DistributionDistributor {
            $application->update([
                'status' => DistributionApplication::STATUS_APPROVED,
                'reviewed_by_admin_id' => $admin?->id,
                'reviewed_at' => now(),
            ]);

            $distributor = DistributionDistributor::query()->firstOrNew(['user_id' => $application->user_id]);
            $validityDays = $this->settings->validityDays();
            $distributor->fill([
                'campus_id' => (int) ($application->campus_id ?? 0),
                'parent_user_id' => $application->parent_user_id,
                'status' => DistributionDistributor::STATUS_ACTIVE,
                'approved_at' => now(),
                'approved_by_admin_id' => $admin?->id,
                'expires_at' => $validityDays > 0 ? now()->addDays($validityDays) : null,
            ]);
            if (! $distributor->invite_code) {
                $distributor->invite_code = $this->uniqueInviteCode();
            }
            if (! $distributor->level_code) {
                $distributor->level_code = DistributionDistributor::LEVEL_DEFAULT;
            }
            $distributor->save();

            return $distributor->refresh();
        });
    }

    public function reject(DistributionApplication $application, AdminUser $admin, string $remark): DistributionApplication
    {
        $application->update([
            'status' => DistributionApplication::STATUS_REJECTED,
            'reviewed_by_admin_id' => $admin->id,
            'review_remark' => $remark,
            'reviewed_at' => now(),
        ]);

        return $application->refresh();
    }

    public function disable(DistributionDistributor $distributor): DistributionDistributor
    {
        $distributor->update(['status' => DistributionDistributor::STATUS_DISABLED]);

        return $distributor->refresh();
    }

    public function enable(DistributionDistributor $distributor): DistributionDistributor
    {
        $distributor->update([
            'status' => DistributionDistributor::STATUS_ACTIVE,
            'expires_at' => $this->settings->validityDays() > 0
                ? now()->addDays($this->settings->validityDays())
                : null,
        ]);

        return $distributor->refresh();
    }
    
    /**
     * 后台调整固定上级：null 表示解除绑定。
     */
    public function updateParent(DistributionDistributor $distributor, ?int $parentUserId): DistributionDistributor
    {
        if ($parentUserId !== null) {
            if ($parentUserId === (int) $distributor->user_id) {
                throw ValidationException::withMessages(['parent_user_id' => ['不能把分销员自己设为上级。']]);
            }
            $parent = $this->activeParent($parentUserId);
            if ($parent === null) {
                throw ValidationException::withMessages(['parent_user_id' => ['上级分销员不存在或已失效。']]);
            }
            if ((int) ($parent->parent_user_id ?? 0) === (int) $distributor->user_id) {
                throw ValidationException::withMessages(['parent_user_id' => ['上下级关系会形成环。']]);
            }
        }
        $distributor->update(['parent_user_id' => $parentUserId]);

        return $distributor->refresh();
    }

    public function updateLevel(DistributionDistributor $distributor, string $levelCode): DistributionDistributor
    {
        $distributor->update(['level_code' => $levelCode, 'level_updated_at' => now()]);

        return $distributor->refresh();
    }

    private function uniqueInviteCode(): string
    {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $code = Str::upper(Str::random(8));
            if (! DistributionDistributor::query()->where('invite_code', $code)->exists()) {
                return $code;
            }
        }

        throw ValidationException::withMessages(['invite_code' => ['邀请码生成失败，请重试。']]);
    }
}
