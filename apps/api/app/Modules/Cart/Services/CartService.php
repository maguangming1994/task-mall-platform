<?php

namespace App\Modules\Cart\Services;

use App\Models\User;
use App\Modules\Cart\Models\Cart;
use App\Modules\Cart\Models\CartItem;
use App\Modules\Media\Models\MediaAsset;
use App\Modules\Product\Models\ProductSku;
use App\Modules\Store\Models\StoreProductSku;
use App\Modules\Store\Services\StoreCampusService;
use App\Modules\Store\Services\StoreProductOptionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartService
{
    public function __construct(
        private readonly StoreCampusService $campuses,
        private readonly StoreProductOptionService $options,
    ) {}

    public function add(User $user, ProductSku $sku, string $mode, int $quantity): CartItem
    {
        return DB::transaction(function () use ($user, $sku, $mode, $quantity) {
            $cart = Cart::query()->firstOrCreate(['user_id' => $user->id]);
            $this->assertSelectable($sku, $mode, $quantity);
            $item = CartItem::query()->where('cart_id', $cart->id)->where('product_sku_id', $sku->id)->where('purchase_mode', $mode)->lockForUpdate()->first();
            $newQuantity = ($item?->quantity ?? 0) + $quantity;
            $this->assertQuantity($sku, $newQuantity);
            if (! $item && $cart->items()->count() >= 100) {
                throw ValidationException::withMessages(['cart' => '购物车最多保存 100 个不同商品方案。']);
            }
            if ($item) {
                $item->update(['quantity' => $newQuantity, 'selected' => true]);

                return $item->fresh();
            }

            return $cart->items()->create(['product_sku_id' => $sku->id, 'purchase_mode' => $mode, 'quantity' => $quantity, 'selected' => true]);
        });
    }

    public function addStore(User $user, StoreProductSku $sku, int $quantity, array $attributes = [], array $toppings = []): CartItem
    {
        return DB::transaction(function () use ($user, $sku, $quantity, $attributes, $toppings) {
            $cart = Cart::query()->firstOrCreate(['user_id' => $user->id]);
            $sku->loadMissing(['product.store', 'inventories']);
            $this->assertStoreSelectable($sku, $quantity);
            $resolved = $this->options->resolve($sku->product, $attributes, $toppings);
            $item = CartItem::query()
                ->where('cart_id', $cart->id)
                ->where('store_sku_id', $sku->id)
                ->where('purchase_mode', 'cash')
                ->where('options_hash', $resolved['hash'])
                ->lockForUpdate()
                ->first();
            $newQuantity = ($item?->quantity ?? 0) + $quantity;
            $this->assertStoreQuantity($sku, $newQuantity);
            if (! $item && $cart->items()->count() >= 100) {
                throw ValidationException::withMessages(['cart' => '购物车最多保存 100 个不同商品方案。']);
            }
            if ($item) {
                $item->update(['quantity' => $newQuantity, 'selected' => true]);

                return $item->fresh();
            }

            return $cart->items()->create([
                'store_sku_id' => $sku->id,
                'purchase_mode' => 'cash',
                'options_snapshot' => $resolved['snapshot'],
                'options_hash' => $resolved['hash'],
                'quantity' => $quantity,
                'selected' => true,
            ]);
        });
    }

    public function update(User $user, CartItem $item, array $data): CartItem
    {
        $this->authorize($user, $item);
        if ($item->store_sku_id !== null && (array_key_exists('attributes', $data) || array_key_exists('toppings', $data))) {
            return $this->updateStoreOptions($item, $data);
        }
        $quantity = (int) ($data['quantity'] ?? $item->quantity);
        if ($item->store_sku_id !== null) {
            $this->assertStoreQuantity($item->storeSku, $quantity);
        } else {
            $this->assertQuantity($item->sku, $quantity);
        }
        $item->update(['quantity' => $quantity, 'selected' => $data['selected'] ?? $item->selected]);

        return $item->fresh();
    }

    /**
     * 修改门店购物车行的属性/加料；若目标选项已有同款购物车行则合并数量。
     */
    private function updateStoreOptions(CartItem $item, array $data): CartItem
    {
        return DB::transaction(function () use ($item, $data): CartItem {
            $locked = CartItem::query()->lockForUpdate()->findOrFail($item->id);
            $sku = $locked->storeSku()->with(['product.store', 'inventories'])->firstOrFail();
            $quantity = (int) ($data['quantity'] ?? $locked->quantity);
            $this->assertStoreQuantity($sku, $quantity);

            $attributes = array_key_exists('attributes', $data)
                ? $data['attributes']
                : $this->snapshotPayload($locked->options_snapshot, StoreProductOptionService::TYPE_ATTRIBUTE);
            $toppings = array_key_exists('toppings', $data)
                ? $data['toppings']
                : $this->snapshotPayload($locked->options_snapshot, StoreProductOptionService::TYPE_TOPPING);
            $resolved = $this->options->resolve($sku->product, $attributes, $toppings);
            $selected = $data['selected'] ?? $locked->selected;

            if ($resolved['hash'] === $locked->options_hash) {
                $locked->update(['quantity' => $quantity, 'selected' => $selected]);

                return $locked->fresh();
            }

            $target = CartItem::query()
                ->where('cart_id', $locked->cart_id)
                ->where('store_sku_id', $sku->id)
                ->where('purchase_mode', 'cash')
                ->where('options_hash', $resolved['hash'])
                ->whereKeyNot($locked->id)
                ->lockForUpdate()
                ->first();

            if ($target !== null) {
                $merged = (int) $target->quantity + $quantity;
                $this->assertStoreQuantity($sku, $merged);
                $target->update(['quantity' => $merged, 'selected' => $selected]);
                $locked->delete();

                return $target->fresh();
            }

            $locked->update([
                'options_snapshot' => $resolved['snapshot'],
                'options_hash' => $resolved['hash'],
                'quantity' => $quantity,
                'selected' => $selected,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * @param  array<int,array<string,mixed>>|null  $snapshot
     * @return array<int,array{name:string,options:array<int,string>}>
     */
    private function snapshotPayload(?array $snapshot, string $type): array
    {
        $groups = [];
        foreach ($snapshot ?? [] as $row) {
            if (($row['type'] ?? '') === $type) {
                $groups[(string) $row['group_name']][] = (string) $row['option'];
            }
        }

        return collect($groups)
            ->map(fn (array $options, string $name): array => ['name' => $name, 'options' => array_values($options)])
            ->values()
            ->all();
    }

    public function delete(User $user, CartItem $item): void
    {
        $this->authorize($user, $item);
        $item->delete();
    }

    public function present(User $user): array
    {
        $cart = Cart::query()->firstOrCreate(['user_id' => $user->id]);
        $cart->load([
            'items.sku.product', 'items.sku.purchaseOptions', 'items.sku.inventory',
            'items.storeSku.product.store', 'items.storeSku.inventories',
        ]);
        $imageUrls = $this->coverUrls($cart->items);
        $items = $cart->items->map(function (CartItem $item) use ($imageUrls) {
            if ($item->store_sku_id !== null) {
                return $this->presentStoreItem($item);
            }
            $sku = $item->sku;
            $option = $sku->purchaseOptions->firstWhere('purchase_mode', $item->purchase_mode);
            $available = $sku->inventory?->on_hand_quantity - $sku->inventory?->reserved_quantity;
            $reason = $sku->product->status !== 'on_sale' ? 'product_off_shelf'
                : ($sku->status !== 'active' ? 'sku_inactive'
                    : (! $option || ! $option->enabled ? 'purchase_mode_unavailable'
                        : ($available < $item->quantity ? 'insufficient_stock' : null)));

            return [
                'id' => $item->public_id, 'source' => 'platform', 'store' => null,
                'product_id' => $sku->product->public_id, 'product_name' => $sku->product->name,
                'image_url' => $sku->tradeImageUrl($imageUrls),
                'sku_id' => $sku->public_id, 'sku_name' => $sku->name, 'specs' => $sku->specs,
                'fulfillment_type' => $sku->fulfillment_type, 'purchase_mode' => $item->purchase_mode,
                'quantity' => $item->quantity, 'selected' => $item->selected,
                'unit_cash_amount' => $option?->cash_amount, 'unit_points' => $option?->points,
                'options' => [], 'options_text' => '', 'options_amount' => 0, 'has_options' => false,
                'available_quantity' => max(0, (int) $available), 'valid' => $reason === null, 'invalid_reason' => $reason,
            ];
        });

        return ['items' => $items, 'summary' => ['item_count' => $items->count(), 'selected_quantity' => $items->where('selected', true)->sum('quantity'), 'all_valid' => $items->where('selected', true)->every('valid', true)]];
    }

    /** @return array<string,string> */
    private function coverUrls($items): array
    {
        $fileIds = $items
            ->filter(fn (CartItem $item): bool => $item->store_sku_id === null && $item->sku !== null)
            ->flatMap(fn (CartItem $item): array => array_filter([
                $item->sku->image_file_public_id,
                $item->sku->product?->cover_file_public_id,
                ...collect($item->sku->product?->gallery_images ?? [])->pluck('asset_id')->all(),
            ]))
            ->unique()
            ->values()
            ->all();

        if ($fileIds === []) {
            return [];
        }

        return MediaAsset::query()
            ->whereIn('public_id', $fileIds)
            ->where('status', 'active')
            ->pluck('public_url', 'public_id')
            ->all();
    }

    /** @return array<string, mixed> */
    private function presentStoreItem(CartItem $item): array
    {
        $sku = $item->storeSku;
        $store = $sku?->product?->store;
        $inventory = $sku === null || $store === null ? null : $sku->inventoryForCampus($this->campuses->contextCampusId($store));
        $available = $inventory === null ? 0 : $inventory->available();
        $options = $item->options_snapshot ?? [];
        $optionsAmount = (int) array_sum(array_column($options, 'cash_amount'));
        $baseCashAmount = $sku === null ? 0 : $sku->product->salePriceAmount((int) $sku->cash_amount);
        $originalCashAmount = $sku === null ? 0 : (int) ($sku->product->original_price_amount ?: $sku->cash_amount);
        $packingFeeAmount = $sku === null ? 0 : (int) $sku->product->package_fee_amount * (int) $item->quantity;
        $reason = match (true) {
            $sku === null || $store === null => 'product_off_shelf',
            ! $store->isActive() || ! $store->is_visible => 'store_inactive',
            $sku->product->status !== 'on_sale' => 'product_off_shelf',
            $sku->status !== 'active' => 'sku_inactive',
            $available < $item->quantity => 'insufficient_stock',
            default => null,
        };

        if ($reason === null) {
            // 商品属性/加料可能已被商家调整，购物车按当前配置重新校验并按现价展示
            try {
                $resolved = $this->options->resolve(
                    $sku->product,
                    $this->snapshotPayload($options, StoreProductOptionService::TYPE_ATTRIBUTE),
                    $this->snapshotPayload($options, StoreProductOptionService::TYPE_TOPPING),
                );
                $options = $resolved['snapshot'];
                $optionsAmount = $resolved['amount'];
            } catch (ValidationException) {
                $reason = 'option_changed';
            }
        }

        return [
            'id' => $item->public_id,
            'source' => 'store',
            'store' => $store === null ? null : ['id' => $store->public_id, 'name' => $store->name, 'logo_url' => $store->logo_url, 'support_pickup' => (bool) $store->support_pickup],
            'product_id' => $sku?->product?->public_id,
            'product_name' => $sku?->product?->name ?? '已失效商品',
            'image_url' => $sku?->image_url ?: $sku?->product?->displayCover(),
            'sku_id' => $sku?->public_id,
            'sku_name' => $sku?->name,
            'specs' => $sku?->specs ?? [],
            'fulfillment_type' => $sku?->fulfillment_type ?? 'logistics',
            'purchase_mode' => 'cash',
            'quantity' => $item->quantity,
            'selected' => $item->selected,
            'unit_cash_amount' => $sku === null ? null : $baseCashAmount + $optionsAmount,
            'unit_points' => 0,
            'base_cash_amount' => $baseCashAmount,
            'original_cash_amount' => $originalCashAmount,
            'packing_fee_amount' => $packingFeeAmount,
            'options' => $options,
            'options_text' => $this->options->text($options),
            'options_amount' => $optionsAmount,
            'has_options' => $sku !== null
                && (($sku->product->attributes ?? []) !== [] || ($sku->product->toppings ?? []) !== []),
            'available_quantity' => $available,
            'valid' => $reason === null,
            'invalid_reason' => $reason,
        ];
    }

    private function assertStoreSelectable(StoreProductSku $sku, int $quantity): void
    {
        $store = $sku->product?->store;
        if ($store === null || ! $store->isActive() || ! $store->is_visible) {
            throw ValidationException::withMessages(['sku_id' => '门店当前不可用。']);
        }
        if ($sku->product->status !== 'on_sale' || $sku->status !== 'active') {
            throw ValidationException::withMessages(['sku_id' => '商品或规格已下架。']);
        }
        $this->assertStoreQuantity($sku, $quantity);
    }

    private function assertStoreQuantity(?StoreProductSku $sku, int $quantity): void
    {
        if ($sku === null || $quantity < 1 || ($sku->limit_per_order && $quantity > $sku->limit_per_order)) {
            throw ValidationException::withMessages(['quantity' => '数量超过单笔限购。']);
        }
        $sku->loadMissing('product.store');
        $store = $sku->product?->store;
        if ($store === null) {
            throw ValidationException::withMessages(['sku_id' => '门店当前不可用。']);
        }
        // 门店库存按校区隔离，加购/改数量都必须在已开通校区内有足够可售库存
        $campusId = $this->campuses->assertOpen($store, $this->campuses->contextCampusId($store));
        $inventory = $sku->inventoryForCampus($campusId);
        if (! $inventory || $inventory->on_hand_quantity - $inventory->reserved_quantity < $quantity) {
            throw ValidationException::withMessages(['quantity' => '当前可售库存不足。']);
        }
    }

    private function assertSelectable(ProductSku $sku, string $mode, int $quantity): void
    {
        $sku->loadMissing(['product', 'purchaseOptions', 'inventory']);
        if ($sku->product->status !== 'on_sale' || $sku->status !== 'active') {
            throw ValidationException::withMessages(['sku_id' => '商品或 SKU 已下架。']);
        }
        $option = $sku->purchaseOptions->firstWhere('purchase_mode', $mode);
        if (! $option || ! $option->enabled) {
            throw ValidationException::withMessages(['purchase_mode' => '所选购买方式不可用。']);
        }
        $this->assertQuantity($sku, $quantity);
    }

    private function assertQuantity(ProductSku $sku, int $quantity): void
    {
        if ($quantity < 1 || ($sku->limit_per_order && $quantity > $sku->limit_per_order)) {
            throw ValidationException::withMessages(['quantity' => '数量超过单笔限购。']);
        }
        $inventory = $sku->inventory()->first();
        if (! $inventory || $inventory->on_hand_quantity - $inventory->reserved_quantity < $quantity) {
            throw ValidationException::withMessages(['quantity' => '当前可售库存不足。']);
        }
    }

    private function authorize(User $user, CartItem $item): void
    {
        abort_unless($item->cart()->where('user_id', $user->id)->exists(), 404);
    }
}
