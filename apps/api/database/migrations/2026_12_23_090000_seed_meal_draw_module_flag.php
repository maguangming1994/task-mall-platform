<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 霸王餐抽奖入口开关：正常期开放，小程序审核期由 ModuleGateService 强制关闭。
 * 与后台「功能灰度发布 → 一键审核模式」的 REVIEW_MODULES 清单保持同步。
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('feature_flags')->updateOrInsert(
            ['code' => 'module_meal_draw'],
            [
                'name' => '霸王餐抽奖',
                'mode' => 'enabled',
                'rollout_percentage' => 100,
                'audience' => json_encode([], JSON_UNESCAPED_UNICODE),
                'platform_modes' => json_encode(['h5' => 'enabled'], JSON_UNESCAPED_UNICODE),
                'version' => 1,
                'placeholder_title_reviewing' => '功能升级中',
                'placeholder_desc_reviewing' => '霸王餐活动正在升级优化，稍作等待，精彩马上回来。',
                'placeholder_title_reviewed' => '服务维护中',
                'placeholder_desc_reviewed' => '霸王餐活动正在进行服务升级，预计很快恢复，感谢你的耐心等待。',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }

    public function down(): void
    {
        DB::table('feature_flags')->where('code', 'module_meal_draw')->delete();
    }
};
