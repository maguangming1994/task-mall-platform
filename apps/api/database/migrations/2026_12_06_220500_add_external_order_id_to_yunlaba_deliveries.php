<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('yunlaba_deliveries', function (Blueprint $table): void {
            // 云喇叭 order.create 要求 order_id 为纯数字字符串，单独存储，避免与业务订单号混用。
            $table->string('external_order_id', 64)->nullable()->after('external_order_no')->index();
        });
    }

    public function down(): void
    {
        Schema::table('yunlaba_deliveries', function (Blueprint $table): void {
            $table->dropColumn('external_order_id');
        });
    }
};
