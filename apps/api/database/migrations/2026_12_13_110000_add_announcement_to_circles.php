<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 圈子首页公告：圈主/管理员可在后台维护，展示在圈首页顶部。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('circles', function (Blueprint $table): void {
            $table->string('announcement', 500)->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('circles', function (Blueprint $table): void {
            $table->dropColumn('announcement');
        });
    }
};
