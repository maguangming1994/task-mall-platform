<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreActivity;
use App\Modules\Store\Models\StoreCategory;
use App\Modules\Store\Models\StoreProduct;
use App\Modules\Store\Models\StoreProductSku;
use App\Modules\Store\Models\StoreReview;
use App\Modules\Store\Services\StoreCampusService;
use App\Modules\Store\Services\StoreCatalogService;
use App\Modules\Store\Services\StoreCredentialService;
use App\Modules\Store\Services\StoreReviewService;
use App\Modules\Store\Services\StoreStatsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class StoreBrowseController extends Controller
{
    public function index(Request $request, StoreStatsService $stats): JsonResponse
    {
        $data = $request->validate([
            'keyword' => ['nullable', 'string', 'max:60'],
            'recommended' => ['nullable', 'boolean'],
            'business_status' => ['nullable', 'in:open,resting'],
            'sort' => ['nullable', 'in:default,sales,rating'],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $keyword = trim((string) ($data['keyword'] ?? ''));
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);
        $sort = (string) ($data['sort'] ?? 'default');

        $paginator = Store::query()
            ->where('status', Store::STATUS_ACTIVE)
            ->where('is_visible', true)
            ->when($keyword !== '', fn ($query) => $query->where(function ($inner) use ($keyword): void {
                $inner->where('name', 'like', "%{$keyword}%")->orWhere('description', 'like', "%{$keyword}%");
            }))
            ->when((bool) ($data['recommended'] ?? false), fn ($query) => $query->where('is_recommended', true))
            ->when(! empty($data['business_status']), fn ($query) => $query->where('business_status', $data['business_status']))
            ->withCount(['products' => fn ($query) => $query->where('status', StoreProduct::STATUS_ON_SALE)])
            ->orderByDesc('is_pinned')
            ->when($sort === 'rating', fn ($query) => $query->orderByDesc('rating_avg')->orderByDesc('rating_count')->orderByDesc('id'))
            ->when($sort !== 'rating', fn ($query) => $query->orderByDesc('sort_weight')->orderByDesc('id'))
            ->paginate($size, ['*'], 'page', $page);

        $sales = $stats->monthlySales($paginator->getCollection()->pluck('id'));
        $items = $paginator->getCollection()
            ->map(fn (Store $store): array => $this->presentStore($store, (int) ($sales[$store->id] ?? 0)))
            ->when($sort === 'sales', fn ($collection) => $collection
                ->sort(fn (array $a, array $b): int => ($b['is_pinned'] <=> $a['is_pinned']) ?: ($b['monthly_sales'] <=> $a['monthly_sales']))
                ->values())
            ->all();

        return ApiResponse::success([
            'items' => $items,
            'pagination' => ['page' => $paginator->currentPage(), 'page_size' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
        ]);
    }

    /**
     * 本校特价商品：读取已设置特价（会员促销价）且在售的商品，供装修组件与商家页使用。
     * 校区过滤由门店全局作用域按当前请求校区自动完成。
     */
    public function specials(Request $request, StoreCampusService $campuses): JsonResponse
    {
        $data = $request->validate([
            'limit' => ['nullable', 'integer', 'min:1', 'max:30'],
            'keyword' => ['nullable', 'string', 'max:60'],
        ]);
        $limit = (int) ($data['limit'] ?? 10);
        $keyword = trim((string) ($data['keyword'] ?? ''));
        $campusId = app()->bound('request') ? request()->attributes->get('campus_database_id') : null;

        $products = StoreProduct::query()
            ->where('status', StoreProduct::STATUS_ON_SALE)
            ->where('member_price_amount', '>', 0)
            ->when($keyword !== '', fn ($query) => $query->where('name', 'like', "%{$keyword}%"))
            ->whereHas('store', fn ($query) => $query->where('status', Store::STATUS_ACTIVE)->where('is_visible', true))
            ->with([
                'store',
                'skus.inventories' => fn ($query) => is_int($campusId)
                    ? $query->where('campus_id', $campusId)
                    : $query,
            ])
            ->orderByDesc('sort_weight')
            ->orderByDesc('sold_count')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        return ApiResponse::success([
            'items' => $products
                ->map(fn (StoreProduct $product): array => $this->presentSpecialCard(
                    $product,
                    $product->store === null ? null : $campuses->contextCampusId($product->store),
                ))
                ->all(),
        ]);
    }

    public function show(Store $store, StoreCampusService $campuses, StoreStatsService $stats, StoreReviewService $reviews, StoreCredentialService $credentials): JsonResponse
    {
        $this->assertStoreVisible($store);
        $campusId = $campuses->contextCampusId($store);
        $store->load(['categories' => fn ($query) => $query->where('status', 'active')->orderBy('sort_order')->orderBy('id')]);
        $products = StoreProduct::query()
            ->where('store_id', $store->id)
            ->where('status', StoreProduct::STATUS_ON_SALE)
            ->with(['category', 'skus.inventories' => fn ($query) => $query->where('campus_id', $campusId)])
            ->orderByDesc('sort_weight')
            ->latest('published_at')
            ->limit(200)
            ->get();
        $sales = $stats->monthlySales(collect([$store->id]));
        $latestReviews = StoreReview::query()
            ->where('store_id', $store->id)
            ->where('status', StoreReview::STATUS_VISIBLE)
            ->with('user')
            ->latest('id')
            ->limit(3)
            ->get();
        $activities = StoreActivity::query()
            ->where('store_id', $store->id)
            ->where('enabled', true)
            ->orderByDesc('id')
            ->get()
            ->filter(fn (StoreActivity $activity) => $activity->isRunning())
            ->values();

        return ApiResponse::success([
            ...$this->presentStore($store, (int) ($sales[$store->id] ?? 0)),
            'categories' => $store->categories->map(fn (StoreCategory $category): array => [
                'id' => $category->public_id,
                'name' => $category->name,
            ])->all(),
            'reviews' => $latestReviews->map(fn (StoreReview $review): array => $reviews->present($review))->all(),
            'activities' => $activities->map(fn (StoreActivity $activity): array => $this->presentActivity($activity))->all(),
            'credentials' => $credentials->present($store),
            'products' => $products->map(fn (StoreProduct $product): array => $this->presentProductCard($product, $campusId))->all(),
        ]);
    }

    public function products(Request $request, Store $store, StoreCampusService $campuses): JsonResponse
    {
        $this->assertStoreVisible($store);
        $campusId = $campuses->contextCampusId($store);
        $data = $request->validate([
            'category_id' => ['nullable', 'string', 'max:26'],
            'keyword' => ['nullable', 'string', 'max:60'],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $keyword = trim((string) ($data['keyword'] ?? ''));
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);

        $paginator = StoreProduct::query()
            ->where('store_id', $store->id)
            ->where('status', StoreProduct::STATUS_ON_SALE)
            ->when(! empty($data['category_id']), fn ($query) => $query->whereHas('category', fn ($inner) => $inner->where('public_id', $data['category_id'])))
            ->when($keyword !== '', fn ($query) => $query->where(function ($inner) use ($keyword): void {
                $inner->where('name', 'like', "%{$keyword}%")->orWhere('subtitle', 'like', "%{$keyword}%");
            }))
            ->with(['category', 'skus.inventories' => fn ($query) => $query->where('campus_id', $campusId)])
            ->orderByDesc('sort_weight')
            ->latest('published_at')
            ->paginate($size, ['*'], 'page', $page);

        return ApiResponse::success([
            'items' => $paginator->getCollection()->map(fn (StoreProduct $product): array => $this->presentProductCard($product, $campusId))->all(),
            'pagination' => ['page' => $paginator->currentPage(), 'page_size' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
        ]);
    }

    public function product(StoreProduct $storeProduct, StoreCatalogService $catalog): JsonResponse
    {
        abort_unless($storeProduct->status === StoreProduct::STATUS_ON_SALE, 404);
        $storeProduct->loadMissing('store');
        abort_unless($storeProduct->store?->isActive() && $storeProduct->store?->is_visible, 404);

        return ApiResponse::success($catalog->presentProduct($storeProduct));
    }

    public function reviews(Request $request, Store $store, StoreReviewService $service): JsonResponse
    {
        $this->assertStoreVisible($store);
        $data = $request->validate([
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $paginator = StoreReview::query()
            ->where('store_id', $store->id)
            ->where('status', StoreReview::STATUS_VISIBLE)
            ->when(! empty($data['rating']), fn ($query) => $query->where('rating', (int) $data['rating']))
            ->with('user')
            ->latest('id')
            ->paginate((int) ($data['page_size'] ?? 20), ['*'], 'page', (int) ($data['page'] ?? 1));

        return ApiResponse::success([
            'items' => $paginator->getCollection()->map(fn (StoreReview $review): array => $service->present($review))->all(),
            'summary' => ['rating_avg' => (float) $store->rating_avg, 'rating_count' => (int) $store->rating_count],
            'pagination' => $this->pagination($paginator),
        ]);
    }

    public function activities(Store $store): JsonResponse
    {
        $this->assertStoreVisible($store);
        $items = StoreActivity::query()
            ->where('store_id', $store->id)
            ->where('enabled', true)
            ->orderByDesc('id')
            ->get()
            ->filter(fn (StoreActivity $activity) => $activity->isRunning())
            ->values()
            ->map(fn (StoreActivity $activity): array => $this->presentActivity($activity));

        return ApiResponse::success(['items' => $items->all()]);
    }

    /** 门店被平台关闭「显示」后，用户端不再允许直接访问其主页、商品、评价与活动。 */
    private function assertStoreVisible(Store $store): void
    {
        abort_unless($store->isActive() && $store->is_visible, 404);
    }

    /** @return array<string, mixed> */
    private function presentStore(Store $store, int $monthlySales = 0): array
    {
        return [
            'id' => $store->public_id,
            'name' => $store->name,
            'logo_url' => $store->logo_url,
            'description' => $store->description,
            'tags' => $store->tags ?? [],
            'is_recommended' => (bool) $store->is_recommended,
            'is_pinned' => (bool) $store->is_pinned,
            'is_good_store' => (bool) $store->is_good_store,
            'business_status' => $store->business_status,
            'announcement' => $store->announcement,
            'home_sections' => $store->home_sections ?? [],
            'contact_phone' => $store->contact_phone,
            'service_phone' => $store->service_phone,
            'address' => $store->address,
            'business_hours' => $store->business_hours,
            'is_open_now' => $store->isOpenNow(),
            'next_open_at' => $store->isOpenNow() ? null : $store->nextOpenAt()?->toIso8601String(),
            'preorder_available' => $store->business_status !== 'resting' && ! $store->isOpenNow(),
            'min_order_amount' => (int) $store->min_order_amount,
            'package_fee_amount' => (int) $store->package_fee_amount,
            // 兼容仍在使用旧字段名的线上小程序，待新版发布后移除。
            'packaging_fee_amount' => (int) $store->package_fee_amount,
            'delivery_fee_amount' => (int) $store->shipping_fee_amount,
            'free_shipping_threshold' => $store->free_shipping_threshold === null ? null : (int) $store->free_shipping_threshold,
            'delivery_minutes' => (int) $store->delivery_minutes,
            'delivery_radius_meters' => (int) $store->delivery_radius_meters,
            'support_delivery' => (bool) $store->support_delivery,
            'support_pickup' => (bool) $store->support_pickup,
            'rating_avg' => (float) $store->rating_avg,
            'rating_count' => (int) $store->rating_count,
            'monthly_sales' => $monthlySales,
            'heat' => (int) $store->heat,
            'license_expiring' => $this->licenseExpiring($store),
            'product_count' => (int) ($store->products_count ?? $store->products()->where('status', StoreProduct::STATUS_ON_SALE)->count()),
            'created_at' => $store->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function presentSpecialCard(StoreProduct $product, ?int $campusId): array
    {
        $skus = $product->skus->where('status', 'active')->values();
        $original = $product->original_price_amount !== null && (int) $product->original_price_amount > 0
            ? (int) $product->original_price_amount
            : ($skus->isEmpty() ? null : (int) $skus->max('cash_amount'));
        $stock = $skus->sum(function (StoreProductSku $sku) use ($campusId): int {
            $inventory = $sku->inventoryForCampus($campusId);

            return $inventory === null ? 0 : $inventory->available();
        });

        return [
            'id' => $product->public_id,
            'name' => $product->name,
            'subtitle' => $product->subtitle,
            'cover_url' => $product->displayCover(),
            'special_price_amount' => (int) $product->member_price_amount,
            'original_price_amount' => $original,
            'sold_count' => (int) $product->sold_count,
            'available_quantity' => $stock,
            'store' => $product->store === null ? null : [
                'id' => $product->store->public_id,
                'name' => $product->store->name,
                'logo_url' => $product->store->logo_url,
                'business_status' => $product->store->business_status,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function presentProductCard(StoreProduct $product, ?int $campusId): array
    {
        $skus = $product->skus->where('status', 'active')->values();
        $prices = $skus->map(fn (StoreProductSku $sku): int => $product->salePriceAmount((int) $sku->cash_amount))
            ->filter(fn ($amount) => (int) $amount > 0);
        $defaultSku = $skus->first(function (StoreProductSku $sku) use ($campusId): bool {
            $inventory = $sku->inventoryForCampus($campusId);

            return $inventory !== null && $inventory->available() > 0;
        });

        return [
            'id' => $product->public_id,
            'name' => $product->name,
            'subtitle' => $product->subtitle,
            'cover_url' => $product->displayCover(),
            'category' => $product->category === null ? null : ['id' => $product->category->public_id, 'name' => $product->category->name],
            'price_from' => $prices->isEmpty() ? null : (int) $prices->min(),
            'price_to' => $prices->isEmpty() ? null : (int) $prices->max(),
            'original_price_from' => $product->original_price_amount !== null && (int) $product->original_price_amount > 0
                ? (int) $product->original_price_amount
                : ($skus->isEmpty() ? null : (int) $skus->min('cash_amount')),
            'sku_count' => $skus->count(),
            'has_options' => ($product->attributes ?? []) !== [] || ($product->toppings ?? []) !== [],
            'default_sku_id' => $defaultSku?->public_id,
            'sold_count' => (int) $product->sold_count,
            'available_quantity' => $skus->sum(function (StoreProductSku $sku) use ($campusId): int {
                $inventory = $sku->inventoryForCampus($campusId);

                return $inventory === null ? 0 : $inventory->available();
            }),
        ];
    }

    /** @return array<string, mixed> */
    private function presentActivity(StoreActivity $activity): array
    {
        return [
            'id' => $activity->public_id,
            'type' => $activity->type,
            'title' => $activity->title,
            'threshold_amount' => (int) $activity->threshold_amount,
            'discount_amount' => (int) $activity->discount_amount,
            'starts_at' => $activity->starts_at?->toIso8601String(),
            'ends_at' => $activity->ends_at?->toIso8601String(),
        ];
    }

    private function licenseExpiring(Store $store): bool
    {
        $deadline = now()->addDays(30);
        $food = $store->food_license_expire_at;
        $license = $store->license_expire_at;

        return ($food !== null && $food->lte($deadline)) || ($license !== null && $license->lte($deadline));
    }

    /** @return array<string, int> */
    private function pagination(LengthAwarePaginator $paginator): array
    {
        return ['page' => $paginator->currentPage(), 'page_size' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()];
    }
}
