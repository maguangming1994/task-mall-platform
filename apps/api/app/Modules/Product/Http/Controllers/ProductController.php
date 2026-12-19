<?php

namespace App\Modules\Product\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Product\Models\Product;
use App\Modules\Product\Models\ProductCategory;
use App\Modules\Product\Models\ProductFavorite;
use App\Modules\Product\Services\ProductCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function categories(): JsonResponse
    {
        $items = ProductCategory::query()->where('status', 'active')
            ->whereHas('products', fn ($query) => $query->where('status', 'on_sale'))
            ->withCount(['products' => fn ($query) => $query->where('status', 'on_sale')])
            ->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (ProductCategory $category) => [
                'id' => $category->public_id,
                'name' => $category->name,
                'slug' => $category->slug,
                'sort_order' => (int) $category->sort_order,
                'product_count' => (int) $category->products_count,
            ]);

        return ApiResponse::success(['items' => $items]);
    }

    public function index(Request $request, ProductCatalogService $catalog): JsonResponse
    {
        $keyword = trim((string) $request->string('keyword'));
        $products = Product::query()->where('status', 'on_sale')->with(['category', 'skus.purchaseOptions'])
            ->whereHas('category', fn ($category) => $category->where('status', 'active'))
            ->when($request->string('category_id')->isNotEmpty(), fn ($query) => $query->whereHas('category', fn ($category) => $category->where('public_id', $request->string('category_id'))->where('status', 'active')))
            ->when($keyword !== '', fn ($query) => $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', "%{$keyword}%")->orWhere('subtitle', 'like', "%{$keyword}%");
            }))
            ->latest('published_at')->get()->map(fn ($product) => $catalog->present($product, true))->filter(fn ($product) => count($product['skus']) > 0)->values();

        if ($request->query('sort') === 'hot' && $products->isNotEmpty()) {
            $sales = OrderItem::query()
                ->whereNull('store_sku_id')
                ->whereIn('order_id', Order::query()->where('paid_at', '>=', now()->subDays(30))->select('id'))
                ->whereIn('product_public_id', $products->pluck('id'))
                ->selectRaw('product_public_id, SUM(quantity - COALESCE(refunded_quantity, 0)) AS sold')
                ->groupBy('product_public_id')->pluck('sold', 'product_public_id');
            $products = $products->map(fn ($item) => $item + ['sales_count' => (int) $sales->get($item['id'], 0)])
                ->filter(fn ($item) => $item['sales_count'] > 0)
                ->sortByDesc('sales_count')->take(30)->values();
        }

        return ApiResponse::success(['items' => $products, 'pagination' => ['page' => 1, 'page_size' => $products->count(), 'total' => $products->count()]]);
    }

    public function show(Request $request, Product $product, ProductCatalogService $catalog): JsonResponse
    {
        $product->loadMissing('category');
        abort_unless($product->status === 'on_sale' && $product->category?->status === 'active', 404);
        $data = $catalog->present($product, true);
        abort_if(count($data['skus']) === 0, 404);
        $data['favorited_by_me'] = $request->user() !== null
            && ProductFavorite::query()->where('user_id', $request->user()->id)->where('product_id', $product->id)->exists();

        return ApiResponse::success($data);
    }

    public function favorite(Request $request, Product $product): JsonResponse
    {
        abort_unless($product->status === 'on_sale', 404);
        ProductFavorite::query()->firstOrCreate([
            'user_id' => $request->user()->id,
            'product_id' => $product->id,
        ]);

        return ApiResponse::success(['favorited' => true]);
    }

    public function unfavorite(Request $request, Product $product): JsonResponse
    {
        ProductFavorite::query()
            ->where('user_id', $request->user()->id)
            ->where('product_id', $product->id)
            ->delete();

        return ApiResponse::success(['favorited' => false]);
    }
}
