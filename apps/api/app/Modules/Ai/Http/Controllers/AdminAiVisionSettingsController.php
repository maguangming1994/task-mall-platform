<?php

namespace App\Modules\Ai\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Ai\Services\AiVisionSettingsService;
use App\Modules\Audit\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminAiVisionSettingsController extends Controller
{
    public function show(AiVisionSettingsService $settings): JsonResponse
    {
        return ApiResponse::success($settings->snapshot());
    }

    public function update(Request $request, AiVisionSettingsService $settings, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'base_url' => ['sometimes', 'url', 'max:255'],
            'model' => ['sometimes', 'string', 'max:120'],
            'api_key' => ['sometimes', 'nullable', 'string', 'max:500'],
            'clear_secret' => ['sometimes', 'boolean'],
            'timeout_seconds' => ['sometimes', 'integer', 'min:5', 'max:120'],
            'reason' => ['required', 'string', 'min:4', 'max:500'],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $reason = $data['reason'];
        unset($data['reason']);

        $before = $settings->snapshot();
        $after = $settings->update($data);
        // 快照中的密钥只有掩码，审计载荷不会包含明文。
        $audit->record($admin, 'ai.vision_settings.update', 'ai_vision_settings', 'ai_vision', $before, $after, $reason);

        return ApiResponse::success($after, 200, 'AI 视觉配置已保存，即时生效。');
    }

    public function test(AiVisionSettingsService $settings, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = request()->user();
        $result = $settings->test();
        $audit->record($admin, 'ai.vision_settings.test', 'ai_vision_settings', 'ai_vision', null, [
            'ok' => $result['ok'], 'message' => $result['message'],
        ], '测试 AI 视觉模型连接。');

        return ApiResponse::success($result);
    }
}
