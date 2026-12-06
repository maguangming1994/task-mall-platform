<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cart_items', function (Blueprint $table): void {
            $table->json('options_snapshot')->nullable()->after('store_sku_id');
            $table->char('options_hash', 64)->default('')->after('options_snapshot');
        });

        Schema::table('cart_items', function (Blueprint $table): void {
            $table->dropUnique(['cart_id', 'store_sku_id', 'purchase_mode']);
        });

        Schema::table('cart_items', function (Blueprint $table): void {
            // 同一门店 SKU 允许按不同属性/加料组合分别保存，同组合继续合并数量
            $table->unique(['cart_id', 'store_sku_id', 'purchase_mode', 'options_hash'], 'cart_items_selection_unique');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->json('options_snapshot')->nullable()->after('specs_snapshot');
            $table->unsignedBigInteger('option_amount')->default(0)->after('unit_cash_amount');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn(['options_snapshot', 'option_amount']);
        });

        Schema::table('cart_items', function (Blueprint $table): void {
            $table->dropUnique('cart_items_selection_unique');
        });

        Schema::table('cart_items', function (Blueprint $table): void {
            $table->unique(['cart_id', 'store_sku_id', 'purchase_mode']);
        });

        Schema::table('cart_items', function (Blueprint $table): void {
            $table->dropColumn(['options_snapshot', 'options_hash']);
        });
    }
};
