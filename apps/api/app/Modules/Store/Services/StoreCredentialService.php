<?php

namespace App\Modules\Store\Services;

use App\Modules\Store\Models\Store;
use Illuminate\Support\Carbon;

/**
 * 门店资质展示：营业执照、食品经营许可证与店内环境。
 * 当前由门店手动上传并填写有效期，AI 识别后续再接入。
 */
class StoreCredentialService
{
    public const TYPE_BUSINESS_LICENSE = 'business_license';

    public const TYPE_FOOD_LICENSE = 'food_license';

    /** @return array<string, mixed> */
    public function present(Store $store): array
    {
        $environment = $this->environmentImages($store);

        return [
            'business_license' => $this->presentDocument($store, self::TYPE_BUSINESS_LICENSE),
            'food_license' => $this->presentDocument($store, self::TYPE_FOOD_LICENSE),
            'environment_images' => $environment,
            'has_business_license' => filled($store->business_license_url),
            'has_food_license' => filled($store->food_license_url),
            'has_environment' => $environment !== [],
            'is_complete' => filled($store->business_license_url) && filled($store->food_license_url) && $environment !== [],
            'expiring_soon' => $this->expiringSoon($store),
            'updated_at' => $store->credentials_updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function presentDocument(Store $store, string $type): array
    {
        $isBusiness = $type === self::TYPE_BUSINESS_LICENSE;
        $expireAt = $isBusiness ? $store->license_expire_at : $store->food_license_expire_at;

        return [
            'type' => $type,
            'url' => $isBusiness ? $store->business_license_url : $store->food_license_url,
            'number' => $isBusiness ? $store->license_no : $store->food_license_no,
            'expire_at' => $expireAt?->toDateString(),
            'expiring_soon' => $expireAt !== null && $expireAt->lte(now()->addDays(30)),
        ];
    }

    /** @return array<int, string> */
    public function environmentImages(Store $store): array
    {
        return array_values(array_filter(
            array_map(static fn ($url): string => trim((string) $url), (array) ($store->environment_images ?? [])),
            static fn (string $url): bool => $url !== '',
        ));
    }

    private function expiringSoon(Store $store): bool
    {
        return $this->documentExpiringSoon($store->license_expire_at)
            || $this->documentExpiringSoon($store->food_license_expire_at);
    }

    private function documentExpiringSoon(?Carbon $expireAt): bool
    {
        return $expireAt !== null && $expireAt->lte(now()->addDays(30));
    }
}
