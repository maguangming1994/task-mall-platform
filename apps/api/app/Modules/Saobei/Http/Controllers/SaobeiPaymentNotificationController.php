<?php

namespace App\Modules\Saobei\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payment\Services\PaymentNotificationService;
use App\Modules\Saobei\Contracts\SaobeiPayGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SaobeiPaymentNotificationController extends Controller
{
    public function store(Request $request, SaobeiPayGateway $gateway, PaymentNotificationService $notifications): JsonResponse
    {
        $trade = $gateway->parseNotification([
            'content_type' => $request->header('Content-Type'),
        ], $request->getContent());
        $notifications->process($trade, ['source' => 'saobei_callback']);

        return response()->json(['return_code' => '01', 'return_msg' => 'success']);
    }
}
