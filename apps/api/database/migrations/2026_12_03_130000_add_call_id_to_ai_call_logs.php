<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_call_logs', function (Blueprint $table): void {
            // 同一逻辑调用的多次 provider 尝试共用 call_id，配额按 call_id 去重统计。
            $table->char('call_id', 26)->nullable()->after('scene')->index();
        });

        // 存量行补独立 call_id，保证历史数据也能参与去重统计。
        DB::table('ai_call_logs')->select('id')->whereNull('call_id')->chunkById(1000, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('ai_call_logs')->where('id', $row->id)->update(['call_id' => (string) Str::ulid()]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('ai_call_logs', function (Blueprint $table): void {
            $table->dropIndex(['call_id']);
            $table->dropColumn('call_id');
        });
    }
};
