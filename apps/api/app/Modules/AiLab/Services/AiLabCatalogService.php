<?php

namespace App\Modules\AiLab\Services;

use App\Modules\AiLab\Models\AiLabTask;
use App\Modules\AiLab\Support\AiLabCapability;
use App\Modules\AiLab\Support\AiLabTaskStatus;

class AiLabCatalogService
{
    public function __construct(
        private readonly AiLabCapabilityService $capabilities,
        private readonly AiLabTemplateService $templates,
        private readonly AiLabQuotaService $quotas,
        private readonly AiLabCreditService $credits,
        private readonly AiLabPresenter $presenter,
    ) {}

    /** @return array<string, mixed> */
    public function catalog(string $scopeType, int $scopeId): array
    {
        $items = [];
        foreach (AiLabCapability::all() as $capability) {
            $status = $this->capabilities->status($capability);
            $items[] = $status + [
                'templates' => $this->templates->activeFor($capability)
                    ->map(fn ($template) => $this->templates->present($template))
                    ->all(),
                'quota' => $this->quotas->snapshot($scopeType, $scopeId, $capability),
                'limits' => [
                    'max_prompt_chars' => (int) config('services.ai_lab.limits.max_prompt_chars', 1500),
                    'max_active' => (int) config("services.ai_lab.limits.max_active.{$capability}", 1),
                ],
            ];
        }

        $recent = AiLabTask::query()
            ->where('scope_type', $scopeType)
            ->where('scope_id', $scopeId)
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (AiLabTask $task) => $this->presenter->task($task))
            ->all();

        $active = AiLabTask::query()
            ->where('scope_type', $scopeType)
            ->where('scope_id', $scopeId)
            ->whereIn('status', AiLabTaskStatus::active())
            ->orderByDesc('id')
            ->first();

        return [
            'scope' => ['type' => $scopeType, 'id' => $scopeId],
            'module' => ['code' => 'module_ai_lab', 'enabled' => true],
            'capabilities' => $items,
            'credits' => in_array($scopeType, ['store', 'user'], true) ? $this->credits->snapshot($scopeType, $scopeId) : null,
            'credit_prices' => [
                'copy' => (int) config('services.ai_lab.credits.prices.copy', 1),
                'image' => (int) config('services.ai_lab.credits.prices.image', 10),
                'video_base_5s' => (int) config('services.ai_lab.credits.prices.video_base_5s', 100),
                'resolution_multiplier' => config('services.ai_lab.credits.resolution_multiplier', []),
            ],
            'recent_tasks' => $recent,
            'active_task' => $active !== null ? $this->presenter->task($active) : null,
        ];
    }
}
