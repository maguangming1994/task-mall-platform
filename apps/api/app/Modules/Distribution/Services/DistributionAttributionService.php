<?php

namespace App\Modules\Distribution\Services;

use App\Common\Exceptions\DistributionDisabledException;
use App\Models\User;
use App\Modules\Distribution\Models\DistributionAttribution;
use App\Modules\Distribution\Models\DistributionDistributor;
use App\Modules\Growth\Models\Referral;
use App\Modules\Operations\Services\ModuleGateService;
use App\Modules\Product\Models\Product;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreProduct;
use Illuminate\Validation\ValidationException;

class DistributionAttributionService
{
    public function __construct(
        private readonly DistributionTokenService $tokens,
        private readonly ModuleGateService $gates,
        private readonly DistributionSettingService $settings,
        private readonly DistributionDistributorService $distributors,
        private readonly DistributionLevelService $levels,
    ) {}

    /** @return array{share_token:string,expires_at:string,product_type:string,product_id:string} */
    public function issue(User $user, string $productType, string $productPublicId, ?int $campusId): array
    {
        $this->ensureEnabled();
        $product = $this->productByPublicId($productType, $productPublicId);
        $campusId = $this->validateProduct($product, $productType, $campusId ?? 0);
        $token = $this->tokens->issue((int) $user->id, $productType, (int) $product->id, $campusId);

        return [
            'share_token' => $token['token'],
            'expires_at' => now()->setTimestamp($token['expires_at'])->toIso8601String(),
            'product_type' => $productType,
            'product_id' => $productPublicId,
        ];
    }

    /** @return array{claimed:bool,reason?:string,expires_at?:string} */
    public function claim(User $buyer, string $token, string $productPublicId, ?int $campusId): array
    {
        $this->ensureEnabled();
        $data = $this->tokens->decode($token);
        $product = $this->productById($data['product_type'], $data['product_id']);
        if ((string) $product->public_id !== $productPublicId) {
            throw ValidationException::withMessages(['share_token' => ['分享参数与当前商品不匹配。']]);
        }
        $tokenCampusId = $this->validateProduct($product, $data['product_type'], $data['campus_id']);
        if ($campusId !== null && $campusId > 0 && $tokenCampusId > 0 && $campusId !== $tokenCampusId) {
            throw ValidationException::withMessages(['share_token' => ['不能领取其他校区的商品分享。']]);
        }
        if ((int) $buyer->id === $data['sharer_user_id']) {
            return ['claimed' => false, 'reason' => 'self_purchase'];
        }

        $attribution = DistributionAttribution::query()->updateOrCreate(
            ['buyer_user_id' => $buyer->id, 'product_type' => $data['product_type'], 'product_id' => $product->id, 'campus_id' => $tokenCampusId],
            ['sharer_user_id' => $data['sharer_user_id'], 'token_hash' => $this->tokens->hash($token), 'claimed_at' => now(), 'expires_at' => now()->setTimestamp($data['expires_at'])],
        );

        return ['claimed' => true, 'expires_at' => $attribution->expires_at?->toIso8601String()];
    }

