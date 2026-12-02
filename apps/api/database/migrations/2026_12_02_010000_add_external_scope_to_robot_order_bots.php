<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('robot_order_bots', function (Blueprint $table): void {
            // 外部库店铺范围：{uniacid, agent_id, store_id}，为空表示不限店铺
            $table->json('external_scope')->nullable()->after('external_table');
        });
    }

    public function down(): void
    {
        Schema::table('robot_order_bots', function (Blueprint $table): void {
            $table->dropColumn('external_scope');
        });
    }
};
