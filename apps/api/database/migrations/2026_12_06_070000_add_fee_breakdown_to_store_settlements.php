<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            // 门店餐盒费按门店、按单收取一次，落在该门店的第一件商品上，便于结算按门店归集。
            $table->unsignedBigInteger('package_fee_amount')->default(0)->after('packing_fee_amount');
        });

        Schema::table('store_settlements', function (Blueprint $table): void {
            $table->unsignedBigInteger('package_fee_amount')->default(0)->after('refunded_amount');
            $table->unsignedBigInteger('packing_fee_amount')->default(0)->after('package_fee_amount');
            $table->unsignedBigInteger('fee_discount_amount')->default(0)->after('packing_fee_amount');
            $table->unsignedBigInteger('fee_refunded_amount')->default(0)->after('fee_discount_amount');
        });

        Schema::table('store_settlement_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('package_fee_amount')->default(0)->after('refunded_amount');
            $table->unsignedBigInteger('packing_fee_amount')->default(0)->after('package_fee_amount');
            $table->unsignedBigInteger('fee_discount_amount')->default(0)->after('packing_fee_amount');
            $table->unsignedBigInteger('fee_refunded_amount')->default(0)->after('fee_discount_amount');
        });
    }

    public function down(): void
    {
        Schema::table('store_settlement_items', function (Blueprint $table): void {
            $table->dropColumn(['package_fee_amount', 'packing_fee_amount', 'fee_discount_amount', 'fee_refunded_amount']);
        });

        Schema::table('store_settlements', function (Blueprint $table): void {
            $table->dropColumn(['package_fee_amount', 'packing_fee_amount', 'fee_discount_amount', 'fee_refunded_amount']);
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn('package_fee_amount');
        });
    }
};
