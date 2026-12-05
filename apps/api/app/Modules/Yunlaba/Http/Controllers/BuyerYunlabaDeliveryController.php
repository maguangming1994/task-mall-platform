<?php

namespace App\Modules\Yunlaba\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Yunlaba\Services\YunlabaDeliveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BuyerYunlabaDeliveryController extends Controller
{
    /** 买家按订单号查询自己的云喇叭配送进度；越权或无配送单返回 404。 */
    public function show(Request $request, YunlabaDeliveryService $service): JsonResponse
    {
        $validated = $request->validate([
            'business_type' => ['required', 'in:express_pickup,store_order'],
            'order_no' => ['required', 'string'],
        ]);

        $delivery = $service->findForBuyer(
            (int) $request->user()->id,
            $validated['business_type'],
            $validated['order_no'],
        );

        if ($delivery === null) {
            abort(404);
        }

        return ApiResponse::success($service->present($delivery, false, true));
    }
}
