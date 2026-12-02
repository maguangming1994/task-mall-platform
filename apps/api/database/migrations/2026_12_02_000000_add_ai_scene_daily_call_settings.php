<?php

use App\Modules\Settings\Models\SystemSettingDefinition;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

return new class extends Migration
{
    /** @var array<string,array{0:string,1:int}> */
    private const SETTINGS = [
        'content_moderation' => ['内容审核 AI 每日调用上限', 20000],
        'robot_post_generate' => ['机器人发帖 AI 每日调用上限', 500],
        'task_polish' => ['任务文案润色 AI 每日调用上限', 2000],
        'material_summary' => ['素材摘要 AI 每日调用上限', 1000],
        'support_qa' => ['客服问答 AI 每日调用上限', 3000],
    ];

    public function up(): void
    {
        foreach (self::SETTINGS as $scene => [$name, $default]) {
            $key = 'ai.scene.'.$scene.'.daily_calls';

            // 已存在时不覆盖，避免冲掉线上已发布的额度配置。
            SystemSettingDefinition::query()->firstOrCreate(
                ['setting_key' => $key],
                [
                    'group_code' => 'ai',
                    'name' => $name,
                    'description' => '在配置中心发布后立即生效，无需重启服务；0 表示不限制。',
                    'value_type' => 'integer',
                    'unit' => '次',
                    'options' => null,
                    'validation_rules' => ['min' => 0, 'max' => 1000000],
                    'default_value' => $default,
                    'risk_level' => 'normal',
                    'enabled' => true,
                ],
            );

            Cache::forget('system-setting:active:'.$key);
            Cache::forget('system-setting:last-good:'.$key);
        }
    }

    public function down(): void
    {
        // 保留配置项与已发布版本，避免回滚时丢失运营调整的额度。
    }
};
