<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 修正 talent_profiles.level_code 的列默认值并回填历史 NULL。
 *
 * 背景：建表迁移声明了 default('L1')，但部分环境的实际列默认值仍为 NULL，
 * 导致审核通过 / 历史导入创建主档时若不显式赋值就会落库为 NULL，
 * 进而使任务大厅 min_level 门槛（levelAtLeast）判定失败，新达人无法领取 L1 任务。
 * 这里取当前启用的最低等级作为默认值并回填，同时将列设为 NOT NULL，
 * 确保后续所有创建路径（含不显式赋值的导入）都能得到有效等级。
 */
return new class extends Migration
{
    public function up(): void
    {
        $lowest = DB::table('talent_levels')
            ->where('enabled', true)
            ->orderBy('min_growth_score')
            ->orderBy('sort')
            ->value('code');
        $lowest = is_string($lowest) && $lowest !== '' ? $lowest : 'L1';
        $quoted = DB::connection()->getPdo()->quote($lowest);

        // 回填历史 NULL：Postgres 线上库列默认值缺失导致落库为 NULL；
        // SQLite 测试库原迁移已正确声明 default('L1')，此句无副作用。
        DB::table('talent_profiles')->whereNull('level_code')->update(['level_code' => $lowest]);

        // SQLite 不支持 ALTER COLUMN ... SET DEFAULT / SET NOT NULL 语法，
        // 且其原迁移已正确建列，故仅在 Postgres 上修正列定义。
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE talent_profiles ALTER COLUMN level_code SET DEFAULT {$quoted}");
            DB::statement('ALTER TABLE talent_profiles ALTER COLUMN level_code SET NOT NULL');
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE talent_profiles ALTER COLUMN level_code DROP DEFAULT');
            DB::statement('ALTER TABLE talent_profiles ALTER COLUMN level_code DROP NOT NULL');
        }
    }
};
