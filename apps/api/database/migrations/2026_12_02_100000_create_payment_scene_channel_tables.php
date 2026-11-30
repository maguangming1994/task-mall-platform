<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_scene_channels', function (Blueprint $table) {
            $table->id();
            $table->string('scene', 32);
            $table->string('channel', 24);
            $table->boolean('enabled')->default(true);
            $table->boolean('is_default')->default(false);
            $table->integer('sort_order')->default(0);
            $table->string('label', 40)->nullable();
            $table->string('subtitle', 120)->nullable();
            $table->string('unavailable_reason', 120)->nullable();
            $table->timestamps();
            $table->unique(['scene', 'channel']);
        });

        Schema::create('payment_cashier_settings', function (Blueprint $table) {
            $table->id();
            $table->string('brand_name', 40)->default('任务商城');
            $table->string('payment_description', 120)->default('请选择支付方式并完成付款');
            $table->string('footer_tip', 120)->default('支付结果以订单状态为准');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_scene_channels');
        Schema::dropIfExists('payment_cashier_settings');
    }
};
