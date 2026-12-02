<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('robot_order_bots', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            $table->boolean('enabled')->default(false);
            // 按学校路由：为空表示接收全部学校的订单
            $table->unsignedBigInteger('campus_id')->nullable();
            // internal：本系统订单（支付成功实时推送）；external：外部系统数据库轮询
            $table->string('source_type', 16)->default('internal');
            $table->json('robot_targets');
            $table->json('template_config');
            // 外部库连接（整体加密存储，含 driver/host/port/database/username/password）
            $table->text('external_connection')->nullable();
            $table->text('external_query')->nullable();
            $table->string('external_table', 191)->nullable();
            // 增量同步（按 id 游标）或全量同步（首轮从 0 扫描，跑完自动转增量）
            $table->string('sync_mode', 16)->default('incremental');
            $table->unsignedInteger('sync_interval_seconds')->default(60);
            $table->unsignedBigInteger('last_order_id')->default(0);
            $table->unsignedBigInteger('dispatched_total')->default(0);
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->unsignedBigInteger('created_by_admin_id')->nullable();
            $table->unsignedBigInteger('updated_by_admin_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['enabled', 'campus_id']);
            $table->index(['enabled', 'source_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('robot_order_bots');
    }
};
