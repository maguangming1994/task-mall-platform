<?php

namespace App\Modules\Task\Services;

use App\Models\User;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskClaim;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DispatchAudience
{
    public static function candidates(array $options)
    {
        $query = User::query()->where('users.status', 'active');
        if (! empty($options['school'])) {
            $query->whereIn('users.campus_id', DB::table('campuses')->select('id')->where('name', $options['school']));
        }
        if (! empty($options['talent_only']) || ! empty($options['level']) || ! empty($options['type']) || ! empty($options['followers'])) {
            $talents = TalentProfile::query()->where('status', 'active')->whereNull('cooperation_terminated_at')
                ->whereNull('authorization_invalidated_at')->where(fn ($q) => $q->whereNull('certification_expires_at')->orWhere('certification_expires_at', '>', now()));
            if (! empty($options['level'])) {
                $talents->where('level_code', $options['level']);
            }
            if (! empty($options['type'])) {
                $talents->whereHas('types', fn ($q) => $q->where('type_code', $options['type']));
            }
            if (! empty($options['followers'])) {
                $talents->whereHas('accounts', fn ($q) => $q->where('follower_count', '>=', $options['followers'])->where('status', 'active'));
            }
            $query->whereIn('users.id', $talents->select('user_id'));
        }

        return $query;
    }

    public static function validate(array $content, ?Task $task = null): void
    {
        if (($content['dispatch_mode'] ?? null) !== 'assigned') {
            return;
        }
        $ids = $content['assignee_ids'] ?? [];
        $users = self::candidates(['talent_only' => ! empty($content['talent_only'])])->whereIn('users.public_id', $ids)->pluck('users.id');
        if (! $ids || $users->count() !== count($ids)) {
            throw ValidationException::withMessages(['assignee_ids' => ['请核对 UID、账号状态及达人资格。']]);
        }
        if ($task && DB::table('task_invitation_declines')->where('task_id', $task->id)->whereIn('user_id', $users)->exists()) {
            throw ValidationException::withMessages(['assignee_ids' => ['请先移除已拒绝邀请的用户，再补派。']]);
        }
        if (($content['dispatch_accept'] ?? 'race') === 'race') {
            return;
        }
        $quota = min($content['reward_quota_total'], $content['reward_quota_per_cycle'] ?? PHP_INT_MAX);
        $outside = $task ? TaskClaim::query()->where('task_id', $task->id)->whereNotIn('user_id', $users)
            ->whereIn('slot_status', ['reserved', 'consumed'])->count() : 0;
        if (! empty($content['account_batch']) || count($ids) + $outside > $quota) {
            throw ValidationException::withMessages(['assignee_ids' => ['预留模式要求每人一份，名单人数加已占用的名单外名额不能超过总名额或周期名额。多账号任务请用邀请抢单。']]);
        }
    }

    public static function summary(Task $task, array $content): array
    {
        if (($content['dispatch_accept'] ?? '') !== 'confirm' || ! $task->published_version_no) {
            return [];
        }
        $rows = DB::table('task_invitation_declines as d')->join('users as u', 'u.id', '=', 'd.user_id')
            ->leftJoin('users as r', 'r.id', '=', 'd.replacement_id')->where('d.task_id', $task->id)
            ->get(['u.public_id as original', 'r.public_id as replacement']);

        return [
            'declined_ids' => $rows->whereNull('replacement')->pluck('original')->values()->all(),
            'assignee_ids' => array_values(array_diff([...$content['assignee_ids'], ...$rows->pluck('replacement')->filter()->all()], $rows->whereNotNull('replacement')->pluck('original')->all())),
        ];
    }

    public static function declined(Task $task, User $user): bool
    {
        return DB::table('task_invitation_declines')->where('task_id', $task->id)->where('user_id', $user->id)->exists();
    }
}
