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

class SubmitAiLabTaskJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public readonly int $taskId) {}

    public function handle(AiLabTaskService $tasks, ProviderFactory $providers): void
    {
        $task = AiLabTask::query()->find($this->taskId);
        if ($task === null || AiLabTaskStatus::isTerminal($task->status)) {
            return;
        }

        $from = $task->status;
        $task->status = AiLabTaskStatus::RUNNING;
        $task->progress = 15;
        $task->submitted_at = now();
        $task->save();
        $tasks->event($task, $from, AiLabTaskStatus::RUNNING, 'job', '已提交生成服务');

        try {
            if ($task->capability === AiLabCapability::IMAGE) {
                $provider = $providers->image();
            } elseif ($task->capability === AiLabCapability::VIDEO) {
                $provider = $providers->video();
            } else {
                return;
            }

            $result = $provider->submit($this->payload($task, $provider->model()));
        } catch (AiLabException $exception) {
            $tasks->markFailed($task, $exception->errorCode, $exception->getMessage(), 'provider');

            return;
        } catch (\Throwable $exception) {
            $tasks->markFailed($task, AiLabErrorCode::PROVIDER_FAILED, '提交生成服务失败，请稍后重试。', 'provider');

            return;
        }

        $task->provider_task_id = $result['provider_task_id'] ?? null;
        $task->provider_request_id = $result['raw']['request_id'] ?? null;
        $task->progress = 25;
        $task->save();

        if (($result['url'] ?? null) !== null) {
            FinalizeAiLabTaskJob::dispatch($task->id, (string) $result['url'], [])->onQueue('ai-lab');

            return;
        }

        PollAiLabTaskJob::dispatch($task->id)->delay(now()->addSeconds(5))->onQueue('ai-lab');
    }

    /** @return array<string, mixed> */
    private function payload(AiLabTask $task, string $model): array
    {
        /** @var array<string, mixed> $input */
        $input = $task->input_payload ?? [];
        $prompt = (string) $task->prompt_snapshot;
        $negative = $input['negative_prompt'] ?? null;

        if ($task->capability === AiLabCapability::IMAGE) {
            $payload = [
                'model' => $model,
                'input' => ['prompt' => $prompt],
                'parameters' => [
                    'size' => (string) ($input['size'] ?? '720*1280'),
                    'n' => 1,
                    'prompt_extend' => false,
                    'watermark' => true,
                ],
            ];
            if (is_string($negative) && $negative !== '') {
                $payload['input']['negative_prompt'] = $negative;
            }

            return $payload;
        }

        $payload = [
            'model' => $model,
            'input' => [
                'prompt' => $prompt,
                'img_url' => (string) ($input['image_payload'] ?? ''),
            ],
            'parameters' => [
                'resolution' => (string) ($input['resolution'] ?? '480P'),
                'duration' => (int) ($input['duration'] ?? 10),
                'prompt_extend' => false,
                'watermark' => true,
            ],
        ];
        if (is_string($negative) && $negative !== '') {
            $payload['input']['negative_prompt'] = $negative;
        }

        return $payload;
    }
}
