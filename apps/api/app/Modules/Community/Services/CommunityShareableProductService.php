<?php

namespace App\Modules\Community\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Store\Models\StoreMember;
use App\Modules\Store\Models\StoreProduct;
use App\Modules\Store\Models\StoreProductSku;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * 社区帖子挂载商品的可选范围判定与快照解析。
 *
 * 身份优先级：平台管理员（全部在售）> 店长（所管理店铺在售）> 普通用户（本人购买过的在售）。
 * 前端范围仅作展示优化，服务端在校验挂载时强制收敛，防止越权挂他人店铺商品。
 */
class CommunityShareableProductService
{
    /**
     * 返回当前用户可选店铺商品的基础查询（已限定 on_sale）。
     * 排序、分页、搜索由调用方追加。
     */
    public function scopeForUser(User $user): Builder
    {
        $query = StoreProduct::query()->where('status', StoreProduct::STATUS_ON_SALE);

        if ($this->isPlatformAdmin($user)) {
            return $query;
        }

        $storeIds = $this->managedStoreIds($user);
        if ($storeIds !== []) {
            return $query->whereIn('store_id', $storeIds);
        }

        // 普通用户 → 本人购买过的门店商品（OrderItem 通过 store_sku_id 关联到 store_product_skus → store_product_id）
        $storeSkuIds = OrderItem::query()
            ->whereHas('order', fn (Builder $order) => $order->where('user_id', $user->id))
            ->whereNotNull('store_sku_id')
            ->distinct()
            ->pluck('store_sku_id')
            ->all();

        if ($storeSkuIds === []) {
            return $query->whereRaw('1=0');
        }

        $storeProductIds = StoreProductSku::query()
            ->whereIn('id', $storeSkuIds)
            ->distinct()
            ->pluck('store_product_id')
            ->all();

        if ($storeProductIds === []) {
            return $query->whereRaw('1=0');
        }

        return $query->whereIn('id', $storeProductIds);
    }

    public function isPlatformAdmin(User $user): bool
    {
        $admins = AdminUser::query()->where('user_id', $user->id)->where('status', 'active')->get();
        foreach ($admins as $admin) {
            if ($admin->hasGlobalRoleScope() && ! $admin->isStoreManager()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int,int>
     */
    public function managedStoreIds(User $user): array
    {
        return StoreMember::query()
            ->where('user_id', $user->id)
            ->whereIn('role', [StoreMember::ROLE_OWNER, StoreMember::ROLE_MANAGER])
            ->where('status', 'active')
            ->pluck('store_id')
            ->all();
    }

    /**
     * 用户端发帖/编辑时解析商品：必须在售且在可选范围内，否则抛校验异常。
     *
     * @return array<string,mixed>|null null 表示未提交商品（不改动）
     */
    public function resolveForUser(User $user, ?string $publicId): ?array
    {
        if ($publicId === null || $publicId === '') {
            return null;
        }

        $product = $this->scopeForUser($user)->where('public_id', $publicId)->first();
        if ($product === null) {
            throw ValidationException::withMessages(['product_public_id' => '所选商品不存在、已下架或不在你可分享的范围内。']);
        }

        return $this->snapshot($product);
    }

    /**
     * 后台代发解析商品：管理员可挂任意在售商品。
     *
     * @return array<string,mixed>
     */
    public function resolveForAdmin(AdminUser $admin, string $publicId): array
    {
        $product = StoreProduct::query()
            ->where('public_id', $publicId)
            ->where('status', StoreProduct::STATUS_ON_SALE)
            ->first();
        if ($product === null) {
            throw ValidationException::withMessages(['product_public_id' => '所选商品不存在或已下架。']);
        }

        return $this->snapshot($product);
    }

    /** 展示价：取首个 SKU 成交价（会员价更低时取会员价），无 SKU 时取商品原价。 */
    public function displayPriceAmount(StoreProduct $product): int
    {
        $sku = $product->skus()->first();

        return $sku !== null
            ? $product->salePriceAmount((int) $sku->cash_amount)
            : (int) $product->original_price_amount;
    }

    /**
     * 生成帖子上保存的商品快照（发帖时价格/名称/封面冻结，避免后续商家改价导致旧帖展示失真）。
     *
     * @return array<string,mixed>
     */
    public function snapshot(StoreProduct $product): array
    {
        $product->loadMissing('store:id,name');

        return [
            'store_product_id' => $product->id,
            'product_name' => $product->name,
            'product_cover_url' => $product->cover_url,
            'product_price_amount' => $this->displayPriceAmount($product),
            'product_store_id' => $product->store_id,
            'product_store_name' => $product->store?->name,
        ];
    }

    /**
     * 将快照字段（或全 null 表示移除）合并进待写入数据。
     * 未提交 product_public_id 时返回空数组，调用方据此决定是否更新（编辑场景保持不变）。
     *
     * @param  User|AdminUser  $actor
     * @return array<string,mixed>
     */
    public function mergeIntoData(mixed $actor, array $data): array
    {
        if (! array_key_exists('product_public_id', $data)) {
            return [];
        }

        $publicId = $data['product_public_id'];
        if ($publicId === null || $publicId === '') {
            return [
                'store_product_id' => null,
                'product_name' => null,
                'product_cover_url' => null,
                'product_price_amount' => null,
                'product_store_id' => null,
                'product_store_name' => null,
            ];
        }

        if ($actor instanceof AdminUser) {
            return $this->resolveForAdmin($actor, (string) $publicId);
        }

        return $this->resolveForUser($actor, (string) $publicId) ?? [];
    }
}
