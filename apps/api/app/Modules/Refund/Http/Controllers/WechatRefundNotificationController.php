<?php

namespace App\Modules\Refund\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payment\Services\WechatPaymentSettingsService;
use App\Modules\Refund\Services\RefundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WechatRefundNotificationController extends Controller
{
    public function store(Request $request, RefundService $service, WechatPaymentSettingsService $settings): Response|JsonResponse
    {
        $service->handleProviderNotification([
            'serial' => $request->header('Wechatpay-Serial'),
            'signature' => $request->header('Wechatpay-Signature'),
            'timestamp' => $request->header('Wechatpay-Timestamp'),
            'nonce' => $request->header('Wechatpay-Nonce'),
        ], $request->getContent());

        if (($settings->effective()['api_version'] ?? 'v3') === 'v2') {
            return response('<xml><return_code><![CDATA[SUCCESS]]></return_code><return_msg><![CDATA[OK]]></return_msg></xml>', 200)
                ->header('Content-Type', 'application/xml');
        }

        return response()->json(['code' => 'SUCCESS', 'message' => '成功']);
    }
}
