<?php

namespace App\Modules\AiLab\Services;

use App\Modules\AiLab\Models\AiLabAsset;
use App\Modules\AiLab\Models\AiLabCreditLedger;
use App\Modules\AiLab\Models\AiLabQuota;
use App\Modules\AiLab\Models\AiLabTask;
use App\Modules\AiLab\Models\AiLabTemplate;
use App\Modules\AiLab\Models\AiLabUsageLedger;

class AiLabPresenter
{
    public function __construct(private readonly AiLabAssetStorage $storage) {}

    /** @return array<string, mixed> */
    public function task(AiLabTask $task, bool $detail = false): array
    {
        $input = $task->input_payload ?? [];
        unset($input['image_payload']);

        $payload = [
            'id' => $task->public_id,
            'capability' => $task->capability,
            'stage' => $task->stage,
            'status' => $task->status,
            'progress' => $task->progress,
            'title' => $task->title,
            'review_status' => $task->review_status,
            'ai_generated' => $task->ai_generated,
            'quota_units' => $task->quota_units,
            'billing_mode' => $task->billing_mode,
            'credit_units' => $task->credit_units,
            'estimated_cost_micros' => $task->estimated_cost_micros,
            'actual_cost_micros' => $task->actual_cost_micros,
            'error_code' => $task->error_code,
            'error_message' => $task->error_message,
            'input' => $input,
            'result' => $this->result($task),
            'created_at' => $task->created_at?->toIso8601String(),
            'finished_at' => $task->finished_at?->toIso8601String(),
        ];

        if ($detail) {
            $ledger = $task->credit_units > 0 ? AiLabCreditLedger::class : AiLabUsageLedger::class;
            $payload['billing_refunded'] = ($task->credit_units > 0 || $task->quota_units > 0)
                && $ledger::query()->where('task_id', $task->id)->where('type', 'refund')->exists();
            $payload['prompt_snapshot'] = $task->prompt_snapshot;
            $payload['provider'] = $task->provider;
            $payload['provider_model'] = $task->provider_model;
            $payload['provider_task_id'] = $task->provider_task_id;
            $payload['assets'] = $task->assets()
                ->orderBy('id')
                ->get()
                ->map(fn (AiLabAsset $asset) => $this->asset($asset))
                ->all();
            $payload['events'] = $task->events()
                ->orderBy('id')
                ->get()
                ->map(fn ($event) => [
                    'from_status' => $event->from_status,
                    'to_status' => $event->to_status,
                    'source' => $event->source,
                    'message' => $event->message,
                    'created_at' => $event->created_at?->toIso8601String(),
                ])
                ->all();
        }

        return $payload;
    }

    /** @return array<string, mixed> */
    public function asset(AiLabAsset $asset): array
    {
        return [
            'id' => $asset->public_id,
            'kind' => $asset->kind,
            'mime_type' => $asset->mime_type,
            'size_bytes' => $asset->size_bytes,
            'width' => $asset->width,
            'height' => $asset->height,
            'duration_ms' => $asset->duration_ms,
            'review_status' => $asset->review_status,
            'ai_generated' => $asset->ai_generated,
            'url' => $this->storage->temporaryUrl($asset),
            'expires_at' => $asset->expires_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function template(AiLabTemplate $template): array
    {
        return app(AiLabTemplateService::class)->present($template);
    }

    /** @return array<string, mixed> */
    public function quota(AiLabQuota $quota): array
    {
        return [
            'period' => $quota->period,
            'limit' => $quota->monthly_limit,
            'bonus' => $quota->bonus_units,
            'used' => $quota->used_units,
            'reserved' => $quota->reserved_units,
            'available' => $quota->availableUnits(),
        ];
    }

    /** @return array<string, mixed>|null */
    private function result(AiLabTask $task): ?array
    {
        $result = $task->result_payload;
        if (! is_array($result) || $result === []) {
            return null;
        }

        if (($result['type'] ?? null) === 'copy') {
            return [
                'type' => 'copy',
                'content' => $result['content'] ?? '',
                'disclosure' => $result['disclosure'] ?? '内容由 AI 生成，请核对后使用。',
            ];
        }

        $assetId = $result['asset_id'] ?? null;
        $asset = $assetId !== null ? AiLabAsset::query()->find($assetId) : null;

        return [
            'type' => $result['type'] ?? $task->capability,
            'asset' => $asset !== null ? $this->asset($asset) : null,
            'width' => $result['width'] ?? null,
            'height' => $result['height'] ?? null,
            'duration_ms' => $result['duration_ms'] ?? null,
        ];
    }
}
