<?php

namespace App\Modules\ExpressPickup\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ExpressPickup\Models\ExpressPickupOrder;
use App\Modules\ExpressPickup\Services\ExpressPickupOrderService;
use App\Modules\Payment\Services\PaymentSceneChannelService;
use App\Modules\Payment\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExpressPickupPaymentController extends Controller
{
    public function store(
        Request $request,
        ExpressPickupOrder $order,
        ExpressPickupOrderService $orders,
        PaymentService $payments,
        PaymentSceneChannelService $sceneChannels,
    ): JsonResponse {
        $data = $request->validate([
            'method' => ['required', 'in:wallet,wechat,saobei'],
            'scene' => ['nullable', 'string', 'max:32'],
        ]);
        $sceneChannels->assertAllowed('express_pickup', $data['method']);
        $key = (string) $request->header('Idempotency-Key');
        abort_unless(strlen($key) >= 12, 422, '缺少有效的 Idempotency-Key。');

        /** @var User $user */
        $user = $request->user();

        if ($data['method'] === 'wallet') {
            $paid = $orders->payWithWallet($user, $order, $key);

            return ApiResponse::success([
                'order' => $orders->present($paid, false),
                'payment' => null,
            ], 200, '钱包支付成功，已通知跑腿接单。');
        }

        $scene = $data['scene'] ?? (string) $request->header('X-Client-Platform', 'wechat-mini');
        $payment = $payments->createExpressPickupPayment($order, $user, $scene, $key, $data['method']);

        return ApiResponse::success([
            'order' => $orders->present($order->fresh(), false),
            'payment' => $payments->present($payment),
        ], 201);
    }
}
