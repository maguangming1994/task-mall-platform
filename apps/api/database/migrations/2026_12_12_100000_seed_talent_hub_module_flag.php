<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 达人专区入口开关：默认关闭，后台“功能灰度发布”打开后展示聚合入口。
 * 父级为 module_talent，达人中心关闭时本入口同步关闭。
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('feature_flags')->updateOrInsert(
            ['code' => 'module_talent_hub'],
            [
                'name' => '达人专区',
                'mode' => 'disabled',
                'rollout_percentage' => 0,
                'audience' => json_encode([], JSON_UNESCAPED_UNICODE),
                'platform_modes' => json_encode((object) [], JSON_UNESCAPED_UNICODE),
                'version' => 1,
                'placeholder_title_reviewing' => '达人专区暂未开放',
                'placeholder_desc_reviewing' => '达人专区正在进行功能测试，稍后再来看看。',
                'placeholder_title_reviewed' => '达人专区暂未开放',
                'placeholder_desc_reviewed' => '达人专区入口当前已关闭。',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }

    public function down(): void
    {
        DB::table('feature_flags')->where('code', 'module_talent_hub')->delete();
    }
};
