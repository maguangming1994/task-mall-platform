<?php

namespace App\Modules\Task\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Task\Models\TalentPublisherApplication;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TalentPublisherApplicationService
{
    public function __construct(private readonly TaskPublishingPermissionService $permissions) {}

    public function apply(User $user, ?string $reason, string $idempotencyKey): TalentPublisherApplication
    {
        $hash = $this->fingerprint('talent-publisher-apply:'.$user->id.':'.$idempotencyKey);

        return DB::transaction(function () use ($user, $reason, $hash): TalentPublisherApplication {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['user' => ['当前账号状态不可提交申请。']]);
            }
            if ($locked->can_publish_talent_tasks) {
                throw ValidationException::withMessages(['user' => ['当前账号已开通达人任务发布权限。']]);
            }
            $pending = TalentPublisherApplication::query()
                ->where('user_id', $locked->id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->first();
            if ($pending !== null) {
                return $pending;
            }

            return TalentPublisherApplication::query()->create([
                'user_id' => $locked->id,
                'status' => 'pending',
                'application_reason' => $reason,
                'idempotency_key_hash' => $hash,
            ]);
        });
    }

    public function review(AdminUser $admin, TalentPublisherApplication $application, bool $approved, ?string $note): TalentPublisherApplication
    {
        return DB::transaction(function () use ($admin, $application, $approved, $note): TalentPublisherApplication {
            $locked = TalentPublisherApplication::query()->lockForUpdate()->findOrFail($application->id);
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['status' => ['该申请已处理，请勿重复审核。']]);
            }
            if (! $approved && blank($note)) {
                throw ValidationException::withMessages(['note' => ['驳回申请时必须填写原因。']]);
            }
            $user = User::query()->lockForUpdate()->findOrFail($locked->user_id);
            if ($approved) {
                $this->permissions->grantTalentPublishing($admin, $user);
            }
            $locked->update([
                'status' => $approved ? 'approved' : 'rejected',
                'review_note' => $note,
                'reviewed_by_admin_id' => $admin->id,
                'reviewed_at' => now(),
            ]);

            return $locked->fresh(['user', 'reviewer']);
        });
    }

    /** @return array<string, mixed> */
    public function present(User $user): array
    {
        $application = TalentPublisherApplication::query()
            ->with('reviewer')
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();

        return [
            'can_publish_talent_tasks' => $user->status === 'active' && $user->can_publish_talent_tasks,
            'approved_at' => $user->talent_publisher_approved_at?->toIso8601String(),
            'application' => $application === null ? null : [
                'id' => $application->public_id,
                'status' => $application->status,
                'application_reason' => $application->application_reason,
                'review_note' => $application->review_note,
                'reviewed_by' => $application->reviewer?->display_name,
                'reviewed_at' => $application->reviewed_at?->toIso8601String(),
                'submitted_at' => $application->created_at?->toIso8601String(),
            ],
        ];
    }

    private function fingerprint(string $value): string
    {
        return hash_hmac('sha256', $value, hash('sha256', (string) config('admin_auth.hash_secret')));
    }
}
