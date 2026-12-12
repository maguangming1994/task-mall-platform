<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('talent_publish_deposit_exempt')->default(false)->after('can_publish_talent_tasks');
        });

        $adminIds = DB::table('tasks')
            ->where('creation_channel', 'user_frontend')
            ->where('status', 'draft')
            ->groupBy('created_by_admin_id')
            ->havingRaw('COUNT(*) > 2')
            ->pluck('created_by_admin_id');
        $now = now();
        foreach ($adminIds as $adminId) {
            $ids = DB::table('tasks')
                ->where('created_by_admin_id', $adminId)
                ->where('creation_channel', 'user_frontend')
                ->where('status', 'draft')
                ->orderByDesc('id')
                ->get(['id'])
                ->slice(2)
                ->pluck('id');
            if ($ids->isNotEmpty()) {
                DB::table('tasks')->whereIn('id', $ids)->update([
                    'status' => 'archived',
                    'closed_at' => $now,
                    'lock_version' => DB::raw('lock_version + 1'),
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('talent_publish_deposit_exempt');
        });
    }
};
