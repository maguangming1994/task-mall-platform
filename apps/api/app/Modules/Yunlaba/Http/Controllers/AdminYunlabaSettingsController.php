<?php

namespace App\Modules\Yunlaba\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Yunlaba\Services\YunlabaSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminYunlabaSettingsController extends Controller
{
    public function show(YunlabaSettingsService $settings): JsonResponse
    {
        return ApiResponse::success($settings->snapshot());
    }

    public function update(Request $request, YunlabaSettingsService $settings, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'source' => ['sometimes', 'string', 'max:80'],
            'app_id' => ['sometimes', 'string', 'max:128'],
            'app_secret' => ['sometimes', 'nullable', 'string', 'max:500'],
            'clear_secret' => ['sometimes', 'boolean'],
            'base_url' => ['sometimes', 'url', 'max:255'],
            'timeout_seconds' => ['sometimes', 'integer', 'min:1', 'max:120'],
            'retry_limit' => ['sometimes', 'integer', 'min:1', 'max:30'],
            'reason' => ['required', 'string', 'min:4', 'max:500'],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $reason = $data['reason'];
        unset($data['reason']);
        $before = $settings->snapshot();
        $after = $settings->update($data);
        $audit->record(
            $admin,
            'yunlaba.settings.update',
            'yunlaba_settings',
            'yunlaba',
            $before,
            $after,
            $reason,
        );

        return ApiResponse::success($after, 200, '云喇叭配置已保存。');
    }

    public function channels(YunlabaSettingsService $settings): JsonResponse
    {
        return ApiResponse::success($this->channelPayload($settings->snapshot()));
    }

    public function updateChannels(Request $request, YunlabaSettingsService $settings, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'express_external_enabled' => ['sometimes', 'boolean'],
            'store_external_enabled' => ['sometimes', 'boolean'],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);
        if (! array_key_exists('express_external_enabled', $data) && ! array_key_exists('store_external_enabled', $data)) {
            return ApiResponse::error('VALIDATION_ERROR', '请至少提交一个配送渠道开关。', 422);
        }

        /** @var AdminUser $admin */
        $admin = $request->user();
        $reason = $data['reason'] ?? '调整配送渠道开关';
        unset($data['reason']);

        $before = $this->channelPayload($settings->snapshot());
        $settings->update($data);
        $after = $this->channelPayload($settings->snapshot());
        $audit->record(
            $admin,
            'yunlaba.delivery_channels.update',
            'yunlaba_settings',
            'yunlaba',
            $before,
            $after,
            $reason,
        );

        return ApiResponse::success($after, 200, '配送渠道已更新。');
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, bool>
     */
    private function channelPayload(array $snapshot): array
    {
        return [
            'yunlaba_enabled' => (bool) ($snapshot['enabled'] ?? false),
            'express_external_enabled' => (bool) ($snapshot['express_external_enabled'] ?? true),
            'store_external_enabled' => (bool) ($snapshot['store_external_enabled'] ?? true),
        ];
    }
}
