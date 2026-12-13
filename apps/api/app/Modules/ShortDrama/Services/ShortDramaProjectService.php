<?php

namespace App\Modules\ShortDrama\Services;

use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Services\Providers\VideoProviderContract;
use App\Modules\ShortDrama\Exceptions\ShortDramaException;
use App\Modules\ShortDrama\Jobs\PollShortDramaJob;
use App\Modules\ShortDrama\Jobs\SubmitShortDramaJob;
use App\Modules\ShortDrama\Models\ShortDramaJob;
use App\Modules\ShortDrama\Models\ShortDramaLedger;
use App\Modules\ShortDrama\Models\ShortDramaProject;
use App\Modules\ShortDrama\Models\ShortDramaReview;
use App\Modules\ShortDrama\Models\ShortDramaTenant;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ShortDramaProjectService
{
    public function __construct(private readonly ShortDramaProviderManager $providers) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, int $adminId): ShortDramaProject
    {
        $estimatedCredits = ((int) $data['episodes'] * 200) + 80;
        [$project, $job] = DB::transaction(function () use ($data, $adminId, $estimatedCredits): array {
            $tenant = ShortDramaTenant::query()
                ->where('public_id', (string) $data['tenant_id'])
                ->lockForUpdate()
                ->first();
            if ($tenant === null) {
                throw new ShortDramaException('TENANT_NOT_FOUND', '短剧租户不存在。', 404);
            }
            $this->assertCanHold($tenant, $estimatedCredits);

            $project = ShortDramaProject::query()->create(Arr::only($data, [
                'title', 'story', 'source_path', 'source_name', 'creation_type', 'target_platform',
                'style', 'ratio', 'episodes', 'episode_duration', 'voice_mode', 'video_model',
                'subtitle_mode', 'spec',
            ]) + [
                'tenant_id' => $tenant->id,
                'status' => 'queued',
                'progress' => 0,
                'estimated_credits' => $estimatedCredits,
                'actual_credits' => 0,
                'created_by_admin_id' => $adminId,
                'submitted_at' => now(),
            ]);
            $job = $this->createJob($project, 1);
            $this->hold($tenant, $project, $job, $estimatedCredits);

            return [$project, $job];
        });

        $this->dispatchSubmission($job);

        return $project->fresh(['tenant', 'jobs', 'ledgers']);
    }

    public function submit(int $jobId): void
    {
        $job = ShortDramaJob::query()->with('project')->find($jobId);
        if ($job === null || $job->status !== 'queued') {
            return;
        }
        $project = $job->project;
        $job->update([
            'status' => 'running',
            'progress' => 15,
            'started_at' => now(),
            'error_message' => null,
        ]);
        $project->update(['status' => 'generating', 'progress' => 15, 'error_message' => null]);
        $selected = $this->providers->selectForSubmit((int) $job->tenant_id);

        try {
            $result = $this->providers->run($selected, function (VideoProviderContract $provider, array $config) use ($job, $project, $selected): array {
                if (! $provider->configured()) {
                    throw new ShortDramaException('PROVIDER_NOT_CONFIGURED', '未配置可用的短剧视频供应商。', 503);
                }
                $model = (string) ($selected?->model ?: $provider->model());
                $payload = $this->payload($project, $model);
                $job->update([
                    'provider' => $selected?->vendor ?: $provider->name(),
                    'provider_model' => $model,
                    'payload' => [
                        'provider_public_id' => $selected?->public_id,
                        'request' => $payload,
                    ],
                ]);
                $project->update(['video_model' => $model]);

                return $provider->submit($payload);
            });
        } catch (AiLabException|ShortDramaException $exception) {
            $this->markFailed($job->id, $exception->getMessage());

            return;
        } catch (\Throwable) {
            $this->markFailed($job->id, '提交短剧视频服务失败，请稍后重试。');

            return;
        }

        $job->refresh();
        if (in_array($job->status, ['succeeded', 'failed', 'cancelled'], true)) {
            return;
        }
        $job->update([
            'provider_task_id' => isset($result['provider_task_id']) ? (string) $result['provider_task_id'] : null,
            'result' => ['raw' => $result['raw'] ?? []],
            'progress' => 25,
        ]);
        $project->update(['progress' => 25]);

        if (in_array($result['status'] ?? '', ['failed', 'canceled', 'cancelled'], true)) {
            $this->markFailed($job->id, (string) ($result['error_message'] ?? '视频供应商返回失败。'));

            return;
        }
        if (is_string($result['url'] ?? null) && $result['url'] !== '') {
            $this->completeGeneration($job->id, $result['url'], $result);

            return;
        }
        if ($job->provider_task_id === null) {
            $this->markFailed($job->id, '视频供应商未返回任务号或成片地址。');

            return;
        }

        $this->dispatchPoll($job);
    }

    public function poll(int $jobId): void
    {
        $job = ShortDramaJob::query()->with('project')->find($jobId);
        if ($job === null || $job->status !== 'running') {
            return;
        }
        if ($job->deadline_at !== null && $job->deadline_at->isPast()) {
            $this->markFailed($job->id, '短剧视频生成超时，已退回预扣积分。');

            return;
        }
        if ($job->provider_task_id === null) {
            $this->markFailed($job->id, '短剧任务缺少供应商任务号。');

            return;
        }

        try {
            $result = $this->providers->run(
                $this->providers->forJob($job),
                function (VideoProviderContract $provider) use ($job): array {
                    if (! $provider->configured()) {
                        throw new ShortDramaException('PROVIDER_NOT_CONFIGURED', '短剧视频供应商配置已失效。', 503);
                    }

                    return $provider->fetch($job->provider_task_id);
                },
            );
        } catch (AiLabException|ShortDramaException $exception) {
            $this->markFailed($job->id, $exception->getMessage());

            return;
        } catch (\Throwable) {
            $this->markFailed($job->id, '查询短剧视频生成进度失败，请稍后重试。');

            return;
        }

        $job->refresh();
        if ($job->status !== 'running') {
            return;
        }
        $progress = max((int) $job->progress, (int) ($result['progress'] ?? 0));
        $job->update(['progress' => $progress, 'result' => ['raw' => $result['raw'] ?? []]]);
        $job->project->update(['progress' => min(95, $progress)]);

        if (($result['status'] ?? '') === 'succeeded') {
            if (! is_string($result['url'] ?? null) || $result['url'] === '') {
                $this->markFailed($job->id, '视频供应商未返回成片地址。');

                return;
            }
            $this->completeGeneration($job->id, $result['url'], $result);

            return;
        }
        if (in_array($result['status'] ?? '', ['failed', 'canceled', 'cancelled'], true)) {
            $this->markFailed($job->id, (string) ($result['error_message'] ?? '视频供应商返回失败。'));

            return;
        }

        $this->dispatchPoll($job);
    }

    public function retry(ShortDramaProject $project): ShortDramaProject
    {
        [$project, $job] = DB::transaction(function () use ($project): array {
            $project = ShortDramaProject::query()->lockForUpdate()->findOrFail($project->id);
            if (! in_array($project->status, ['failed', 'cancelled'], true)) {
                throw new ShortDramaException('INVALID_PROJECT_STATE', '仅失败或已取消的项目可以重试。', 409);
            }
            $tenant = ShortDramaTenant::query()->lockForUpdate()->findOrFail($project->tenant_id);
            $this->assertCanHold($tenant, (int) $project->estimated_credits);
            $attempt = ShortDramaJob::query()->where('project_id', $project->id)->count() + 1;
            $job = $this->createJob($project, $attempt);
            $this->hold($tenant, $project, $job, (int) $project->estimated_credits);
            $project->update([
                'status' => 'queued',
                'progress' => 0,
                'actual_credits' => 0,
                'output_url' => null,
                'error_message' => null,
                'review_note' => null,
                'submitted_at' => now(),
                'finished_at' => null,
                'reviewed_at' => null,
            ]);

            return [$project, $job];
        });

        $this->dispatchSubmission($job);

        return $project->fresh(['tenant', 'jobs', 'ledgers']);
    }

    public function cancel(ShortDramaProject $project): ShortDramaProject
    {
        [$project, $jobs] = DB::transaction(function () use ($project): array {
            $project = ShortDramaProject::query()->lockForUpdate()->findOrFail($project->id);
            if (! in_array($project->status, ShortDramaProject::ACTIVE_STATUSES, true)) {
                throw new ShortDramaException('INVALID_PROJECT_STATE', '终态项目不能取消。', 409);
            }
            $jobs = ShortDramaJob::query()
                ->where('project_id', $project->id)
                ->whereIn('status', ['queued', 'running'])
                ->lockForUpdate()
                ->get();
            foreach ($jobs as $job) {
                $job->update(['status' => 'cancelled', 'finished_at' => now(), 'error_message' => '项目已取消。']);
                $this->refund($job, '项目取消，退回预扣积分。');
            }
            ShortDramaReview::query()->where('project_id', $project->id)->where('status', 'pending')->update([
                'status' => 'rejected',
                'note' => '项目已取消。',
                'reviewed_at' => now(),
            ]);
            $project->update(['status' => 'cancelled', 'error_message' => '项目已取消。', 'finished_at' => now()]);

            return [$project, $jobs];
        });

        foreach ($jobs as $job) {
            $this->providers->cancel($job);
        }

        return $project->fresh(['tenant', 'jobs', 'ledgers', 'latestReview']);
    }

    public function cancelJob(ShortDramaJob $job): ShortDramaJob
    {
        if (! in_array($job->status, ['queued', 'running'], true)) {
            throw new ShortDramaException('INVALID_JOB_STATE', '终态任务不能取消。', 409);
        }
        $this->cancel($job->project);

        return $job->fresh(['project', 'ledgers']);
    }

    public function review(ShortDramaProject $project, int $adminId, string $decision, string $riskLevel, ?string $note): ShortDramaProject
    {
        return DB::transaction(function () use ($project, $adminId, $decision, $riskLevel, $note): ShortDramaProject {
            $project = ShortDramaProject::query()->lockForUpdate()->findOrFail($project->id);
            if ($project->status !== 'pending_review') {
                throw new ShortDramaException('INVALID_PROJECT_STATE', '仅待审核项目可以审核。', 409);
            }
            $review = ShortDramaReview::query()
                ->where('project_id', $project->id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->latest('id')
                ->firstOrFail();
            $status = $decision === 'approved' ? 'approved' : 'rejected';
            $review->update([
                'status' => $status,
                'risk_level' => $riskLevel,
                'note' => $note,
                'reviewer_admin_id' => $adminId,
                'reviewed_at' => now(),
            ]);
            $project->update([
                'status' => $status === 'approved' ? 'completed' : 'rejected',
                'review_note' => $note,
                'reviewed_at' => now(),
            ]);

            return $project->fresh(['tenant', 'jobs', 'ledgers', 'latestReview']);
        });
    }

    private function assertCanHold(ShortDramaTenant $tenant, int $credits): void
    {
        if ($tenant->status !== 'active') {
            throw new ShortDramaException('TENANT_DISABLED', '短剧租户已停用。', 409);
        }
        if ($tenant->credit_balance < $credits) {
            throw new ShortDramaException('INSUFFICIENT_CREDITS', '租户积分余额不足。', 422);
        }
        if ($tenant->monthly_used + $credits > $tenant->monthly_quota) {
            throw new ShortDramaException('MONTHLY_QUOTA_EXCEEDED', '租户本月短剧积分配额不足。', 422);
        }
    }

    private function createJob(ShortDramaProject $project, int $attempt): ShortDramaJob
    {
        return ShortDramaJob::query()->create([
            'project_id' => $project->id,
            'tenant_id' => $project->tenant_id,
            'stage' => 'video',
            'status' => 'queued',
            'progress' => 0,
            'attempt' => $attempt,
            'max_attempts' => 12,
            'payload' => [],
            'deadline_at' => now()->addSeconds((int) config('services.short_drama.poll_timeout_seconds', 900)),
        ]);
    }

    private function hold(ShortDramaTenant $tenant, ShortDramaProject $project, ShortDramaJob $job, int $credits): void
    {
        ShortDramaLedger::query()->create([
            'tenant_id' => $tenant->id,
            'project_id' => $project->id,
            'job_id' => $job->id,
            'type' => 'hold',
            'credits' => $credits,
            'status' => 'held',
            'note' => '短剧生成预扣积分。',
        ]);
        $tenant->update([
            'credit_balance' => $tenant->credit_balance - $credits,
            'monthly_used' => $tenant->monthly_used + $credits,
        ]);
    }

    private function completeGeneration(int $jobId, string $url, array $result): void
    {
        DB::transaction(function () use ($jobId, $url, $result): void {
            $job = ShortDramaJob::query()->lockForUpdate()->findOrFail($jobId);
            if ($job->status !== 'running') {
                return;
            }
            $project = ShortDramaProject::query()->lockForUpdate()->findOrFail($job->project_id);
            $hold = ShortDramaLedger::query()
                ->where('job_id', $job->id)
                ->where('type', 'hold')
                ->where('status', 'held')
                ->lockForUpdate()
                ->firstOrFail();
            $hold->update(['status' => 'settled']);
            ShortDramaLedger::query()->create([
                'tenant_id' => $job->tenant_id,
                'project_id' => $project->id,
                'job_id' => $job->id,
                'type' => 'settle',
                'credits' => $hold->credits,
                'status' => 'settled',
                'note' => '短剧生成成功，结算预扣积分。',
            ]);
            $job->update([
                'status' => 'succeeded',
                'progress' => 100,
                'result' => ['raw' => $result['raw'] ?? [], 'url' => $url],
                'error_message' => null,
                'finished_at' => now(),
            ]);
            $project->update([
                'status' => 'pending_review',
                'progress' => 100,
                'actual_credits' => $hold->credits,
                'output_url' => $url,
                'error_message' => null,
                'finished_at' => now(),
            ]);
            ShortDramaReview::query()->create([
                'project_id' => $project->id,
                'tenant_id' => $project->tenant_id,
                'target_type' => 'film',
                'status' => 'pending',
                'risk_level' => 'low',
            ]);
        });
    }

    private function markFailed(int $jobId, string $message): void
    {
        DB::transaction(function () use ($jobId, $message): void {
            $job = ShortDramaJob::query()->lockForUpdate()->find($jobId);
            if ($job === null || in_array($job->status, ['succeeded', 'failed', 'cancelled'], true)) {
                return;
            }
            $project = ShortDramaProject::query()->lockForUpdate()->findOrFail($job->project_id);
            $message = mb_substr($message, 0, 500);
            $job->update(['status' => 'failed', 'error_message' => $message, 'finished_at' => now()]);
            $project->update(['status' => 'failed', 'error_message' => $message, 'finished_at' => now()]);
            $this->refund($job, '短剧生成失败，退回预扣积分。');
        });
    }

    private function refund(ShortDramaJob $job, string $note): void
    {
        $hold = ShortDramaLedger::query()
            ->where('job_id', $job->id)
            ->where('type', 'hold')
            ->where('status', 'held')
            ->lockForUpdate()
            ->first();
        if ($hold === null) {
            return;
        }
        $tenant = ShortDramaTenant::query()->lockForUpdate()->findOrFail($job->tenant_id);
        $hold->update(['status' => 'refunded']);
        ShortDramaLedger::query()->create([
            'tenant_id' => $tenant->id,
            'project_id' => $job->project_id,
            'job_id' => $job->id,
            'type' => 'refund',
            'credits' => $hold->credits,
            'status' => 'refunded',
            'note' => $note,
        ]);
        $tenant->update([
            'credit_balance' => $tenant->credit_balance + $hold->credits,
            'monthly_used' => max(0, $tenant->monthly_used - $hold->credits),
        ]);
    }

    /** @return array<string, mixed> */
    private function payload(ShortDramaProject $project, string $model): array
    {
        $spec = [
            'title' => $project->title,
            'creation_type' => $project->creation_type,
            'target_platform' => $project->target_platform,
            'style' => $project->style,
            'ratio' => $project->ratio,
            'episodes' => $project->episodes,
            'episode_duration' => $project->episode_duration,
            'voice_mode' => $project->voice_mode,
            'subtitle_mode' => $project->subtitle_mode,
            'spec' => $project->spec ?? [],
        ];
        $prompt = "请根据以下完整故事生成短剧成片，不得省略故事情节。\n\n完整故事：\n"
            .$project->story
            ."\n\n制作规格：\n"
            .json_encode($spec, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $input = ['prompt' => $prompt];
        $imageUrl = $project->spec['image_url'] ?? null;
        if (is_string($imageUrl) && $imageUrl !== '') {
            $input['img_url'] = $imageUrl;
        }

        return [
            'model' => $model,
            'input' => $input,
            'parameters' => [
                'resolution' => (string) ($project->spec['resolution'] ?? '480P'),
                'duration' => $project->episode_duration,
                'prompt_extend' => false,
                'watermark' => true,
            ],
        ];
    }

    private function dispatchSubmission(ShortDramaJob $job): void
    {
        SubmitShortDramaJob::dispatch($job->id)
            ->afterCommit()
            ->onQueue((string) config('services.short_drama.queue', 'short-drama'));
    }

    private function dispatchPoll(ShortDramaJob $job): void
    {
        PollShortDramaJob::dispatch($job->id)
            ->delay(now()->addSeconds((int) config('services.short_drama.poll_interval_seconds', 5)))
            ->onQueue((string) config('services.short_drama.queue', 'short-drama'));
    }
}
