<?php

namespace App\Modules\Yunlaba\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Store\Http\Controllers\Concerns\ResolvesStoreContext;
use App\Modules\Yunlaba\Services\YunlabaDeliveryService;
use App\Modules\Yunlaba\Services\YunlabaPushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreManagerYunlabaDeliveryController extends Controller
{
    use ResolvesStoreContext;

    public function index(Request $request, YunlabaDeliveryService $service): JsonResponse
    {
        $paginator = $service->paginateForStore($this->currentStore($request), $request->all(), $request->input('campus_id'));
        $items = collect($paginator->items())->map(fn ($delivery): array => $service->present($delivery))->values();

        return ApiResponse::success([
            'items' => $items,
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, string $delivery, YunlabaDeliveryService $service): JsonResponse
    {
        $model = $service->findForStore($this->currentStore($request), $delivery);

        return ApiResponse::success($service->present($model, true));
    }

    public function confirm(Request $request, string $delivery, YunlabaDeliveryService $service): JsonResponse
    {
        $this->assertCanManage($request);
        $result = $service->confirmForStore($this->currentStore($request), $delivery, $request->user()->id);

        return ApiResponse::success([
            'delivery' => $service->present($result['delivery']),
            'push_record' => $service->presentPush($result['push_record']),
            'already_confirmed' => $result['already_confirmed'],
        ], 200, $result['already_confirmed'] ? '配送单已确认，未重复创建推送。' : '已确认接单，等待云喇叭创建配送订单。');
    }

    public function urge(Request $request, string $delivery, YunlabaDeliveryService $service, YunlabaPushService $push): JsonResponse
    {
        $this->assertCanManage($request);
        $result = $push->urgeForStoreManager($this->currentStore($request), $delivery);

        return ApiResponse::success([
            'delivery' => $service->present($result['delivery']),
            'push_record' => $service->presentPush($result['push_record']),
        ], 200, '已发起催单，等待云喇叭处理。');
    }
}
