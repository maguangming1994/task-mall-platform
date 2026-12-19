<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Cart\Models\CartItem;
use App\Modules\Store\Http\Controllers\Concerns\ResolvesStoreContext;
use App\Modules\Store\Models\StoreProduct;
use App\Modules\Store\Models\StoreProductSku;
use App\Modules\Store\Services\StoreCatalogService;
use App\Modules\Store\Services\StoreProductBatchService;
use App\Modules\Store\Services\StoreProductImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class StoreManagerProductController extends Controller
{
    use ResolvesStoreContext;

    public function importTemplate(Request $request, StoreProductImportService $imports): Response
    {
        if ($request->query('format') === 'csv') {
            $content = $imports->templateCsv();

            return response($content, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="store-product-import-template.csv"',
                'Content-Length' => strlen($content),
            ]);
        }

        $content = $imports->template();

        return response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="store-product-import-template.xlsx"',
            'Content-Length' => strlen($content),
        ]);
    }

    public function import(Request $request, StoreProductImportService $imports): JsonResponse
    {
        $this->assertCanManage($request);
        $data = $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx,csv', 'max:8192'],
            'publish' => ['sometimes', 'boolean'],
        ]);
        $result = $imports->import(
            $this->currentStore($request),
            $request->user(),
            $data['file'],
            $this->currentCampusId($request),
            (bool) ($data['publish'] ?? false),
        );

        return ApiResponse::success($result, 200, "已导入 {$result['created_count']} 个商品，失败 {$result['failed_count']} 行。");
    }

    public function batch(Request $request, StoreProductBatchService $batch): JsonResponse
    {
        $this->assertCanManage($request);
        $data = $request->validate([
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
        $result = $batch->apply($this->currentStore($request), $data['product_ids'], $data);

        return ApiResponse::success($result, 200, '批量操作已完成。');
    }

    public function index(Request $request, StoreCatalogService $catalog): JsonResponse
    {
        $store = $this->currentStore($request);
        $campusId = $this->currentCampusId($request, false);
        $status = trim((string) $request->query('status', ''));
        $keyword = trim((string) $request->query('keyword', ''));
        $page = max(1, (int) $request->query('page', 1));
        $size = min(50, max(1, (int) $request->query('page_size', 20)));

        $paginator = StoreProduct::query()
            ->where('store_id', $store->id)
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($keyword !== '', fn ($query) => $query->where('name', 'like', "%{$keyword}%"))
            ->with(['category', 'skus.inventories'])
            ->latest('id')
            ->paginate($size, ['*'], 'page', $page);

        return ApiResponse::success([
            'items' => $paginator->getCollection()->map(fn (StoreProduct $product): array => $catalog->presentProduct($product, false, $campusId))->all(),
            'pagination' => ['page' => $paginator->currentPage(), 'page_size' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
        ]);
    }

    public function show(Request $request, StoreProduct $storeProduct, StoreCatalogService $catalog): JsonResponse
    {
        $this->assertProduct($request, $storeProduct);

        return ApiResponse::success($catalog->presentProduct($storeProduct, true, $this->currentCampusId($request, false)));
    }

    public function store(Request $request, StoreCatalogService $catalog): JsonResponse
    {
        $this->assertCanManage($request);
        $campusId = $this->currentCampusId($request);
        $data = $this->validateInput($request);
        $product = $catalog->create($this->currentStore($request), $request->user(), $data, $campusId);

        return ApiResponse::success($catalog->presentProduct($product, true, $campusId), 201, '商品已保存。');
    }

    public function update(Request $request, StoreProduct $storeProduct, StoreCatalogService $catalog): JsonResponse
    {
        $this->assertCanManage($request);
        $this->assertProduct($request, $storeProduct);
        $campusId = $this->currentCampusId($request);
        $data = $this->validateInput($request);
        $version = (int) $request->input('version', 0);
        $product = $catalog->update($storeProduct, $request->user(), $data, $version, $campusId);

        return ApiResponse::success($catalog->presentProduct($product, true, $campusId), 200, '商品已更新。');
    }

    public function status(Request $request, StoreProduct $storeProduct, StoreCatalogService $catalog): JsonResponse
    {
        $this->assertCanManage($request);
        $this->assertProduct($request, $storeProduct);
        $data = $request->validate([
            'action' => ['required', 'in:publish,off_shelf'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:200'],
        ]);
        $product = $catalog->transition($storeProduct, $data['action'], $data['reason'] ?? null, $request->user());

        return ApiResponse::success($catalog->presentProduct($product, true, $this->currentCampusId($request, false)), 200, $data['action'] === 'publish' ? '商品已上架。' : '商品已下架。');
    }

    public function destroy(Request $request, StoreProduct $storeProduct): JsonResponse
    {
        $this->assertCanManage($request);
        $this->assertProduct($request, $storeProduct);

        if ($storeProduct->status === StoreProduct::STATUS_ON_SALE) {
            return ApiResponse::error('PRODUCT_STILL_ON_SALE', '请先下架商品后再删除。', 422);
        }

        DB::transaction(function () use ($storeProduct): void {
            $skuIds = $storeProduct->skus()->pluck('id');
            if ($skuIds->isNotEmpty()) {
                // 清理购物车引用，避免用户结算已删除商品。
                CartItem::query()->whereIn('store_sku_id', $skuIds)->delete();
                StoreProductSku::query()->whereIn('id', $skuIds)->update(['status' => 'inactive']);
            }
            // 软删除：保留历史订单与库存流水，前台和门店列表不再展示。
            $storeProduct->delete();
        });

        return ApiResponse::success(['deleted' => true], 200, '商品已删除。');
    }

    private function assertProduct(Request $request, StoreProduct $product): void
    {
        abort_unless((int) $product->store_id === (int) $this->currentStore($request)->id, 404);
    }

    /** @return array<string, mixed> */
    private function validateInput(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'subtitle' => ['sometimes', 'nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'cover_url' => ['sometimes', 'nullable', 'url:http,https', 'max:1500'],
            'gallery_images' => ['sometimes', 'array', 'max:9'],
            'gallery_images.*' => ['url:http,https', 'max:1500'],
            'category_id' => ['sometimes', 'nullable', 'string', 'max:26'],
            'status' => ['sometimes', 'in:draft,on_sale,off_shelf'],
            'version' => ['sometimes', 'integer', 'min:1'],
            // 特价商品：特价（会员促销价）与划线原价，均以分为单位；特价为空或 0 表示不参与特价。
            'member_price_amount' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:10000000'],
            'original_price_amount' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:10000000'],
            'distribution_l1_bps' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'distribution_l2_bps' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'skus' => ['required', 'array', 'min:1', 'max:30'],
            'skus.*.id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'skus.*.name' => ['required', 'string', 'max:160'],
            'skus.*.specs' => ['sometimes', 'array', 'max:10'],
            'skus.*.specs.*' => ['nullable', 'string', 'max:40'],
            'skus.*.image_url' => ['sometimes', 'nullable', 'url:http,https', 'max:1500'],
            'skus.*.fulfillment_type' => ['required', 'in:logistics,no_logistics,virtual_delivery'],
            'skus.*.weight_grams' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'],
            'skus.*.cash_amount' => ['required', 'integer', 'min:1', 'max:10000000'],
            'skus.*.limit_per_order' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:999'],
            'skus.*.stock_quantity' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000'],
            'skus.*.card_key_enabled' => ['sometimes', 'boolean'],
            'skus.*.card_key_copy_template' => ['sometimes', 'nullable', 'string', 'max:500'],
            'skus.*.card_key_delivery_note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'skus.*.status' => ['sometimes', 'in:active,inactive'],
        ]);
    }
}
