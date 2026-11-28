<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lottery_prizes', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('name');
            // points | coupon | physical | none（用 string 而非 enum 以兼容 SQLite/MySQL）
            $table->string('prize_type', 20);
            $table->unsignedInteger('points_amount')->nullable();
            $table->foreignId('coupon_template_id')->nullable()->constrained()->nullOnDelete();
            $table->string('image')->nullable();
            $table->string('icon')->nullable();
            $table->unsignedInteger('weight')->default(1);
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_enabled')->default(true);
            // null 表示不限库存；> 0 表示剩余库存，扣减后为 0 时不参与抽取
            $table->integer('stock')->nullable();
            $table->timestampsTz();

            $table->index(['is_enabled', 'sort']);
        });

        Schema::create('lottery_activity_configs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('daily_free_times')->default(3);
            $table->unsignedInteger('point_cost_per_spin')->default(20);
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->text('rule_text')->nullable();
            $table->timestampsTz();
        });

        // 单例活动配置：固定 id=1，部署即存在，避免首启时无配置
        DB::table('lottery_activity_configs')->insert([
            'id' => 1,
            'daily_free_times' => 3,
            'point_cost_per_spin' => 20,
            'starts_at' => null,
            'ends_at' => null,
            'rule_text' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('lottery_records', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('prize_id')->nullable()->constrained('lottery_prizes')->nullOnDelete();
            // 奖项快照（名称/类型/面值），避免奖项后续修改影响历史记录
            $table->json('prize_snapshot');
            $table->string('prize_type', 20);
            // free | points
            $table->string('cost_type', 10)->default('free');
            $table->unsignedInteger('cost_points')->default(0);
            // issued | pending_address | pending_shipment | shipped | completed | failed
            $table->string('status', 20)->default('issued');
            $table->string('reward_event_key', 160)->unique();
            $table->json('shipping_address')->nullable();
            $table->string('logistics_company')->nullable();
            $table->string('tracking_no')->nullable();
            $table->timestampTz('shipped_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'created_at']);
            $table->index(['status']);
            $table->index(['prize_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lottery_records');
        Schema::dropIfExists('lottery_activity_configs');
        Schema::dropIfExists('lottery_prizes');
    }
};
