<?php

namespace App\Modules\Saobei\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Saobei\Services\SaobeiPaymentSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AdminSaobeiSettingsController extends Controller
{
    public function show(SaobeiPaymentSettingsService $settings): JsonResponse
    {
        return ApiResponse::success($settings->snapshot());
    }

    public function update(Request $request, SaobeiPaymentSettingsService $settings, AuditLogger $audit): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof AdminUser, 401);
        $data = $request->validate([
            'driver' => ['sometimes', 'string', 'in:local,saobei'],
            'inst_no' => ['sometimes', 'string', 'max:32'],
            'merchant_no' => ['sometimes', 'string', 'max:32'],
            'terminal_id' => ['sometimes', 'string', 'max:32'],
            'terminal_key' => ['sometimes', 'nullable', 'string', 'max:255'],
            'brand_no' => ['sometimes', 'string', 'max:32'],
            'split_channel' => ['sometimes', 'string', 'max:16'],
            'platform_account_no' => ['sometimes', 'string', 'max:64'],
            'notify_url' => ['sometimes', 'string', 'max:255'],
            'refund_notify_url' => ['sometimes', 'string', 'max:255'],
            'split_enabled' => ['sometimes', 'boolean'],
            'enabled' => ['sometimes', 'boolean'],
            'timeout_seconds' => ['sometimes', 'integer', 'min:5', 'max:60'],
            'degrade_days' => ['sometimes', 'integer', 'min:1', 'max:180'],
        ]);
        $snapshot = $settings->update($data, $actor);
        $audit->record($actor, 'saobei.settings.update', 'saobei_settings', '1', null, ['fields' => array_keys($data)]);

        return ApiResponse::success($snapshot);
    }

    public function test(SaobeiPaymentSettingsService $settings, AuditLogger $audit): JsonResponse
    {
        try {
            $settings->testSignature();
            $settings->markTest(true, '扫呗支付配置连通性正常。');
        } catch (ValidationException $exception) {
            $message = (string) (collect($exception->errors())->flatten()->first() ?? '连通性测试失败。');
            $settings->markTest(false, $message);
            throw ValidationException::withMessages(['settings' => $message]);
        }

        return ApiResponse::success($settings->snapshot());
    }
}
