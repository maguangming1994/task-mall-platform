<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 成员治理：圈主与管理员可对本圈成员禁言，到期自动恢复发言权限。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('circle_members', function (Blueprint $table): void {
            // 为空表示未禁言；到期后按时间判断自动失效，无需定时任务解除
            $table->timestamp('muted_until')->nullable()->after('announcement_read_at');
            $table->string('mute_reason', 120)->nullable()->after('muted_until');
        });
    }

    public function down(): void
    {
        Schema::table('circle_members', function (Blueprint $table): void {
            $table->dropColumn(['muted_until', 'mute_reason']);
        });
    }
};
