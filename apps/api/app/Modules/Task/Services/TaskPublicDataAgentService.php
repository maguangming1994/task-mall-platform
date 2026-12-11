<?php

namespace App\Modules\Task\Services;

use App\Modules\Task\Exceptions\PublicDataAgentLeaseException;
use App\Modules\Task\Models\TaskPublicDataEvidence;
use App\Modules\Task\Support\PublicDataMetric;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TaskPublicDataAgentService
{
    public function __construct(
        private readonly TaskPublicDataCollectorModeService $mode,
        private readonly TaskPublicDataEvidenceService $evidences,
    ) {}

    /** @return array<int,array<string,mixed>> */
    public function lease(string $agentId, int $limit): array
    {
        if (! $this->mode->isLocalAgent()) {
            throw new PublicDataAgentLeaseException('当前不是本地 Agent 采集模式。');
        }
        $limit = min(20, max(1, $limit));
        $leaseSeconds = max(30, (int) config('services.task_public_data.agent.lease_seconds', 120));
        $maxAttempts = max(1, (int) config('services.task_public_data.agent.max_attempts', 3));
        [$jobs, $exhausted] = DB::transaction(function () use ($agentId, $limit, $leaseSeconds, $maxAttempts): array {
            $now = now();
            $candidates = TaskPublicDataEvidence::query()
                ->where(function ($query) use ($now): void {
                    $query->where('link_status', 'pending')
                        ->orWhere(fn ($query) => $query
                            ->where('link_status', 'running')
                            ->whereNotNull('collector_agent_id')
                            ->where('link_leased_until', '<=', $now));
                })
                ->orderBy('id')
                ->limit($limit)
                ->lockForUpdate()
                ->get();
            $jobs = [];
            $exhausted = [];
            foreach ($candidates as $evidence) {
                $attempts = (int) $evidence->link_attempts;
                if ($attempts >= $maxAttempts) {
                    $evidence->update([
                        'link_status' => 'failed', 'link_error' => '本地 Agent 采集重试次数已用完。',
                        'link_finished_at' => now(), 'link_lease_token' => null, 'link_leased_until' => null,
                    ]);
                    $exhausted[] = $evidence->id;

                    continue;
                }
                $token = Str::random(48);
                $evidence->update([
                    'link_status' => 'running', 'link_error' => null, 'link_started_at' => now(),
                    'collector_agent_id' => $agentId, 'link_lease_token' => $token,
                    'link_leased_until' => now()->addSeconds($leaseSeconds), 'link_attempts' => $attempts + 1,
                ]);
                $jobs[] = [
                    'id' => $evidence->public_id,
                    'original_url' => $evidence->original_url,
                    'threshold' => $evidence->threshold_snapshot,
                    'lease_token' => $token,
                    'lease_seconds' => $leaseSeconds,
                    'attempt' => $attempts + 1,
                ];
            }

            return [$jobs, $exhausted];
        });
        foreach ($exhausted as $evidenceId) {
            $this->evidences->compare($evidenceId);
        }

        return $jobs;
    }

    public function applyResult(TaskPublicDataEvidence $evidence, array $data): TaskPublicDataEvidence
    {
        if (! $this->mode->isLocalAgent()) {
            throw new PublicDataAgentLeaseException('采集模式已切换，当前不再接收本地 Agent 结果。');
        }
        $updated = DB::transaction(function () use ($evidence, $data): TaskPublicDataEvidence {
            $locked = TaskPublicDataEvidence::query()->lockForUpdate()->findOrFail($evidence->id);
            $agentId = (string) ($data['agent_id'] ?? '');
            $leaseToken = (string) ($data['lease_token'] ?? '');
            if ($locked->link_status !== 'running'
                || $locked->collector_agent_id !== $agentId
                || ! hash_equals((string) $locked->link_lease_token, $leaseToken)) {
                throw new PublicDataAgentLeaseException;
            }
            if ($locked->link_leased_until === null || $locked->link_leased_until->isPast()) {
                throw new PublicDataAgentLeaseException('采集任务租约已过期，请重新领取。');
            }
            if (($data['status'] ?? null) === 'succeeded') {
                $metrics = PublicDataMetric::normalize((array) ($data['metrics'] ?? []));
                if ($metrics === []) {
                    throw ValidationException::withMessages(['metrics' => ['本地 Agent 未提供可用的互动指标。']]);
                }
                $locked->update([
                    'link_status' => 'succeeded',
                    'normalized_url' => $data['normalized_url'] ?? 'https://www.xiaohongshu.com/explore/'.$data['note_id'],
                    'note_id' => $data['note_id'], 'link_metrics' => $metrics,
                    'link_raw_metrics' => (array) ($data['raw_metrics'] ?? []), 'link_error' => null,
                    'link_finished_at' => now(), 'link_lease_token' => null, 'link_leased_until' => null,
                ]);
            } else {
                $locked->update([
                    'link_status' => 'failed', 'link_error' => mb_substr((string) ($data['error'] ?? '本地 Agent 采集失败。'), 0, 500),
                    'link_finished_at' => now(), 'link_lease_token' => null, 'link_leased_until' => null,
                ]);
            }

            return $locked;
        });
        $this->evidences->compare($updated->id);

        return $updated->fresh();
    }
}
