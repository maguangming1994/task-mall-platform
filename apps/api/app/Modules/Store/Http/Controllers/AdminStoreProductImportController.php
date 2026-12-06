<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Services\StoreProductBatchService;
use App\Modules\Store\Services\StoreProductImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminStoreProductImportController extends Controller
{
    public function template(StoreProductImportService $imports): Response
    {
        $content = $imports->template();

        return response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="store-product-import-template.xlsx"',
            'Content-Length' => strlen($content),
        ]);
    }

    public function import(Request $request, StoreProductImportService $imports): JsonResponse
    {
        $data = $request->validate([
            'store_id' => ['required', 'string', 'size:26'],
            'file' => ['required', 'file', 'mimes:xlsx', 'max:8192'],
            'publish' => ['sometimes', 'boolean'],
        ]);
        $store = Store::query()->where('public_id', $data['store_id'])->firstOrFail();
        $result = $imports->import(
            $store,
            $store->owner()->firstOrFail(),
            $data['file'],
            $store->campus_id === null ? null : (int) $store->campus_id,
            (bool) ($data['publish'] ?? false),
        );

        return ApiResponse::success($result, 200, "已为门店导入 {$result['created_count']} 个商品，失败 {$result['failed_count']} 行。");
    }

    public function batch(Request $request, StoreProductBatchService $batch): JsonResponse
    {
        $data = $request->validate([
            'store_id' => ['required', 'string', 'size:26'],
            'product_ids' => ['required', 'array', 'min:1', 'max:200'],
            'product_ids.*' => ['string', 'size:26'],
            'operation' => ['required', 'in:add_toppings,add_attributes,update_price'],
            'group' => ['required_if:operation,add_toppings,add_attributes', 'array'],
            'group.name' => ['required_if:operation,add_toppings,add_attributes', 'string', 'max:40'],
            'group.selection' => ['sometimes', 'in:single,multi'],
            'group.min' => ['sometimes', 'integer', 'min:0', 'max:20'],
            'group.max' => ['sometimes', 'integer', 'min:0', 'max:20'],
            'group.options' => ['required_if:operation,add_toppings,add_attributes', 'array', 'min:1', 'max:20'],
            'group.options.*.name' => ['required', 'string', 'max:40'],
            'group.options.*.cash_amount' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'price_mode' => ['required_if:operation,update_price', 'in:set,delta,percent'],
            'price_direction' => ['sometimes', 'in:increase,decrease'],
            'price_value' => ['required_if:operation,update_price', 'integer', 'min:0', 'max:10000000'],
        ]);
        $store = Store::query()->where('public_id', $data['store_id'])->firstOrFail();
        $result = $batch->apply($store, $data['product_ids'], $data);

        return ApiResponse::success($result, 200, '批量操作已完成。');
    }
}
