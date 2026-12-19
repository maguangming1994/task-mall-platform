<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 卡密待补货：支付成功但池内无货时置位，补货后自动发放，超时由系统退款。
        Schema::table('orders', function (Blueprint $table): void {
            $table->timestampTz('card_key_stockout_at')->nullable()->index();
        });

        // 订单项卡密快照：卡密类订单项不预占、不扣减常规库存。
        Schema::table('order_items', function (Blueprint $table): void {
            $table->boolean('is_card_key')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn('is_card_key');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex(['card_key_stockout_at']);
            $table->dropColumn('card_key_stockout_at');
        });
    }
};
