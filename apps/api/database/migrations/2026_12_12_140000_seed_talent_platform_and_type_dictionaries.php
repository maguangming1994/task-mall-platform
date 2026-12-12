<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 达人入驻依赖「主营平台 / 达人类型」字典：字典为空时小程序无法选择平台、后台筛选也为空。
 * 这里只补齐缺失的内置项，不覆盖后台已改过的名称、排序与启停状态。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('talent_platforms')) {
            $this->seedMissing('talent_platforms', [
                'xiaohongshu' => '小红书',
                'douyin' => '抖音',
                'kuaishou' => '快手',
                'weibo' => '微博',
                'bilibili' => 'B站',
                'taobao_guangguang' => '逛逛',
                'dewu' => '得物',
                'jd' => '京东',
                'wechat_channels' => '视频号',
                'zhihu' => '知乎',
            ]);
        }

        if (Schema::hasTable('talent_types')) {
            $this->seedMissing('talent_types', [
                'beauty' => '美妆护肤',
                'fashion' => '穿搭时尚',
                'food' => '美食探店',
                'campus_life' => '校园生活',
                'study' => '学习成长',
                'career' => '职场干货',
                'digital' => '数码科技',
                'gaming' => '游戏电竞',
                'fitness' => '健身运动',
                'travel' => '旅行户外',
                'parenting' => '母婴亲子',
                'home' => '家居好物',
                'entertainment' => '影视娱乐',
                'music_dance' => '音乐舞蹈',
                'photography' => '摄影剪辑',
                'emotion' => '情感',
                'pets' => '萌宠',
                'talent_show' => '才艺',
                'knowledge' => '知识科普',
                'wellness' => '健康养生',
                'finance' => '财经',
            ]);
        }
    }

    public function down(): void
    {
        // 字典为业务基础数据，回滚时保留，避免误删后台新增或修改的配置。
    }

    /**
     * @param  array<string, string>  $names
     */
    private function seedMissing(string $table, array $names): void
    {
        $existing = DB::table($table)->pluck('code')->all();
        $now = now();
        $rows = [];
        $sort = count($existing);
        foreach ($names as $code => $name) {
            if (in_array($code, $existing, true)) {
                continue;
            }
            $sort++;
            $rows[] = [
                'code' => $code,
                'name' => $name,
                'sort' => $sort,
                'enabled' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        if ($rows !== []) {
            DB::table($table)->insert($rows);
        }
    }
};
