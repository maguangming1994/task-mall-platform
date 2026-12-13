<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 口令入圈 + 圈子壳：圈子准入方式、口令、圈主归属，以及成员来源与任务挂圈。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('circles', function (Blueprint $table): void {
            // campus：按校区可见；code：口令准入，不按校区限制
            $table->string('access_mode', 16)->default('campus')->after('campus_id');
            // 一圈一口令：join_code 全局唯一，空表示未开启口令入圈
            $table->string('join_code', 32)->nullable()->unique()->after('access_mode');
            $table->timestamp('code_expires_at')->nullable()->after('join_code');
            $table->unsignedInteger('code_max_uses')->nullable()->after('code_expires_at');
            $table->unsignedInteger('code_used_count')->default(0)->after('code_max_uses');
            $table->foreignId('owner_user_id')->nullable()->after('code_used_count')->constrained('users')->nullOnDelete();

            $table->index(['access_mode', 'is_published']);
        });

        Schema::table('circle_members', function (Blueprint $table): void {
            // 成员来源：browse（浏览加入）/ code（口令）/ invite（后台邀请）
            $table->string('joined_via', 16)->default('browse')->after('role');
            $table->timestamp('last_active_at')->nullable()->after('joined_at');

            $table->index(['circle_id', 'role']);
        });

        Schema::table('tasks', function (Blueprint $table): void {
            // 任务挂圈：为空表示普通校区任务，非空表示只在对应圈子内展示
            $table->foreignId('circle_id')->nullable()->after('campus_id')->constrained('circles')->nullOnDelete();

            $table->index(['circle_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropIndex(['circle_id', 'status']);
            $table->dropConstrainedForeignId('circle_id');
        });

        Schema::table('circle_members', function (Blueprint $table): void {
            $table->dropIndex(['circle_id', 'role']);
            $table->dropColumn(['joined_via', 'last_active_at']);
        });

        Schema::table('circles', function (Blueprint $table): void {
            $table->dropIndex(['access_mode', 'is_published']);
            $table->dropConstrainedForeignId('owner_user_id');
            $table->dropUnique(['join_code']);
            $table->dropColumn(['access_mode', 'join_code', 'code_expires_at', 'code_max_uses', 'code_used_count']);
        });
    }
};
