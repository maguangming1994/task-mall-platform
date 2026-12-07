<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('system_setting_definitions')->updateOrInsert(
            ['setting_key' => 'decoration.templates'],
            [
                'group_code' => 'decoration',
                'name' => '装修模板库',
                'description' => '平台预置装修模板的管理端保存内容，供学校和代理套用。',
                'value_type' => 'object',
                'unit' => null,
                'options' => null,
                'validation_rules' => json_encode([
                    'required_keys' => ['schema_version', 'items'],
                    'properties' => [
                        'schema_version' => ['type' => 'integer', 'min' => 1],
                        'items' => ['type' => 'array'],
                    ],
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'default_value' => json_encode([
                    'schema_version' => 1,
                    'items' => [],
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    public function down(): void
    {
        DB::table('system_setting_definitions')->where('setting_key', 'decoration.templates')->delete();
    }
};
