<?php

namespace App\Modules\Store\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Settings\Services\SystemSettingService;
use App\Modules\Store\Models\Store;
use Illuminate\Validation\ValidationException;
use Throwable;

class StoreSettingsService
{
    public const SETTING_KEY = 'stores.owner_store_limit';

    public const DEFAULT_OWNER_STORE_LIMIT = 50;

    public function __construct(private readonly SystemSettingService $settings) {}

    public function ownerStoreLimit(): int
    {
        try {
            $value = $this->settings->read(self::SETTING_KEY)['value'] ?? self::DEFAULT_OWNER_STORE_LIMIT;
        } catch (Throwable) {
            $value = self::DEFAULT_OWNER_STORE_LIMIT;
        }

        return max(1, min(1000, (int) $value));
    }

    public function updateOwnerStoreLimit(int $limit, AdminUser $actor): int
    {
        $reason = "调整单人可运营门店上限为 {$limit} 家。";
        $this->settings->saveDraft(self::SETTING_KEY, $limit, $reason, $actor);
        $this->settings->publish(self::SETTING_KEY, $actor);

        return $this->ownerStoreLimit();
    }

    public function assertOwnerCanCreate(User $owner): void
    {
        $limit = $this->ownerStoreLimit();
        $count = Store::query()
            ->withoutGlobalScope('campus_context')
            ->where('owner_user_id', $owner->id)
            ->whereIn('status', [Store::STATUS_PENDING, Store::STATUS_ACTIVE, Store::STATUS_SUSPENDED])
            ->count();
        if ($count >= $limit) {
            throw ValidationException::withMessages([
                'store' => ["同一账号最多同时运营 {$limit} 家门店，请先关停不再使用的门店。"],
            ]);
        }
    }
}
