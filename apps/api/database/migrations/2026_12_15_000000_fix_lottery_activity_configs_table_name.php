<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 修正抽奖活动配置表名：早期迁移把表建成了单数 lottery_activity_config，
 * 而代码统一按复数 lottery_activity_configs 查询，导致 “relation does not exist”。
 * 兼容两种历史状态：存在单数表则改名（保留数据），否则直接建表。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('lottery_activity_configs')) {
            return;
        }

        if (Schema::hasTable('lottery_activity_config')) {
            Schema::rename('lottery_activity_config', 'lottery_activity_configs');

            return;
        }

        Schema::create('lottery_activity_configs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('daily_free_times')->default(1);
            $table->unsignedInteger('point_cost_per_spin')->default(50);
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->text('rule_text')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        // 表名修正不做回滚，避免把数据退回到错误表名。
    }
};
