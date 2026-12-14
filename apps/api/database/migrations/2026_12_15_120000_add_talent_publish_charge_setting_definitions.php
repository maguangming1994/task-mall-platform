<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 补齐“达人任务发布服务费 / 保证金”配置项定义。
 *
 * 这两个定义只存在于 SystemSettingDefinitionSeeder 中，但生产部署脚本
 * （scripts/deploy-production.sh）只跑 migrate 与指定的几个 Seeder，
 * 并不执行 SystemSettingDefinitionSeeder，导致生产库
 * system_setting_definitions 表里缺少这两行：
 *   - 配置中心“任务”分类看不到这两项，无法调整金额；
 *   - 业务读取时 SystemSettingService::read() 抛 SETTING_NOT_FOUND，
 *     PublisherDepositService 回退到代码里的硬编码默认值
 *     （¥99 服务费 + ¥500 保证金），造成“余额不足”且无法在后台修改。
 *
 * 这里用 updateOrInsert 幂等写入，与已有迁移
 * 2026_12_07_120000_add_decoration_templates_setting_definition 保持一致，
 * 部署后配置中心即可看到并发布这两项；未发布时 read() 返回 default_value，
 * 不再走硬编码兜底。
 */
return new class extends Migration
{
    private const DEFINITIONS = [
        [
            'setting_key' => 'tasks.talent_publish_fee_cents',
            'group_code' => 'tasks',
            'name' => '达人任务发布服务费',
            'value_type' => 'money',
            'unit' => '分',
            'validation_rules' => ['min' => 0, 'max' => 100000000],
            'default_value' => 9900,
            'risk_level' => 'high',
        ],
        [
            'setting_key' => 'tasks.talent_publish_deposit_cents',
            'group_code' => 'tasks',
            'name' => '达人任务发布保证金',
            'value_type' => 'money',
            'unit' => '分',
            'validation_rules' => ['min' => 0, 'max' => 100000000],
            'default_value' => 50000,
            'risk_level' => 'high',
        ],
    ];

    private const DESCRIPTION = '由配置中心统一维护；发布后仅影响新产生的业务事实。';

    public function up(): void
    {
        foreach (self::DEFINITIONS as $definition) {
            DB::table('system_setting_definitions')->updateOrInsert(
                ['setting_key' => $definition['setting_key']],
                [
                    'group_code' => $definition['group_code'],
                    'name' => $definition['name'],
                    'description' => self::DESCRIPTION,
                    'value_type' => $definition['value_type'],
                    'unit' => $definition['unit'],
                    'options' => null,
                    'validation_rules' => json_encode(
                        $definition['validation_rules'],
                        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
                    ),
                    'default_value' => json_encode(
                        $definition['default_value'],
                        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
                    ),
                    'risk_level' => $definition['risk_level'],
                    'enabled' => true,
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }
    }

    public function down(): void
    {
        DB::table('system_setting_definitions')
            ->whereIn('setting_key', array_column(self::DEFINITIONS, 'setting_key'))
            ->delete();
    }
};
