<?php

namespace App\Modules\Task\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Task\Models\TaskPublicDataCollectorSetting;
use App\Modules\Task\Models\TaskPublicDataEvidence;
use App\Modules\Task\Services\TaskPublicDataCollectorModeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AdminTaskPublicDataCollectorController extends Controller
{
    public function show(TaskPublicDataCollectorModeService $mode): JsonResponse
    {
        return ApiResponse::success($this->state($mode));
    }

    public function update(Request $request, TaskPublicDataCollectorModeService $mode, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'in:server,local_agent'],
            'reason' => ['required', 'string', 'min:1', 'max:500'],
        ]);
        if ($data['mode'] === TaskPublicDataCollectorModeService::MODE_LOCAL_AGENT
            && trim((string) config('services.task_public_data.agent.token')) === '') {
            throw ValidationException::withMessages(['mode' => ['请先配置 TASK_PUBLIC_DATA_AGENT_TOKEN 并启动本地 Agent，再切换到本地采集。']]);
        }
        /** @var AdminUser $admin */
        $admin = $request->user();
        $before = $this->state($mode);
        $result = $mode->update($data['mode'], $admin);
        $after = [...$this->state($mode), 'dispatched' => $result['dispatched']];
        $audit->record($admin, 'task.public_data_collector.update', 'task_public_data_collector', 'settings', $before, $after, $data['reason']);

        return ApiResponse::success($after);
    }

    /** @return array<string,mixed> */
    private function state(TaskPublicDataCollectorModeService $mode): array
    {
        $setting = TaskPublicDataCollectorSetting::query()->find(1);

        return [
            'mode' => $mode->mode(),
            'server_enabled' => (bool) config('services.task_public_data.collector.enabled'),
            'agent_configured' => trim((string) config('services.task_public_data.agent.token')) !== '',
            'agent_lease_seconds' => (int) config('services.task_public_data.agent.lease_seconds', 120),
            'agent_max_attempts' => (int) config('services.task_public_data.agent.max_attempts', 3),
            'stats' => [
                'pending' => TaskPublicDataEvidence::query()->where('link_status', 'pending')->count(),
                'running' => TaskPublicDataEvidence::query()->where('link_status', 'running')->count(),
                'failed_24h' => TaskPublicDataEvidence::query()->where('link_status', 'failed')->where('link_finished_at', '>=', now()->subDay())->count(),
            ],
            'updated_at' => $setting?->updated_at?->toIso8601String(),
        ];
    }
}
