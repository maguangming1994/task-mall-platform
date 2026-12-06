<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('second_hand_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('shipping_fee')->default(0)->after('price');
        });

        Schema::table('second_hand_orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('shipping_fee')->default(0)->after('price');
            $table->string('logistics_company', 50)->nullable()->after('trade_type');
            $table->string('tracking_no', 100)->nullable()->after('logistics_company');
        });
    }

    public function down(): void
    {
        Schema::table('second_hand_orders', function (Blueprint $table): void {
            $table->dropColumn(['shipping_fee', 'logistics_company', 'tracking_no']);
        });

        Schema::table('second_hand_items', function (Blueprint $table): void {
            $table->dropColumn('shipping_fee');
        });
    }
};
