<?php

use Database\Seeders\HomeShowcaseSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * 首页与任务大厅线上展示内容（7 个校园互助任务 + 首页装修）。
 *
 * 历史迁移顺序有问题：这份展示数据依赖 circles 表与 tasks.circle_id，
 * 而这两者由 2026_12_13 的圈层迁移创建，本文件时间戳更早会导致空库全量迁移失败。
 * 因此这里保持空实现，实际写入统一交给 2026_12_25_090000_seed_home_showcase_content_after_circles。
 */
return new class extends Migration
{
    public function up(): void
    {
        // 交由圈层相关迁移之后再执行，避免引用尚不存在的 circle_id 列。
    }

    public function down(): void
    {
        // 正式参考内容带固定幂等键，回滚迁移时不删除业务数据。
    }
};
