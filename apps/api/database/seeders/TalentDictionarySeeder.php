<?php

namespace Database\Seeders;

use App\Modules\Talent\Models\TalentLevel;
use App\Modules\Talent\Models\TalentPlatform;
use App\Modules\Talent\Models\TalentTaskCategory;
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

        $levels = [
            ['code' => 'L1', 'name' => '新芽达人', 'min_growth_score' => 0, 'benefits' => ['完成入驻，可领取基础达人任务']],
            ['code' => 'L2', 'name' => '创作新人', 'min_growth_score' => 500, 'benefits' => ['解锁全部普通达人任务']],
            ['code' => 'L3', 'name' => '优质创作者', 'min_growth_score' => 1500, 'benefits' => ['任务列表优先推荐', '专属等级标识']],
            ['code' => 'L4', 'name' => '内容达人', 'min_growth_score' => 3000, 'benefits' => ['解锁高价任务', '结算加速 T+1']],
            ['code' => 'L5', 'name' => '头部达人', 'min_growth_score' => 5000, 'benefits' => ['平台签约合作', '首页达人曝光位', '专属运营支持']],
        ];
        foreach ($levels as $index => $level) {
            TalentLevel::query()->updateOrCreate(
                ['code' => $level['code']],
                ['name' => $level['name'], 'min_growth_score' => $level['min_growth_score'], 'benefits' => $level['benefits'], 'sort' => $index + 1, 'enabled' => true],
            );
        }

        $categories = [
            ['code' => 'fun', 'name' => '趣味类', 'color' => 'green', 'description' => '街采、整活、趣味互动等轻松向内容'],
            ['code' => 'talk', 'name' => '口播类', 'color' => 'purple', 'description' => '好物讲解、口播种草等出镜讲解内容'],
            ['code' => 'shop', 'name' => '探店类', 'color' => 'blue', 'description' => '门店、餐饮、校园周边探店体验'],
            ['code' => 'story', 'name' => '剧情类', 'color' => 'orange', 'description' => '短剧、情景演绎等剧情向内容'],
            ['code' => 'review', 'name' => '测评类', 'color' => 'gray', 'description' => '产品、服务实测与横向对比'],
            ['code' => 'seed', 'name' => '种草类', 'color' => 'red', 'description' => '好物分享、使用体验种草'],
            ['code' => 'challenge', 'name' => '挑战类', 'color' => 'dark', 'description' => '话题挑战、打卡任务等互动内容'],
        ];
        foreach ($categories as $index => $category) {
            TalentTaskCategory::query()->updateOrCreate(
                ['code' => $category['code']],
                ['name' => $category['name'], 'color' => $category['color'], 'description' => $category['description'], 'sort' => $index + 1, 'enabled' => true],
            );
        }
    }
}
