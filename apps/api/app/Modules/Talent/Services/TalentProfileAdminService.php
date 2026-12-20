<?php

namespace App\Modules\Talent\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Talent\Models\TalentProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 达人主档在后台的运营动作。
 *
 * 停用/恢复必须同时同步 users.is_talent，否则任务大厅、社区标识仍会把停用达人当作达人；
 * 因此状态变更只能通过本服务进行，保证「主档状态 / 用户达人标记 / 审计 / 通知」四者一致。
 */
class TalentProfileAdminService
{
    public function __construct(
        private readonly TalentNotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {}

    public function lifecycle(AdminUser $admin, TalentProfile $profile, array $input): TalentProfile
    {
        return DB::transaction(function () use ($admin, $profile, $input) {
            $locked = TalentProfile::query()->lockForUpdate()->findOrFail($profile->id);
            $action = $input['operation'];
            if ($locked->cooperation_terminated_at ||
                ($action === 'reauthorize' && ! $locked->authorization_invalidated_at) ||
                ($action === 'invalidate' && $locked->authorization_invalidated_at)) {
                throw ValidationException::withMessages(['operation' => '当前状态不可执行该操作。']);
            }
            $patch = match ($action) {
                'renew' => ['certification_expires_at' => $input['expires_at']],
                'invalidate' => ['authorization_invalidated_at' => now()],
                'reauthorize' => ['authorization_invalidated_at' => null, 'reauthorization_requested_at' => null],
                'terminate' => ['cooperation_terminated_at' => now(), 'reauthorization_requested_at' => null],
            };
            $before = $locked->only(array_keys($patch));
            $locked->forceFill($patch)->save();
            $this->audit->record($admin, 'talent_profile.'.$action, 'talent_profile', $locked->public_id,
                $before, $locked->only(array_keys($patch)), $input['reason']);

            return $locked;
        });
    }

    public function changeStatus(AdminUser $admin, TalentProfile $profile, string $status, ?string $reason = null): TalentProfile
    {
        $reason = trim((string) $reason);
        if ($reason === '' && $status === TalentProfile::STATUS_SUSPENDED) {
            $reason = '平台管理员停用达人身份。';
        }

        $changed = DB::transaction(function () use ($admin, $profile, $status, $reason): bool {
            $locked = TalentProfile::query()->lockForUpdate()->findOrFail($profile->id);
            if ($locked->status === $status) {
                return false;
            }
            $before = ['status' => $locked->status];
            $locked->forceFill(['status' => $status])->save();
            $after = ['status' => $status];

            if ($locked->user_id !== null) {
                $user = User::query()->lockForUpdate()->find($locked->user_id);
                if ($user !== null) {
                    $before['is_talent'] = (bool) $user->is_talent;
                    $user->forceFill(['is_talent' => $status === TalentProfile::STATUS_ACTIVE])->save();
                    $after['is_talent'] = (bool) $user->is_talent;
                }
            }

            $this->audit->record(
                $admin,
                $status === TalentProfile::STATUS_SUSPENDED ? 'talent_profile.suspend' : 'talent_profile.resume',
                'talent_profile',
                $locked->public_id,
                $before,
                $after,
                $reason,
            );

            return true;
        });

        $fresh = $profile->fresh();
        if ($changed && $fresh !== null) {
            $this->notifications->statusChanged($fresh, $status === TalentProfile::STATUS_SUSPENDED, $reason);
        }

        return $fresh;
    }
}
