<?php

namespace App\Modules\AiLab\Jobs;

use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Models\AiLabTask;
use App\Modules\AiLab\Services\AiLabTaskService;
use App\Modules\AiLab\Services\Providers\ProviderFactory;
use App\Modules\AiLab\Support\AiLabCapability;
use App\Modules\AiLab\Support\AiLabErrorCode;
use App\Modules\AiLab\Support\AiLabTaskStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

class PollAiLabTaskJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly int $taskId) {}

    public function handle(AiLabTaskService $tasks, ProviderFactory $providers): void
    {
        $task = AiLabTask::query()->find($this->taskId);
        if ($task === null || AiLabTaskStatus::isTerminal($task->status)) {
            return;
        }
        if ($task->provider_task_id === null) {
            return;
        }

        try {
            $provider = $task->capability === AiLabCapability::IMAGE
                ? $providers->image()
                : $providers->video();
            $result = $provider->fetch($task->provider_task_id);
        } catch (AiLabException $exception) {
            $tasks->markFailed($task, $exception->errorCode, $exception->getMessage(), 'provider');

            return;
        } catch (\Throwable) {
            $tasks->markFailed($task, AiLabErrorCode::PROVIDER_FAILED, '查询生成进度失败，请稍后重试。', 'provider');

            return;
        }

        $task->progress = max($task->progress, (int) ($result['progress'] ?? 0));
        $task->save();

        if (($result['status'] ?? '') === 'succeeded') {
            $url = $result['url'] ?? null;
            if (! is_string($url) || $url === '') {
                $tasks->markFailed($task, AiLabErrorCode::ASSET_UNAVAILABLE, '生成服务未返回结果地址。', 'provider');

                return;
            }

            $from = $task->status;
            $task->status = AiLabTaskStatus::FINALIZING;
            $task->progress = 90;
            $task->save();
            $tasks->event($task, $from, AiLabTaskStatus::FINALIZING, 'job', '生成完成，正在下载结果');

            FinalizeAiLabTaskJob::dispatch($task->id, $url, $result['usage'] ?? [])->onQueue('ai-lab');

            return;
        }

        if (in_array($result['status'] ?? '', ['failed', 'canceled'], true)) {
            $tasks->markFailed(
                $task,
                AiLabErrorCode::PROVIDER_FAILED,
                (string) ($result['error_message'] ?? '生成服务返回失败。'),
                'provider',
            );

            return;
        }

        if ($task->deadline_at !== null && $task->deadline_at->isPast()) {
            $tasks->markFailed($task, AiLabErrorCode::PROVIDER_TIMEOUT, '生成超时，请稍后重试。', 'system');

            return;
        }

        $cacheKey = 'ai-lab:poll:'.$task->id;
        $attempt = (int) Cache::get($cacheKey, 0) + 1;
        Cache::put($cacheKey, $attempt, now()->addHour());
        $delays = [5, 10, 15, 20, 30];
        $delay = $delays[min($attempt - 1, count($delays) - 1)] ?? 30;

        PollAiLabTaskJob::dispatch($task->id)->delay(now()->addSeconds($delay))->onQueue('ai-lab');
    }
}
