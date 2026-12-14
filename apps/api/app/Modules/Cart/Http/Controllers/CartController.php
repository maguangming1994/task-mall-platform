<?php

namespace App\Modules\Cart\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Cart\Models\CartItem;
use App\Modules\Cart\Services\CartService;
use App\Modules\Operations\Services\ModuleGateService;
use App\Modules\Product\Models\ProductSku;
use App\Modules\Store\Models\StoreProductSku;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CartController extends Controller
{
    public function show(Request $request, CartService $service): JsonResponse
    {
        /** @var User $user */ $user = $request->user();

        return ApiResponse::success($service->present($user));
    }

    public function store(Request $request, CartService $service, ModuleGateService $gates): JsonResponse
    {
        $data = $request->validate([
            'sku_id' => ['required', 'string', 'size:26'],
            'purchase_mode' => ['required', 'in:cash,points,cash_points'],
            'quantity' => ['required', 'integer', 'min:1'],
            'attributes' => ['sometimes', 'array', 'max:20'],
            'attributes.*.name' => ['required', 'string', 'max:40'],
            'attributes.*.options' => ['required', 'array', 'max:20'],
            'attributes.*.options.*' => ['string', 'max:40'],
            'toppings' => ['sometimes', 'array', 'max:20'],
            'toppings.*.name' => ['required', 'string', 'max:40'],
            'toppings.*.options' => ['required', 'array', 'max:20'],
            'toppings.*.options.*' => ['string', 'max:40'],
        ]);
        /** @var User $user */ $user = $request->user();
        $sku = ProductSku::query()->where('public_id', $data['sku_id'])->first();
        if ($sku !== null) {
            $service->add($user, $sku, $data['purchase_mode'], $data['quantity']);
        } else {
            $storeSku = StoreProductSku::query()->where('public_id', $data['sku_id'])->firstOrFail();
            // 门店模块关闭时禁止新增门店商品，避免绕过前端直接下单点餐。
            if (! $gates->effectiveForRequest($request, 'module_store')) {
                return ApiResponse::error('MODULE_DISABLED', '校园门店当前未开放，敬请期待。', 403, ['module' => 'module_store']);
            }
            if ($data['purchase_mode'] !== 'cash') {
                throw ValidationException::withMessages(['purchase_mode' => '门店商品仅支持现金购买。']);
            }
            $service->addStore($user, $storeSku, $data['quantity'], $data['attributes'] ?? [], $data['toppings'] ?? []);
        }

        return ApiResponse::success($service->present($user), 201);
    }

    public function update(Request $request, CartItem $cartItem, CartService $service): JsonResponse
    {
        $data = $request->validate([
            'quantity' => ['sometimes', 'integer', 'min:1'],
            'selected' => ['sometimes', 'boolean'],
            'attributes' => ['sometimes', 'array', 'max:20'],
            'attributes.*.name' => ['required', 'string', 'max:40'],
            'attributes.*.options' => ['required', 'array', 'max:20'],
            'attributes.*.options.*' => ['string', 'max:40'],
            'toppings' => ['sometimes', 'array', 'max:20'],
            'toppings.*.name' => ['required', 'string', 'max:40'],
            'toppings.*.options' => ['required', 'array', 'max:20'],
            'toppings.*.options.*' => ['string', 'max:40'],
        ]);
        /** @var User $user */ $user = $request->user();
        $service->update($user, $cartItem, $data);

        return ApiResponse::success($service->present($user));
    }

    public function destroy(Request $request, CartItem $cartItem, CartService $service): JsonResponse
    {
        /** @var User $user */ $user = $request->user();
        $service->delete($user, $cartItem);

        return ApiResponse::success(null);
    }
}
