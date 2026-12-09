<?php

namespace App\Modules\AiLab\Services;

use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Models\AiLabTemplate;
use App\Modules\AiLab\Support\AiLabErrorCode;
use Illuminate\Support\Collection;

class AiLabTemplateService
{
    /** @return Collection<int, AiLabTemplate> */
    public function activeFor(string $capability): Collection
    {
        return AiLabTemplate::query()
            ->where('capability', $capability)
            ->where('status', 'active')
            ->orderByDesc('sort_weight')
            ->orderBy('id')
            ->get();
    }

    public function findFor(string $capability, ?int $templateId, ?string $code): AiLabTemplate
    {
        $query = AiLabTemplate::query()
            ->where('capability', $capability)
            ->where('status', 'active');

        if ($templateId !== null) {
            $template = $query->whereKey($templateId)->first();
        } elseif ($code !== null && $code !== '') {
            $template = $query->where('code', $code)->first();
        } else {
            $template = $query->orderByDesc('sort_weight')->first();
        }

        if ($template === null) {
            throw new AiLabException(AiLabErrorCode::INVALID_INPUT, '所选模板不存在或已下线。', 422);
        }

        return $template;
    }

    /** @return array<string, mixed> */
    public function present(AiLabTemplate $template): array
    {
        return [
            'id' => $template->public_id,
            'capability' => $template->capability,
            'code' => $template->code,
            'name' => $template->name,
            'description' => $template->description,
            'cover_url' => $template->cover_url,
            'options' => $template->options,
            'version' => $template->version,
            'status' => $template->status,
            'sort_weight' => $template->sort_weight,
        ];
    }

    /** @return array<string, mixed> */
    public function presentForAdmin(AiLabTemplate $template): array
    {
        return $this->present($template) + [
            'system_prompt' => $template->system_prompt,
            'prompt_template' => $template->prompt_template,
            'negative_prompt' => $template->negative_prompt,
            'variables' => $template->variables,
            'created_by_admin_id' => $template->created_by_admin_id,
            'updated_at' => $template->updated_at?->toIso8601String(),
        ];
    }
}
