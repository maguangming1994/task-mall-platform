<?php

namespace App\Modules\Payment\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Payment\Services\PaymentSceneChannelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminPaymentCenterController extends Controller
{
    public function scenes(PaymentSceneChannelService $scenes): JsonResponse
    {
        return ApiResponse::success(['scenes' => $scenes->catalog()]);
    }

    public function updateScene(
        Request $request,
        string $scene,
        PaymentSceneChannelService $scenes,
        AuditLogger $audit,
    ): JsonResponse {
        $actor = $request->user();
        abort_unless($actor instanceof AdminUser, 401);
        $data = $request->validate([
            'channels' => ['required', 'array'],
            'channels.*.channel' => ['required', 'string', 'in:wallet,wechat,saobei'],
            'channels.*.enabled' => ['sometimes', 'boolean'],
            'channels.*.is_default' => ['sometimes', 'boolean'],
            'channels.*.sort_order' => ['sometimes', 'integer', 'min:0', 'max:999'],
            'channels.*.label' => ['sometimes', 'nullable', 'string', 'max:40'],
            'channels.*.subtitle' => ['sometimes', 'nullable', 'string', 'max:120'],
            'channels.*.unavailable_reason' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);
        $payload = $scenes->updateScene($scene, $data['channels'], $actor);
        $audit->record($actor, 'payment.scene.update', 'payment_scene_channels', $scene, null, [
            'channels' => collect($data['channels'])->map(fn (array $channel): array => [
                'channel' => $channel['channel'],
                'enabled' => (bool) ($channel['enabled'] ?? true),
                'is_default' => (bool) ($channel['is_default'] ?? false),
            ])->all(),
        ]);

        return ApiResponse::success($payload);
    }

    public function cashier(PaymentSceneChannelService $scenes): JsonResponse
    {
        return ApiResponse::success($scenes->cashier());
    }

    public function updateCashier(
        Request $request,
        PaymentSceneChannelService $scenes,
        AuditLogger $audit,
    ): JsonResponse {
        $actor = $request->user();
        abort_unless($actor instanceof AdminUser, 401);
        $data = $request->validate([
            'brand_name' => ['sometimes', 'string', 'max:40'],
            'payment_description' => ['sometimes', 'string', 'max:120'],
            'footer_tip' => ['sometimes', 'string', 'max:120'],
        ]);
        $payload = $scenes->updateCashier($data);
        $audit->record($actor, 'payment.cashier.update', 'payment_cashier_settings', '1', null, ['fields' => array_keys($data)]);

        return ApiResponse::success($payload);
    }
}
