<?php

namespace App\Modules\Cps\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Cps\Models\CpsProxyGoods;
use App\Modules\Cps\Models\CpsProxyOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminCpsProxyController extends Controller
{
    public function goods(Request $request): JsonResponse
    {
        $query = CpsProxyGoods::query()
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('keyword'), fn ($q, $keyword) => $q->where('name', 'like', '%'.$keyword.'%'))
            ->orderByDesc('id');

        return ApiResponse::success($this->paginate($query, $request));
    }

    public function storeGoods(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'source_platform' => ['nullable', 'string', 'max:80'],
            'source_item_id' => ['nullable', 'string', 'max:128'],
            'image_url' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price_cents' => ['required', 'integer', 'min:0'],
            'service_fee_cents' => ['sometimes', 'integer', 'min:0'],
            'status' => ['sometimes', 'in:draft,active,inactive'],
        ]);
        $goods = CpsProxyGoods::query()->create($data);

        return ApiResponse::success($goods, 201, '代购商品已创建。');
    }

    public function updateGoods(Request $request, CpsProxyGoods $goods): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:200'],
            'source_platform' => ['nullable', 'string', 'max:80'],
            'source_item_id' => ['nullable', 'string', 'max:128'],
            'image_url' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price_cents' => ['sometimes', 'integer', 'min:0'],
            'service_fee_cents' => ['sometimes', 'integer', 'min:0'],
            'status' => ['sometimes', 'in:draft,active,inactive'],
        ]);
        $goods->update($data);

        return ApiResponse::success($goods, 200, '代购商品已更新。');
    }

    public function destroyGoods(CpsProxyGoods $goods): JsonResponse
    {
        $goods->delete();

        return ApiResponse::success(null, 200, '代购商品已删除。');
    }

    public function orders(Request $request): JsonResponse
    {
        $query = CpsProxyOrder::query()
            ->with('goods:id,name,status')
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('keyword'), fn ($q, $keyword) => $q->where(fn ($sub) => $sub
                ->where('order_no', 'like', '%'.$keyword.'%')
                ->orWhere('goods_name', 'like', '%'.$keyword.'%')))
            ->orderByDesc('id');

        return ApiResponse::success($this->paginate($query, $request));
    }

    public function updateOrder(Request $request, CpsProxyOrder $order): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:pending,purchasing,purchased,shipped,completed,cancelled'],
            'remark' => ['nullable', 'string', 'max:500'],
        ]);
        $order->update($data);

        return ApiResponse::success($order, 200, '代购订单已更新。');
    }

    /** @return array{items: mixed, pagination: array<string, int>} */
    private function paginate($query, Request $request): array
    {
        $page = max(1, (int) $request->query('page', 1));
        $pageSize = min(100, max(1, (int) $request->query('page_size', 20)));
        $total = (clone $query)->count();
        $items = $query->forPage($page, $pageSize)->get()->values();

        return [
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'page_size' => $pageSize,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $pageSize)),
            ],
        ];
    }
}
