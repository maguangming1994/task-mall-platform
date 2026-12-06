<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 餐盒费：门店维度、按单收取一次；沿用旧门店打包费字段的历史配置。
        Schema::table('stores', function (Blueprint $table): void {
            $table->unsignedBigInteger('package_fee_amount')->default(0)->after('min_order_amount');
        });
        DB::table('stores')->update(['package_fee_amount' => DB::raw('packaging_fee_amount')]);
        Schema::table('stores', function (Blueprint $table): void {
            $table->dropColumn('packaging_fee_amount');
        });

        Schema::table('order_batches', function (Blueprint $table): void {
            $table->unsignedBigInteger('package_fee_amount')->default(0)->after('items_points');
            $table->unsignedBigInteger('packing_fee_amount')->default(0)->after('package_fee_amount');
            $table->unsignedBigInteger('fee_discount_amount')->default(0)->after('cash_discount_amount');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('package_fee_amount')->default(0)->after('items_points');
            $table->unsignedBigInteger('packing_fee_amount')->default(0)->after('package_fee_amount');
            $table->unsignedBigInteger('fee_discount_amount')->default(0)->after('cash_discount_amount');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('packing_fee_amount')->default(0)->after('option_amount');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn('packing_fee_amount');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn(['package_fee_amount', 'packing_fee_amount', 'fee_discount_amount']);
        });

        Schema::table('order_batches', function (Blueprint $table): void {
            $table->dropColumn(['package_fee_amount', 'packing_fee_amount', 'fee_discount_amount']);
        });

        Schema::table('stores', function (Blueprint $table): void {
            $table->unsignedBigInteger('packaging_fee_amount')->default(0)->after('min_order_amount');
        });
        DB::table('stores')->update(['packaging_fee_amount' => DB::raw('package_fee_amount')]);
        Schema::table('stores', function (Blueprint $table): void {
            $table->dropColumn('package_fee_amount');
        });
    }
};
