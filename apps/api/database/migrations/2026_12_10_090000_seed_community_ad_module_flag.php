<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 社区广告投放独立开关：使广告/付费置顶可在审核期单独下线，而不影响社区发帖。
 * 默认开启以保持现有线上行为，审核期由 reviewForcedOff 强制关闭。
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('feature_flags')->updateOrInsert(
            ['code' => 'module_community_ad'],
            [
                'name' => '社区广告投放',
                'mode' => 'enabled',
                'rollout_percentage' => 100,
                'platform_modes' => json_encode(['h5' => 'enabled'], JSON_UNESCAPED_UNICODE),
                'version' => 1,
                'placeholder_title_reviewing' => '功能升级中',
                'placeholder_desc_reviewing' => '广告投放功能正在升级优化，稍作等待，精彩马上回来。',
                'placeholder_title_reviewed' => '服务维护中',
                'placeholder_desc_reviewed' => '广告投放功能正在进行服务升级，预计很快恢复，感谢你的耐心等待。',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }

    public function down(): void
    {
        DB::table('feature_flags')->where('code', 'module_community_ad')->delete();
    }
};
