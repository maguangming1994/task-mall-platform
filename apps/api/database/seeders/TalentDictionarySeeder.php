<?php

namespace Database\Seeders;

use App\Modules\Talent\Models\TalentPlatform;
use App\Modules\Talent\Models\TalentType;
use Illuminate\Database\Seeder;

class TalentDictionarySeeder extends Seeder
{
    public function run(): void
    {
        $platforms = [
            ['code' => 'xiaohongshu', 'name' => '小红书'],
            ['code' => 'douyin', 'name' => '抖音'],
            ['code' => 'kuaishou', 'name' => '快手'],
            ['code' => 'weibo', 'name' => '微博'],
            ['code' => 'bilibili', 'name' => 'B站'],
            ['code' => 'taobao_guangguang', 'name' => '逛逛'],
            ['code' => 'dewu', 'name' => '得物'],
            ['code' => 'jd', 'name' => '京东'],
            ['code' => 'wechat_channels', 'name' => '视频号'],
            ['code' => 'zhihu', 'name' => '知乎'],
        ];
        foreach ($platforms as $index => $platform) {
            TalentPlatform::query()->updateOrCreate(
                ['code' => $platform['code']],
                ['name' => $platform['name'], 'sort' => $index + 1, 'enabled' => true],
            );
        }

        $types = [
            ['code' => 'beauty', 'name' => '美妆护肤'],
            ['code' => 'fashion', 'name' => '穿搭时尚'],
            ['code' => 'food', 'name' => '美食探店'],
            ['code' => 'campus_life', 'name' => '校园生活'],
            ['code' => 'study', 'name' => '学习成长'],
            ['code' => 'career', 'name' => '职场干货'],
            ['code' => 'digital', 'name' => '数码科技'],
            ['code' => 'gaming', 'name' => '游戏电竞'],
            ['code' => 'fitness', 'name' => '健身运动'],
            ['code' => 'travel', 'name' => '旅行户外'],
            ['code' => 'parenting', 'name' => '母婴亲子'],
            ['code' => 'home', 'name' => '家居好物'],
            ['code' => 'entertainment', 'name' => '影视娱乐'],
            ['code' => 'music_dance', 'name' => '音乐舞蹈'],
            ['code' => 'photography', 'name' => '摄影剪辑'],
            ['code' => 'emotion', 'name' => '情感'],
            ['code' => 'pets', 'name' => '萌宠'],
            ['code' => 'talent_show', 'name' => '才艺'],
            ['code' => 'knowledge', 'name' => '知识科普'],
            ['code' => 'wellness', 'name' => '健康养生'],
            ['code' => 'finance', 'name' => '财经'],
        ];
        foreach ($types as $index => $type) {
            TalentType::query()->updateOrCreate(
                ['code' => $type['code']],
                ['name' => $type['name'], 'sort' => $index + 1, 'enabled' => true],
            );
        }
    }
}
