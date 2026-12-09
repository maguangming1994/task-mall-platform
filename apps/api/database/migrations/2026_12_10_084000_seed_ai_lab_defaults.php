<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** @var list<array{capability: string, code: string, name: string, description: string, prompt_template: string, negative_prompt: ?string, options: array<string, mixed>, sort_weight: int}> */
    private const TEMPLATES = [
        [
            'capability' => 'copy',
            'code' => 'store_product',
            'name' => '商品卖点文案',
            'description' => '根据商品名称、卖点与目标人群，生成可直接用于商品详情与朋友圈的短文案。',
            'prompt_template' => "你是校园餐饮门店的文案助手。请围绕商品「{topic}」写 3 条中文短文案，每条不超过 60 字：\n1. 突出食材与口感；\n2. 适合校园场景；\n3. 不使用绝对化用语与虚假承诺。\n补充信息：{keywords}",
            'negative_prompt' => null,
            'options' => ['tones' => ['真诚朴实', '年轻活泼', '简洁有力'], 'max_chars' => 60],
            'sort_weight' => 100,
        ],
        [
            'capability' => 'copy',
            'code' => 'store_activity',
            'name' => '门店活动文案',
            'description' => '生成满减、新品、限时活动的门店公告文案。',
            'prompt_template' => '你是校园餐饮门店的运营助手。为活动「{topic}」写 2 条中文公告文案，每条不超过 80 字，说明活动内容、时间与参与方式，不使用绝对化用语。补充信息：{keywords}',
            'negative_prompt' => null,
            'options' => ['tones' => ['热情', '克制'], 'max_chars' => 80],
            'sort_weight' => 90,
        ],
        [
            'capability' => 'copy',
            'code' => 'campus_note',
            'name' => '校园分享文案',
            'description' => '为学生用户生成社团、活动、学习经验分享文案。',
            'prompt_template' => '你是校园内容助手。围绕「{topic}」写 2 条适合校园社区发布的中文文案，每条不超过 80 字，真实、有信息量，不包含联系方式与引流内容。补充信息：{keywords}',
            'negative_prompt' => null,
            'options' => ['tones' => ['真诚', '轻松'], 'max_chars' => 80],
            'sort_weight' => 80,
        ],
        [
            'capability' => 'image',
            'code' => 'dish_poster',
            'name' => '菜品氛围图',
            'description' => '以菜品图为基础生成竖版氛围图，突出热气、光泽与分量。',
            'prompt_template' => '专业美食摄影，{topic}，热气升腾，暖色侧光，浅景深，木质桌面，竖版构图，真实食物质感，商业广告级',
            'negative_prompt' => '低清晰度，画面模糊，食物变形，人物正脸，文字，水印，过曝，塑料感',
            'options' => ['sizes' => ['720*1280', '1024*1024'], 'default_size' => '720*1280'],
            'sort_weight' => 100,
        ],
        [
            'capability' => 'image',
            'code' => 'campus_poster',
            'name' => '校园活动图',
            'description' => '生成校园活动、社团招新的竖版配图。',
            'prompt_template' => '校园活动视觉，{topic}，明亮自然光，年轻活力，构图干净，留出标题空间，真实摄影质感',
            'negative_prompt' => '低清晰度，人物正脸，文字，水印，过度渲染',
            'options' => ['sizes' => ['720*1280', '1024*1024'], 'default_size' => '720*1280'],
            'sort_weight' => 90,
        ],
        [
            'capability' => 'video',
            'code' => 'dish_preview',
            'name' => '菜品短视频',
            'description' => '以菜品首帧图生成竖版短视频，适合门店首页与商品详情。',
            'prompt_template' => '镜头缓慢推近，{topic}，热气升腾，酱汁油亮，暖色侧光，真实食物质感，轻微手持呼吸感',
            'negative_prompt' => '低清晰度，画面模糊，食物变形，人物正脸，文字，水印，过曝',
            'options' => ['resolutions' => ['480P', '720P', '1080P'], 'default_resolution' => '480P', 'durations' => [5, 10, 15], 'default_duration' => 10],
            'sort_weight' => 100,
        ],
    ];

    public function up(): void
    {
        foreach (self::TEMPLATES as $template) {
            $exists = DB::table('ai_lab_templates')
                ->where('capability', $template['capability'])
                ->where('code', $template['code'])
                ->exists();
            if ($exists) {
                continue;
            }
            DB::table('ai_lab_templates')->insert([
                'public_id' => (string) Str::ulid(),
                'capability' => $template['capability'],
                'code' => $template['code'],
                'name' => $template['name'],
                'description' => $template['description'],
                'cover_url' => null,
                'system_prompt' => null,
                'prompt_template' => $template['prompt_template'],
                'negative_prompt' => $template['negative_prompt'],
                'variables' => json_encode(['topic', 'keywords'], JSON_UNESCAPED_UNICODE),
                'options' => json_encode($template['options'], JSON_UNESCAPED_UNICODE),
                'status' => 'active',
                'sort_weight' => $template['sort_weight'],
                'version' => 1,
                'created_by_admin_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('feature_flags')->updateOrInsert(
            ['code' => 'module_ai_lab'],
            [
                'name' => 'AI 实验室',
                'mode' => 'disabled',
                'rollout_percentage' => 0,
                'platform_modes' => json_encode(['h5' => 'disabled', 'wechat-mini' => 'disabled'], JSON_UNESCAPED_UNICODE),
                'version' => 1,
                'placeholder_title_reviewing' => '开发中',
                'placeholder_desc_reviewing' => 'AI 实验室正在开发中，敬请期待。',
                'placeholder_title_reviewed' => '暂未开放',
                'placeholder_desc_reviewed' => 'AI 实验室暂未开放，敬请期待。',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }

    public function down(): void
    {
        DB::table('ai_lab_templates')->whereIn('code', array_column(self::TEMPLATES, 'code'))->delete();
        DB::table('feature_flags')->where('code', 'module_ai_lab')->delete();
    }
};
