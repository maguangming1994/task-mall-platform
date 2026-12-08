<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * 撤回蓝狐装修自动上线：删除装修页面与底部导航的已发布版本，恢复系统默认。
 *
 * 仅移除“自动套用”的发布记录，模板与组件仍保留在装修模板库中，运营可随时手动套用。
 */
return new class extends Migration
{
    private const SETTING_KEYS = ['decoration.pages', 'navigation.bottom_tabs'];

    public function up(): void
    {
        foreach (self::SETTING_KEYS as $settingKey) {
            $definitionId = DB::table('system_setting_definitions')
                ->where('setting_key', $settingKey)
                ->value('id');
            if ($definitionId === null) {
                continue;
            }

            DB::table('system_setting_drafts')
                ->where('setting_definition_id', $definitionId)
                ->delete();
            DB::table('system_setting_versions')
                ->where('setting_definition_id', $definitionId)
                ->update(['source_version_id' => null]);
            DB::table('system_setting_versions')
                ->where('setting_definition_id', $definitionId)
                ->delete();

            Cache::forget('system-setting:active:'.$settingKey);
            Cache::forget('system-setting:last-good:'.$settingKey);
        }
    }

    public function down(): void
    {
        // 撤回后不自动恢复蓝狐装修。
    }
};