    /** @return array<string,mixed>|null */
    public function snapshot(User $buyer, string $productType, Product|StoreProduct $product, ?int $campusId): ?array
    {
        $campusId = max(0, (int) $campusId);
        if (! $this->gates->effective('module_distribution', $campusId > 0 ? $campusId : null, $buyer->public_id)
            || ! $this->settings->enabled()
            || (int) $product->distribution_l1_bps <= 0) {
            return null;
        }
        $attribution = DistributionAttribution::query()
            ->where('buyer_user_id', $buyer->id)
            ->where('product_type', $productType)
            ->where('product_id', $product->id)
            ->where('campus_id', $campusId)
            ->where('expires_at', '>', now())
            ->first();
        if ($attribution === null || (int) $attribution->sharer_user_id === (int) $buyer->id) {
            return null;
        }

        $sharerId = (int) $attribution->sharer_user_id;
        $sharerDistributor = DistributionDistributor::query()->where('user_id', $sharerId)->first();
        // 已在册但被停用或过期：立即停止产生新佣金（历史佣金不回溯）
        if ($sharerDistributor !== null && ! $sharerDistributor->isPayable()) {
            return null;
        }
        // 未在册：是否允许非分销员分享由平台开关决定
        if ($sharerDistributor === null && $this->settings->shareRequiresDistributor()) {
            return null;
        }

        $l1LevelCode = $sharerDistributor?->level_code;
        $l1CoefficientMilli = $this->levels->coefficientMilli($l1LevelCode);

        $snapshot = [
            'attribution_id' => (int) $attribution->id,
            'l1_user_id' => $sharerId,
            // 推广码随下单快照固定，供门店小票「分销码」组件直接打印
            'l1_invite_code' => $sharerDistributor?->invite_code,
            // 保留商品原始比例键，兼容既有快照消费方
            'l1_bps' => (int) $product->distribution_l1_bps,
            'l1_rate_bps' => $this->effectiveBps((int) $product->distribution_l1_bps, $l1CoefficientMilli),
            'l1_coefficient_milli' => $l1CoefficientMilli,
            'l1_level_code' => $l1LevelCode,
            'l2_user_id' => null,
            'l2_bps' => 0,
            'l2_rate_bps' => 0,
            'l2_coefficient_milli' => 1000,
            'l2_level_code' => null,
        ];
        $l2Rate = (int) $product->distribution_l2_bps;
        if ($l2Rate > 0) {
            // 优先走固定上下级绑定；未绑定上级时回退到推荐关系推导
            $parent = $this->distributors->activeParent($sharerDistributor?->parent_user_id);
            if ($parent !== null) {
                $l2UserId = (int) $parent->user_id;
                $l2LevelCode = $parent->level_code;
            } else {
                $referrerId = Referral::query()
                    ->where('referred_user_id', $sharerId)
                    ->whereNull('revoked_at')
                    ->value('referrer_user_id');
                $l2UserId = $referrerId === null ? null : (int) $referrerId;
                $l2LevelCode = null;
            }
            if ($l2UserId !== null && ! in_array($l2UserId, [(int) $buyer->id, $sharerId], true)) {
                $l2CoefficientMilli = $this->levels->coefficientMilli($l2LevelCode);
                $snapshot['l2_user_id'] = $l2UserId;
                $snapshot['l2_bps'] = $l2Rate;
                $snapshot['l2_rate_bps'] = $this->effectiveBps($l2Rate, $l2CoefficientMilli);
                $snapshot['l2_coefficient_milli'] = $l2CoefficientMilli;
                $snapshot['l2_level_code'] = $l2LevelCode;
            }
        }

        return $snapshot;
    }

    private function ensureEnabled(): void
    {
        if (! $this->settings->enabled()) {
            throw new DistributionDisabledException;
        }
    }

    private function effectiveBps(int $baseBps, int $coefficientMilli): int
    {
        return max(0, min(10000, intdiv(max(0, $baseBps) * max(0, $coefficientMilli), 1000)));
    }

    private function productByPublicId(string $productType, string $publicId): Product|StoreProduct
    {
        return match ($productType) {
            'platform' => Product::query()->withoutGlobalScopes()->with('category')->where('public_id', $publicId)->firstOrFail(),
            'store' => StoreProduct::query()->with('store')->where('public_id', $publicId)->firstOrFail(),
            default => throw ValidationException::withMessages(['product_type' => ['商品类型不支持。']]),
        };
    }

    private function productById(string $productType, int $id): Product|StoreProduct
    {
        return match ($productType) {
            'platform' => Product::query()->withoutGlobalScopes()->with('category')->findOrFail($id),
            'store' => StoreProduct::query()->with('store')->findOrFail($id),
            default => throw ValidationException::withMessages(['product_type' => ['商品类型不支持。']]),
        };
    }

    private function validateProduct(Product|StoreProduct $product, string $productType, int $campusId): int
    {
        $active = $productType === 'platform'
            ? $product->status === 'on_sale' && $product->category?->status === 'active'
            : $product->status === StoreProduct::STATUS_ON_SALE && $product->store?->status === Store::STATUS_ACTIVE;
        if (! $active || (int) $product->distribution_l1_bps <= 0) {
            throw ValidationException::withMessages(['product_id' => ['该商品当前未开启分销。']]);
        }
        $productCampusId = (int) ($product->campus_id ?? 0);
        if ($productCampusId > 0 && $campusId > 0 && $productCampusId !== $campusId) {
            throw ValidationException::withMessages(['campus_id' => ['商品与校区不匹配。']]);
        }

        return $productCampusId > 0 ? $productCampusId : max(0, $campusId);
    }
}
