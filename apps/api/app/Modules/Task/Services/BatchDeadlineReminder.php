<?php

namespace App\Modules\Task\Services;

use App\Modules\Notification\Services\NotificationBusinessEventService;
use App\Modules\Task\Models\TaskClaim;
use Illuminate\Support\Facades\Schema;

final class BatchDeadlineReminder
{
    public const SCENE = 'task_batch_due_soon';

    public static function context(TaskClaim $claim): array
    {
        $account = $claim->task_snapshot['selected_account'] ?? null;
        if (! $claim->batch_ref || ! $account) {
            return [];
        }

        return [
            'batch_ref' => $claim->batch_ref,
            'batch_position' => $claim->batchPosition(),
            'account_handle' => $account['handle'],
        ];
    }

    public static function eligible(TaskClaim $claim): bool
    {
        return $claim->batch_ref && $claim->slot_status === 'reserved'
            && in_array($claim->status, ['claimed', 'withdrawn', 'rejected'], true)
            && $claim->completion_deadline_at?->lte(now()->addHour())
            && app(TaskClaimService::class)->hasSubmissionWindow($claim);
    }

    public function run(NotificationBusinessEventService $events): void
    {
        if (! Schema::hasColumn('task_claims', 'batch_ref')) {
            return;
        }
        TaskClaim::query()->whereNotNull('batch_ref')->where('slot_status', 'reserved')
            ->whereIn('status', ['claimed', 'withdrawn', 'rejected'])
            ->where('completion_deadline_at', '>', now())->where('completion_deadline_at', '<=', now()->addHour())
            ->with('user')->eachById(function (TaskClaim $claim) use ($events) {
                if (! $claim->user || ! self::eligible($claim)) {
                    return;
                }
                $data = self::context($claim);
                if (! $data) {
                    return;
                }
                $deadline = $claim->completion_deadline_at;
                $title = '第'.$data['batch_position'].'份 · '.($claim->task_snapshot['title'] ?? '任务');
                $taskId = $claim->task_snapshot['task_id'] ?? '';
                $events->record($claim->user, self::SCENE, [
                    'task_title' => $title, 'deadline' => $deadline->format('Y-m-d H:i'),
                    'task_claim_id' => $claim->public_id, 'task_id' => $taskId,
                    'occurred_at' => now()->format('Y-m-d H:i'),
                ], 'task:'.$claim->public_id.':due:'.$deadline->timestamp, $data + [
                    'task_claim_id' => $claim->public_id, 'task_id' => $taskId, 'due_at' => $deadline->timestamp,
                ]);
            }, 100);
    }
}
