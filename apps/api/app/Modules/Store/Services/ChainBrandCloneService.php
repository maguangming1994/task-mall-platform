<?php

namespace App\Modules\Store\Services;

use App\Modules\Campus\Models\Campus;
use App\Modules\Store\Models\ChainBrand;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreCategory;
use App\Modules\Store\Models\StoreCloneLog;
use App\Modules\Store\Models\StoreInventory;
use App\Modules\Store\Models\StoreProduct;
use App\Modules\Store\Models\StoreProductSku;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChainBrandCloneService
{
    /**
     * @param  array{categories?: bool, products?: bool, home_sections?: bool, settings?: bool}  $copy
     */
    public function clone(ChainBrand $brand, Campus $targetCampus, string $newStoreName, array $copy, int $adminId): Store
    {
        if (! $brand->isActive()) {
            throw ValidationException::withMessages(['message' => ['品牌已停用，无法复制']]);
        }
        if ($brand->template_store_id === null) {
            throw ValidationException::withMessages(['message' => ['请先为品牌指定模板门店']]);
        }
        $newStoreName = trim($newStoreName);
        if ($newStoreName === '') {
            throw ValidationException::withMessages(['message' => ['新门店名称不能为空']]);
        }

        /** @var Store|null $source */
        $source = Store::query()->find($brand->template_store_id);
        if ($source === null) {
            throw ValidationException::withMessages(['message' => ['模板门店不存在']]);
        }

        $copy = array_merge(['categories' => true, 'products' => true, 'home_sections' => true, 'settings' => true], $copy);

        try {
            DB::beginTransaction();

            $newStore = $this->createStore($source, $brand, $targetCampus, $newStoreName, $copy);

            $categoryMap = [];
            if ($copy['categories']) {
                $categoryMap = $this->copyCategories($source, $newStore);
            }
            if ($copy['products']) {
                $this->copyProducts($source, $newStore, $targetCampus, $categoryMap);
            }

            StoreCloneLog::create([
                'chain_brand_id' => $brand->id,
                'source_store_id' => $source->id,
                'target_store_id' => $newStore->id,
                'target_campus_id' => $targetCampus->id,
                'status' => StoreCloneLog::STATUS_SUCCESS,
                'created_by_admin_id' => $adminId,
            ]);

            DB::commit();

            return $newStore;
        } catch (\Throwable $e) {
            DB::rollBack();
            try {
                StoreCloneLog::create([
                    'chain_brand_id' => $brand->id,
                    'source_store_id' => $source->id ?? null,
                    'target_store_id' => null,
                    'target_campus_id' => $targetCampus->id,
                    'status' => StoreCloneLog::STATUS_FAILED,
                    'error' => $e->getMessage(),
                    'created_by_admin_id' => $adminId,
                ]);
            } catch (\Throwable) {
                // 审计失败不掩盖原始错误
            }
            throw $e;
        }
    }

    /**
     * @param  array<string, bool>  $copy
     */
    private function createStore(Store $source, ChainBrand $brand, Campus $target, string $name, array $copy): Store
    {
        $store = new Store;
        $store->name = $name;
        $store->campus_id = $target->id;
        $store->chain_brand_id = $brand->id;
        $store->owner_user_id = $source->owner_user_id;
        $store->status = Store::STATUS_ACTIVE;
        $store->business_status = 'open';
        $store->address = null;
        $store->rating_avg = 0;
        $store->rating_count = 0;
        $store->lock_version = 1;
        $store->commission_rate_bps = $brand->commission_rate_bps ?? $source->commission_rate_bps;
        $store->logo_url = $source->logo_url;
        $store->description = $source->description;
        $store->contact_phone = $source->contact_phone;
        $store->announcement = $source->announcement;
        $store->tags = $source->tags;
        $store->home_sections = $copy['home_sections'] ? $source->home_sections : [];
        $store->low_stock_threshold = $source->low_stock_threshold;

        if ($copy['settings']) {
            $store->business_hours = $source->business_hours;
            $store->min_order_amount = $source->min_order_amount;
            $store->package_fee_amount = $source->package_fee_amount;
            $store->shipping_fee_amount = $source->shipping_fee_amount;
            $store->free_shipping_threshold = $source->free_shipping_threshold;
            $store->delivery_minutes = $source->delivery_minutes;
            $store->delivery_radius_meters = $source->delivery_radius_meters;
            $store->support_delivery = $source->support_delivery;
            $store->support_pickup = $source->support_pickup;
        }

        $store->save();

        return $store;
    }

    /**
     * @return array<int, int> [oldCategoryId => newCategoryId]
     */
    private function copyCategories(Store $source, Store $target): array
    {
        $map = [];
        $source->categories()->orderBy('sort_order')->orderBy('id')->each(function (StoreCategory $category) use ($target, &$map): void {
            $newCategory = new StoreCategory;
            $newCategory->store_id = $target->id;
            $newCategory->name = $category->name;
            $newCategory->sort_order = $category->sort_order;
            $newCategory->status = $category->status;
            $newCategory->save();
            $map[(int) $category->id] = (int) $newCategory->id;
        });

        return $map;
    }

    /**
     * @param  array<int, int>  $categoryMap
     */
    private function copyProducts(Store $source, Store $target, Campus $targetCampus, array $categoryMap): void
    {
        $source->products()->with('skus')->orderBy('sort_weight')->orderBy('id')->each(function (StoreProduct $product) use ($target, $targetCampus, $categoryMap): void {
            $newProduct = new StoreProduct;
            $newProduct->store_id = $target->id;
            $newProduct->store_category_id = isset($categoryMap[$product->store_category_id]) ? $categoryMap[$product->store_category_id] : null;
            $newProduct->campus_id = $targetCampus->id;
            $newProduct->name = $product->name;
            $newProduct->subtitle = $product->subtitle;
            $newProduct->unit = $product->unit;
            $newProduct->package_fee_amount = $product->package_fee_amount;
            $newProduct->tags = $product->tags;
            $newProduct->attributes = $product->attributes;
            $newProduct->toppings = $product->toppings;
            $newProduct->product_type = $product->product_type;
            $newProduct->external_code = $product->external_code;
            $newProduct->original_price_amount = $product->original_price_amount;
            $newProduct->member_price_amount = $product->member_price_amount;
            $newProduct->purchase_price_amount = $product->purchase_price_amount;
            $newProduct->markup_amount = $product->markup_amount;
            $newProduct->is_hot = $product->is_hot;
            $newProduct->description = $product->description;
            $newProduct->cover_url = $product->cover_url;
            $newProduct->gallery_images = $product->gallery_images;
            $newProduct->distribution_l1_bps = $product->distribution_l1_bps;
            $newProduct->distribution_l2_bps = $product->distribution_l2_bps;
            $newProduct->sort_weight = $product->sort_weight;
            $newProduct->status = StoreProduct::STATUS_DRAFT;
            $newProduct->sold_count = 0;
            $newProduct->published_at = null;
            $newProduct->off_shelf_at = null;
            $newProduct->lock_version = 1;
            $newProduct->created_by_user_id = $product->created_by_user_id;
            $newProduct->save();

            foreach ($product->skus as $sku) {
                $newSku = new StoreProductSku;
                $newSku->store_product_id = $newProduct->id;
                $newSku->sku_code = $sku->sku_code;
                $newSku->name = $sku->name;
                $newSku->specs = $sku->specs;
                $newSku->image_url = $sku->image_url;
                $newSku->fulfillment_type = $sku->fulfillment_type;
                $newSku->weight_grams = $sku->weight_grams;
                $newSku->cash_amount = $sku->cash_amount;
                $newSku->limit_per_order = $sku->limit_per_order;
                $newSku->sort_order = $sku->sort_order;
                $newSku->status = 'active';
                $newSku->lock_version = 1;
                $newSku->save();

                StoreInventory::create([
                    'store_product_sku_id' => $newSku->id,
                    'campus_id' => $targetCampus->id,
                    'on_hand_quantity' => 0,
                ]);
            }
        });
    }
}
