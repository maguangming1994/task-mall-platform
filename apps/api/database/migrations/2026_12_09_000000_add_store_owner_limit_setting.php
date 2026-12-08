<?php

use App\Modules\Settings\Models\SystemSettingDefinition;
use App\Modules\Store\Services\StoreSettingsService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

return new class extends Migration
{
    public function up(): void
    {
        SystemSettingDefinition::query()->firstOrCreate(
            ['setting_key' => StoreSettingsService::SETTING_KEY],
            [
                'group_code' => 'store',
                'name' => '单人可运营门店数',
                'description' => '在门店管理中保存并发布后立即生效；统计店主名下待审核、营业中和已暂停的门店。',
                'value_type' => 'integer',
                'unit' => '家',
                'options' => null,
                'validation_rules' => ['min' => 1, 'max' => 1000],
                'default_value' => StoreSettingsService::DEFAULT_OWNER_STORE_LIMIT,
                'risk_level' => 'normal',
                'enabled' => true,
            ],
        );

        Cache::forget('system-setting:active:'.StoreSettingsService::SETTING_KEY);
        Cache::forget('system-setting:last-good:'.StoreSettingsService::SETTING_KEY);
    }

    public function down(): void
    {
        // 保留配置项与已发布版本，避免回滚时丢失运营调整。
    }
};
