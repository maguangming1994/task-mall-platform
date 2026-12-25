<?php

use Database\Seeders\HomeShowcaseSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * 首页与任务大厅展示内容的实际写入点。
 *
 * 原 2026_10_04_030000 迁移依赖 circles 表与 tasks.circle_id（2026_12_13 才创建），
 * 空库全量迁移会因列不存在失败；这里把写入延后到全部结构迁移之后，内容与幂等键保持不变。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        app(HomeShowcaseSeeder::class)->run();
    }

    public function down(): void
    {
        // 正式参考内容带固定幂等键，回滚迁移时不删除业务数据。
    }
};
