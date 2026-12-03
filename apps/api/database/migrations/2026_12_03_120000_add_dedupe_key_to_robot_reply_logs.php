<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('robot_reply_logs', function (Blueprint $table): void {
            $table->string('device_id', 191)->nullable()->after('account_wxid');
            // 幂等指纹：account_wxid + msg_id，msg_id 为空时使用账号/设备/会话/内容指纹。
            $table->string('dedupe_key', 64)->nullable()->after('msg_id');
        });

        // 历史数据先去重：同账号同 msg_id 只保留最早一条；空 msg_id 的历史日志保持 dedupe_key=null，避免误删。
        $seen = [];
        DB::table('robot_reply_logs')
            ->whereNotNull('msg_id')
            ->where('msg_id', '<>', '')
            ->orderBy('id')
            ->chunkById(500, function ($rows) use (&$seen): void {
                foreach ($rows as $row) {
                    $key = hash('sha256', 'msg|'.$row->account_wxid.'|'.$row->msg_id);
                    if (isset($seen[$key])) {
                        DB::table('robot_reply_logs')->where('id', $row->id)->delete();

                        continue;
                    }
                    $seen[$key] = true;
                    DB::table('robot_reply_logs')->where('id', $row->id)->update(['dedupe_key' => $key]);
                }
            });

        Schema::table('robot_reply_logs', function (Blueprint $table): void {
            $table->unique('dedupe_key', 'robot_reply_logs_dedupe_key_unique');
        });
    }

    public function down(): void
    {
        Schema::table('robot_reply_logs', function (Blueprint $table): void {
            $table->dropUnique('robot_reply_logs_dedupe_key_unique');
            $table->dropColumn(['dedupe_key', 'device_id']);
        });
    }
};
