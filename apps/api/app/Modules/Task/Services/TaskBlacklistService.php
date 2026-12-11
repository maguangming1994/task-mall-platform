<?php

namespace App\Modules\Task\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Notification\Services\NotificationBusinessEventService;
use App\Modules\Task\Models\TaskUserBlacklist;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class TaskBlacklistService
{
    public function __construct(private readonly NotificationBusinessEventService $events) {}

    public function isBlacklisted(User $user): bool
    {
        return TaskUserBlacklist::query()->active()->where('user_id', $user->id)->exists();
    }

    public function add(AdminUser $admin, User $user, string $reason, ?CarbonInterface $endsAt = null): TaskUserBlacklist
    {
        if ($user->status !== 'active') {
            throw ValidationException::withMessages(['user_id' => ['只能限制状态正常的用户。']]);
        }
        if ($endsAt !== null && CarbonImmutable::parse($endsAt)->isPast()) {
            throw ValidationException::withMessages(['ends_at' => ['黑名单到期时间必须晚于当前时间。']]);
        }
        $existing = TaskUserBlacklist::query()->active()->where('user_id', $user->id)->first();
        if ($existing !== null) {
            return $existing->loadMissing(['user', 'creator']);
        }

        $entry = TaskUserBlacklist::query()->create([
            'user_id' => $user->id,
            'status' => 'active',
            'reason' => $reason,
            'created_by_admin_id' => $admin->id,
            'starts_at' => now(),
            'ends_at' => $endsAt,
        ])->load(['user', 'creator']);

        $this->notify($entry, 'task_blacklist_added', $reason);

        return $entry;
    }

    public function revoke(AdminUser $admin, TaskUserBlacklist $entry, string $reason): TaskUserBlacklist
    {
        if ($entry->status !== 'active' || $entry->revoked_at !== null) {
            return $entry->loadMissing(['user', 'revoker']);
        }
        $entry->update([
            'status' => 'revoked',
            'revoked_by_admin_id' => $admin->id,
            'revoked_reason' => $reason,
            'revoked_at' => now(),
        ]);

        $this->notify($entry, 'task_blacklist_revoked', $reason);

        return $entry->fresh(['user', 'revoker']);
    }

    /** 把限制与解除都通知到用户，避免用户只能到任务页碰壁才发现。 */
    private function notify(TaskUserBlacklist $entry, string $scene, string $reason): void
    {
        $user = $entry->user;
        if ($user === null) {
            return;
        }
        $deadline = $entry->ends_at === null
            ? ''
            : '（限制至 '.$entry->ends_at->format('Y-m-d H:i').'）';
        $this->events->record(
            $user,
            $scene,
            ['review_note' => $reason, 'deadline' => $scene === 'task_blacklist_added' ? $deadline : '', 'occurred_at' => now()->format('Y-m-d H:i')],
            'task-blacklist:'.$entry->public_id.':'.$scene,
            ['blacklist_id' => $entry->public_id],
        );
    }

    /** @return array{items: array<int,array<string,mixed>>} */
    public function list(string $status = 'active', ?int $campusId = null): array
    {
        $items = TaskUserBlacklist::query()
            ->with(['user', 'creator', 'revoker'])
            ->when($campusId !== null, fn ($query) => $query->whereHas(
                'user',
                fn ($userQuery) => $userQuery->where('campus_id', $campusId),
            ))
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->get()
            ->map(fn (TaskUserBlacklist $entry) => $this->present($entry))
            ->values();

        return ['items' => $items->all()];
    }

    /** @return array<int,array<string,mixed>> */
    public function userCandidates(string $keyword, ?int $campusId = null): array
    {
        return User::query()
            ->where('status', 'active')
            ->when($campusId !== null, fn ($query) => $query->where('campus_id', $campusId))
            ->when($keyword !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('nickname', 'like', '%'.$keyword.'%')
                ->orWhere('public_id', $keyword)))
            ->orderBy('id')
            ->limit(20)
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->public_id,
                'nickname' => $user->nickname,
                'campus' => null,
                'blacklisted' => $this->isBlacklisted($user),
            ])
            ->values()
            ->all();
    }

    /** @return array<string,mixed> */
    public function present(TaskUserBlacklist $entry): array
    {
        return [
            'id' => $entry->public_id,
            'user_id' => $entry->user?->public_id,
            'user_nickname' => $entry->user?->nickname,
            'status' => $entry->status,
            'reason' => $entry->reason,
            'created_by' => $entry->creator?->display_name,
            'created_at' => $entry->created_at?->toIso8601String(),
            'starts_at' => $entry->starts_at?->toIso8601String(),
            'ends_at' => $entry->ends_at?->toIso8601String(),
            'revoked_reason' => $entry->revoked_reason,
            'revoked_by' => $entry->revoker?->display_name,
            'revoked_at' => $entry->revoked_at?->toIso8601String(),
        ];
    }
}
