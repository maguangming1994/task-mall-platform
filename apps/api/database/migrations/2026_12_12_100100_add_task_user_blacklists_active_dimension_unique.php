<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 同一用户同一维度只允许存在一条生效（status=active 且未撤销）的任务黑名单记录。
     *
     * status 是状态位，直接对 (user_id, status) 建唯一键会连历史 revoked 记录一起锁死。
     * 因此新增可空辅助列 active_dimension：生效记录写维度值（task），其余写 NULL，
     * 唯一键落在 (user_id, active_dimension) 上。MySQL 与 SQLite 的唯一索引都允许多个 NULL。
     */
    public function up(): void
    {
        Schema::table('task_user_blacklists', function (Blueprint $table) {
            $table->string('active_dimension', 16)->nullable()->after('status');
        });

        // 建唯一键前先清理存量重复：同一用户保留最新一条生效记录，其余按已撤销收口。
        $duplicates = DB::table('task_user_blacklists')
            ->select('user_id', DB::raw('MAX(id) as keep_id'))
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $duplicate) {
            DB::table('task_user_blacklists')
                ->where('user_id', $duplicate->user_id)
                ->where('id', '<>', $duplicate->keep_id)
                ->where('status', 'active')
                ->whereNull('revoked_at')
                ->update([
                    'status' => 'revoked',
                    'revoked_reason' => '迁移清理：同一用户存在重复生效的黑名单记录。',
                    'revoked_at' => now(),
                    'updated_at' => now(),
                ]);
        }

        DB::table('task_user_blacklists')
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->update(['active_dimension' => 'task']);

        Schema::table('task_user_blacklists', function (Blueprint $table) {
            $table->unique(['user_id', 'active_dimension'], 'task_user_blacklists_user_active_dimension_unique');
        });
    }

    public function down(): void
    {
        Schema::table('task_user_blacklists', function (Blueprint $table) {
            $table->dropUnique('task_user_blacklists_user_active_dimension_unique');
        });

        Schema::table('task_user_blacklists', function (Blueprint $table) {
            $table->dropColumn('active_dimension');
        });
    }
};
