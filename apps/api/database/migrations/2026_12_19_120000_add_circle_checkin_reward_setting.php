<?php

use App\Modules\Settings\Models\SystemSettingDefinition;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $this->configure(true);
    }

    public function down(): void
    {
        $this->configure(false);
    }

    private function configure(bool $enabled): void
    {
        $definition = SystemSettingDefinition::where('setting_key', 'points.source_reward_amounts')->first();
        if (! $definition) {
            return; // 新环境由 SystemSettingDefinitionSeeder 初始化。
        }
        $defaults = $definition->default_value;
        $rules = $definition->validation_rules;
        if ($enabled) {
            $defaults['circle_checkin'] ??= 15;
            $rules['properties']['circle_checkin'] = ['type' => 'integer', 'min' => 0, 'max' => 100000];
        } else {
            unset($defaults['circle_checkin'], $rules['properties']['circle_checkin']);
        }
        $definition->update(['default_value' => $defaults, 'validation_rules' => $rules]);
    }
};
