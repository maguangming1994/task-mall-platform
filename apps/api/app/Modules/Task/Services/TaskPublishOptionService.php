<?php

namespace App\Modules\Task\Services;

use App\Modules\Task\Models\TaskScenario;
use App\Modules\Task\Models\TaskTag;

class TaskPublishOptionService
{
    /** @return list<array{code: string, name: string, description: string|null, talent_only: bool}> */
    public function scenarios(): array
    {
        return TaskScenario::query()
            ->where('enabled', true)
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->map(fn (TaskScenario $scenario): array => [
                'code' => $scenario->code,
                'name' => $scenario->name,
                'description' => $scenario->description,
                'talent_only' => $scenario->talent_only,
            ])
            ->values()
            ->all();
    }

    /** @return list<array{id: int, name: string}> */
    public function tags(): array
    {
        return TaskTag::query()
            ->where('enabled', true)
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(fn (TaskTag $tag): array => ['id' => $tag->id, 'name' => $tag->name])
            ->values()
            ->all();
    }

    /** @return list<string> */
    public function scenarioCodes(): array
    {
        return TaskScenario::query()->where('enabled', true)->pluck('code')->all();
    }

    public function isTalentScenario(string $code): bool
    {
        return (bool) TaskScenario::query()
            ->where('enabled', true)
            ->where('code', $code)
            ->value('talent_only');
    }
}
