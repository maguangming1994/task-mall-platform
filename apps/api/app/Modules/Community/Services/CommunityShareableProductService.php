<?php

namespace App\Modules\Community\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Store\Models\StoreMember;
use App\Modules\Store\Models\StoreProduct;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * 社区帖子挂载商品的可选范围判定与快照解析。
 *
 * 所有登录用户都可选"全部在售商品"（含本人购买过的、各门店在售的、平台在售的）。
 * 服务端在挂载时强制校验在售状态，防止挂已下架商品导致读者买不到。
 */
class CommunityShareableProductService
{
    /**
     * 返回当前用户可选店铺商品的基础查询（已限定 on_sale）。
     * 排序、分页、搜索由调用方追加。
     *
     * 发帖挂商品：所有登录用户都可选"全部在售商品"——含本人购买过的、
     * 各门店在售的、平台在售的；已下架的不可选（基础查询已过滤）。
     * 已购商品若仍在售自然也包含在内；若已下架则不允许再挂（避免读者点进去买不到）。
     */
    public function scopeForUser(User $user): Builder
    {
        return StoreProduct::query()->where('status', StoreProduct::STATUS_ON_SALE);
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
