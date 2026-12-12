<?php

namespace App\Modules\Task\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Task\Models\TaskScenario;
use App\Modules\Task\Models\TaskTag;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminTaskPublishOptionController extends Controller
{
    public function index(): JsonResponse
    {
        $scenarios = TaskScenario::query()->orderBy('sort')->orderBy('id')->get()
            ->map(fn (TaskScenario $scenario): array => $this->presentScenario($scenario))->values();
        $tags = TaskTag::query()->orderBy('sort')->orderBy('id')->get()
            ->map(fn (TaskTag $tag): array => $this->presentTag($tag))->values();

        return ApiResponse::success(['scenarios' => $scenarios, 'tags' => $tags]);
    }

    public function storeScenario(Request $request, AuditLogger $audit): JsonResponse
    {
        $scenario = TaskScenario::query()->create($this->validatedScenario($request));
        $after = $this->presentScenario($scenario);
        $audit->record($request->user(), 'task_publish_option.scenario.create', 'task_scenario', (string) $scenario->id, null, $after);

        return ApiResponse::success(['scenario' => $after], 201);
    }

    public function updateScenario(Request $request, TaskScenario $scenario, AuditLogger $audit): JsonResponse
    {
        $before = $this->presentScenario($scenario);
        $data = $this->validatedScenario($request, $scenario);
        // 场景编码已写入历史任务快照，创建后不允许修改。
        $data['code'] = $scenario->code;
        $scenario->update($data);
        $after = $this->presentScenario($scenario->fresh());
        $audit->record($request->user(), 'task_publish_option.scenario.update', 'task_scenario', (string) $scenario->id, $before, $after);

        return ApiResponse::success(['scenario' => $after]);
    }

    public function storeTag(Request $request, AuditLogger $audit): JsonResponse
    {
        $tag = TaskTag::query()->create($this->validatedTag($request));
        $after = $this->presentTag($tag);
        $audit->record($request->user(), 'task_publish_option.tag.create', 'task_tag', (string) $tag->id, null, $after);

        return ApiResponse::success(['tag' => $after], 201);
    }

    public function updateTag(Request $request, TaskTag $tag, AuditLogger $audit): JsonResponse
    {
        $before = $this->presentTag($tag);
        $tag->update($this->validatedTag($request, $tag));
        $after = $this->presentTag($tag->fresh());
        $audit->record($request->user(), 'task_publish_option.tag.update', 'task_tag', (string) $tag->id, $before, $after);

        return ApiResponse::success(['tag' => $after]);
    }

    /** @return array<string, mixed> */
    private function validatedScenario(Request $request, ?TaskScenario $scenario = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:32', 'alpha_dash', Rule::unique('task_scenarios', 'code')->ignore($scenario?->id)],
            'name' => ['required', 'string', 'max:40'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'talent_only' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'enabled' => ['sometimes', 'boolean'],
        ]);
    }

    /** @return array<string, mixed> */
    private function validatedTag(Request $request, ?TaskTag $tag = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:30', Rule::unique('task_tags', 'name')->ignore($tag?->id)],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'enabled' => ['sometimes', 'boolean'],
        ]);
    }

    /** @return array<string, mixed> */
    private function presentScenario(TaskScenario $scenario): array
    {
        return [
            'id' => $scenario->id,
            'code' => $scenario->code,
            'name' => $scenario->name,
            'description' => $scenario->description,
            'talent_only' => $scenario->talent_only,
            'sort' => $scenario->sort,
            'enabled' => $scenario->enabled,
        ];
    }

    /** @return array<string, mixed> */
    private function presentTag(TaskTag $tag): array
    {
        return [
            'id' => $tag->id,
            'name' => $tag->name,
            'sort' => $tag->sort,
            'enabled' => $tag->enabled,
        ];
    }
}
