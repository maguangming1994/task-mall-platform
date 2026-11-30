<?php

namespace App\Modules\Saobei\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Refund\Services\RefundService;
use App\Modules\Saobei\Contracts\SaobeiPayGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SaobeiRefundNotificationController extends Controller
{
    public function store(Request $request, SaobeiPayGateway $gateway, RefundService $refunds): JsonResponse
    {
        $payload = $gateway->parseRefundNotification([
            'content_type' => $request->header('Content-Type'),
        ], $request->getContent());
        $refunds->handleSaobeiProviderNotification($payload);

        return response()->json(['return_code' => '01', 'return_msg' => 'success']);
    }
}
