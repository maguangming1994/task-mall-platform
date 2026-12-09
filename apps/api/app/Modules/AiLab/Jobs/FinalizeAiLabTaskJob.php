<?php

namespace App\Modules\AiLab\Jobs;

use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Models\AiLabTask;
use App\Modules\AiLab\Services\AiLabAssetStorage;
use App\Modules\AiLab\Services\AiLabCostService;
use App\Modules\AiLab\Services\AiLabQuotaService;
use App\Modules\AiLab\Services\AiLabReviewService;
use App\Modules\AiLab\Services\AiLabTaskService;
use App\Modules\AiLab\Support\AiLabCapability;
use App\Modules\AiLab\Support\AiLabErrorCode;
use App\Modules\AiLab\Support\AiLabReviewStatus;
use App\Modules\AiLab\Support\AiLabTaskStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class FinalizeAiLabTaskJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    /**
     * @param  array<string, mixed>  $usage
     */
    public function __construct(
        public readonly int $taskId,
        public readonly string $url,
        public readonly array $usage = [],
    ) {}

    public function handle(
        AiLabTaskService $tasks,
        AiLabAssetStorage $storage,
        AiLabCostService $costs,
        AiLabReviewService $reviews,
        AiLabQuotaService $quotas,
    ): void {
        $task = AiLabTask::query()->find($this->taskId);
        if ($task === null || AiLabTaskStatus::isTerminal($task->status)) {
            return;
        }

        $from = $task->status;
        $task->status = AiLabTaskStatus::FINALIZING;
        $task->progress = 90;
        $task->save();

        try {
            $kind = $task->capability === AiLabCapability::VIDEO ? 'video' : 'image';
            $asset = $storage->download($task, $this->url, $kind);
        } catch (AiLabException $exception) {
            $tasks->markFailed($task, $exception->errorCode, $exception->getMessage(), 'system');

            return;
        } catch (Throwable) {
            $tasks->markFailed($task, AiLabErrorCode::ASSET_UNAVAILABLE, '生成结果保存失败，请稍后重试。', 'system');

            return;
        }

        $costMicros = $task->capability === AiLabCapability::VIDEO
            ? $costs->videoCostFromUsage($this->usage, $task->input_payload ?? [])
            : (int) config('services.ai_lab.pricing.image_micros_per_image', 0);

        $task->status = AiLabTaskStatus::SUCCEEDED;
        $task->progress = 100;
        $task->result_payload = [
            'type' => $kind,
            'asset_id' => $asset->id,
            'width' => $asset->width,
            'height' => $asset->height,
            'duration_ms' => $asset->duration_ms,
        ];
        $task->actual_cost_micros = $costMicros;
        $task->finished_at = now();
        $task->save();

        if ($task->quota_units > 0) {
            $quotas->consume(
                $task->scope_type,
                $task->scope_id,
                $task->capability,
                $task->quota_units,
                'task:'.$task->public_id.':consume',
                $task->id,
                $costMicros,
            );
        }

        $reviews->createForTask($task, $asset, AiLabReviewStatus::PENDING);
        $tasks->event($task, $from, AiLabTaskStatus::SUCCEEDED, 'system', '生成完成，等待内容审核');
    }
}
