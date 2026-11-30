<?php

namespace App\Modules\Media\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Media\Models\AgentMediaStorage;
use App\Modules\Media\Services\AgentMediaStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AdminAgentStorageController extends Controller
{
    public function show(AdminUser $adminUser, AgentMediaStorageService $service): JsonResponse
    {
        $this->assertAgent($adminUser);

        return ApiResponse::success($service->present($adminUser, $this->storageFor($adminUser)));
    }

    public function update(Request $request, AdminUser $adminUser, AgentMediaStorageService $service, AuditLogger $audit): JsonResponse
    {
        $this->assertAgent($adminUser);
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'provider' => ['sometimes', 'in:tencent_cos'],
            'endpoint' => ['nullable', 'url:https', 'max:500'],
            'region' => ['nullable', 'string', 'max:80'],
            'bucket' => ['nullable', 'string', 'max:120'],
            'private_bucket' => ['nullable', 'string', 'max:120'],
            'public_base_url' => ['nullable', app()->environment('production') ? 'url:https' : 'url:http,https', 'max:500'],
            'access_key' => ['nullable', 'string', 'max:500'],
            'secret_key' => ['nullable', 'string', 'max:1000'],
        ]);

        $before = $service->present($adminUser, $this->storageFor($adminUser));
        $storage = $service->configure($adminUser, $data);
        /** @var AdminUser $actor */
        $actor = $request->user();
        $audit->record($actor, 'agent.storage_configure', 'agent_media_storage', (string) $storage->id, $before, $service->present($adminUser, $storage));

        return ApiResponse::success($service->present($adminUser, $storage), 200, '代理 COS 存储配置已保存。');
    }

    public function test(Request $request, AdminUser $adminUser, AgentMediaStorageService $service, AuditLogger $audit): JsonResponse
    {
        $this->assertAgent($adminUser);
        $result = $service->test($adminUser);
        /** @var AdminUser $actor */
        $actor = $request->user();
        $audit->record($actor, 'agent.storage_test', 'agent_media_storage', (string) $adminUser->id, null, $result);

        return ApiResponse::success($result);
    }

    private function storageFor(AdminUser $adminUser): ?AgentMediaStorage
    {
        return AgentMediaStorage::query()->where('admin_user_id', $adminUser->id)->first();
    }

    private function assertAgent(AdminUser $adminUser): void
    {
        $isAgent = $adminUser->roles()->whereIn('code', ['region_agent', 'campus_agent'])->exists();
        if ($adminUser->status !== 'active' || ! $isAgent) {
            throw ValidationException::withMessages(['agent' => ['只能为状态正常且具有代理角色的账号配置独立 COS 存储。']]);
        }
    }
}
