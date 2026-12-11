<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->string('access_type', 16)->default('free')->after('sale_type')->comment('free/paid/permission');
            $table->json('access_rules')->nullable()->after('access_type')->comment('权限课程准入规则');
            $table->index(['access_type', 'status']);
        });

        // 历史数据回填：积分/现金课程归入收费课程，其余为免费课程。
        DB::table('courses')
            ->whereIn('sale_type', ['points', 'cash'])
            ->update(['access_type' => 'paid']);
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropIndex(['access_type', 'status']);
            $table->dropColumn(['access_type', 'access_rules']);
        });
    }
};
