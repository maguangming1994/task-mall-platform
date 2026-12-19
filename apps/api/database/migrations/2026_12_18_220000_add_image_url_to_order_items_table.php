<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            // 下单时冻结商品封面，商品下架或删除后订单仍能展示交易时的图片。
            $table->string('image_url', 1500)->nullable()->after('image_file_public_id');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn('image_url');
        });
    }
};
