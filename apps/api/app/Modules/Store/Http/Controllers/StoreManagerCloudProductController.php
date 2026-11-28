<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Product\Models\CloudProduct;
use App\Modules\Product\Models\CloudProductSku;
use App\Modules\Product\Services\CloudProductService;
use App\Modules\Store\Http\Controllers\Concerns\ResolvesStoreContext;
use App\Modules\Store\Models\StoreProduct;
use App\Modules\Store\Services\StoreCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class StoreManagerCloudProductController extends Controller
{
    use ResolvesStoreContext;

    public function index(Request $request, CloudProductService $cloud): JsonResponse
    {
        $store = $this->currentStore($request);
        $keyword = trim((string) $request->query('keyword', ''));
        $category = trim((string) $request->query('category', ''));
        $page = max(1, (int) $request->query('page', 1));
        $size = min(50, max(1, (int) $request->query('page_size', 20)));

        $paginator = CloudProduct::query()
            ->where('status', CloudProduct::STATUS_PUBLISHED)
            ->when($keyword !== '', fn ($query) => $query->where('name', 'like', "%{$keyword}%"))
            ->when($category !== '', fn ($query) => $query->where('category', $category))
            ->with('skus')
            ->orderByDesc('sort_weight')
            ->latest('id')
            ->paginate($size, ['*'], 'page', $page);

        $imported = StoreProduct::query()
            ->where('store_id', $store->id)
            ->whereIn('cloud_product_public_id', $paginator->getCollection()->pluck('public_id'))
            ->get()
            ->keyBy('cloud_product_public_id');

        return ApiResponse::success([
            'items' => $paginator->getCollection()->map(function (CloudProduct $product) use ($cloud, $imported): array {
                $importedProduct = $imported->get($product->public_id);

                return [
                    ...$cloud->present($product, false),
                    'imported_product_id' => $importedProduct?->public_id,
                    'imported_at' => $importedProduct?->created_at?->toIso8601String(),
                ];
            })->all(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function import(Request $request, CloudProduct $cloudProduct, StoreCatalogService $catalog): JsonResponse
    {
        $this->assertCanManage($request);
        $this->assertPublished($cloudProduct);
        $store = $this->currentStore($request);
        $campusId = $this->currentCampusId($request);

        $existing = StoreProduct::query()
            ->where('store_id', $store->id)
            ->where('cloud_product_public_id', $cloudProduct->public_id)
            ->first();
        if ($existing !== null) {
            throw ValidationException::withMessages(['cloud_product' => ['该云商品已导入，可直接编辑已导入的商品。']]);
        }

        $cloudProduct->loadMissing('skus');
        $activeSkus = $cloudProduct->skus->where('status', 'active')->values();
        if ($activeSkus->isEmpty()) {
            throw ValidationException::withMessages(['cloud_product' => ['该云商品暂无可导入的规格。']]);
        }

        $gallery = array_values(array_filter((array) ($cloudProduct->gallery_images ?? []), fn ($url): bool => is_string($url) && $url !== ''));
        $data = [
            'name' => $cloudProduct->name,
            'subtitle' => $cloudProduct->subtitle,
            'description' => $cloudProduct->description,
            'cover_url' => $cloudProduct->cover_url ?? ($gallery[0] ?? null),
            'gallery_images' => $gallery,
            'status' => StoreProduct::STATUS_DRAFT,
            'skus' => $activeSkus->map(fn (CloudProductSku $sku): array => [
                'name' => $sku->name,
                'specs' => $sku->specs ?? [],
                'image_url' => $sku->image_url,
                'fulfillment_type' => $sku->fulfillment_type,
                'weight_grams' => $sku->weight_grams,
                'cash_amount' => max(1, (int) $sku->suggested_cash_amount),
                'status' => 'active',
            ])->all(),
        ];

        $product = $catalog->create($store, $request->user(), $data, $campusId);
        $product->update(['cloud_product_public_id' => $cloudProduct->public_id]);
        $product = $product->fresh(['store', 'category', 'skus.inventories']);

        return ApiResponse::success($catalog->presentProduct($product, true, $campusId), 201, '已导入云商品，请设置价格与库存后上架。');
    }

    private function assertPublished(CloudProduct $product): void
    {
        abort_unless($product->status === CloudProduct::STATUS_PUBLISHED, 404);
    }
}
