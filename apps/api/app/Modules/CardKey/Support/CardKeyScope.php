<?php

namespace App\Modules\CardKey\Support;

use App\Modules\CardKey\Models\CardKeyStock;

/** 卡密池归属：平台 SKU 或门店 SKU，二者共用一套池表与发放逻辑。 */
final class CardKeyScope
{
    public function __construct(
        public readonly string $ownerType,
        public readonly ?int $storeId,
        public readonly ?int $productSkuId,
        public readonly ?int $storeProductSkuId,
    ) {}

    public static function platform(int $productSkuId): self
    {
        return new self(CardKeyStock::OWNER_PLATFORM, null, $productSkuId, null);
    }

    public static function store(int $storeId, int $storeProductSkuId): self
    {
        return new self(CardKeyStock::OWNER_STORE, $storeId, null, $storeProductSkuId);
    }

    public function scopeKey(): string
    {
        return $this->ownerType === CardKeyStock::OWNER_STORE
            ? 'store:'.$this->storeId.':ssku:'.$this->storeProductSkuId
            : 'platform:sku:'.$this->productSkuId;
    }

    public function isStore(): bool
    {
        return $this->ownerType === CardKeyStock::OWNER_STORE;
    }
}
