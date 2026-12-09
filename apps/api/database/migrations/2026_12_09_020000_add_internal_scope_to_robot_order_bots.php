<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('robot_order_bots', function (Blueprint $table): void {
            // 本系统门店范围：{store_ids: [本系统门店ID]}，为空表示接收所选学校的全部门店订单
            $table->json('internal_scope')->nullable()->after('external_scope');
        });
    }

    public function down(): void
    {
        Schema::table('robot_order_bots', function (Blueprint $table): void {
            $table->dropColumn('internal_scope');
        });
    }
};
