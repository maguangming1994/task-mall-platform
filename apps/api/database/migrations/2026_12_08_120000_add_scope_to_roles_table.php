<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            // global：平台全局；campus：仅管理员绑定的本校；region：保留给内置省市区经销商。
            $table->string('scope', 16)->default('global')->after('system_role');
        });

        // 迁移即回填内置角色范围，避免等待 Seeder 期间代理角色短暂获得全局权限。
        DB::table('roles')->where('code', 'campus_agent')->update(['scope' => 'campus']);
        DB::table('roles')->where('code', 'region_agent')->update(['scope' => 'region']);
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn('scope');
        });
    }
};
