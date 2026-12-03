<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campus_agent_posts', function (Blueprint $table): void {
            $table->json('images')->nullable()->after('content');
            $table->string('moment_status', 24)->nullable()->index()->after('status');
            $table->timestampTz('moment_shared_at')->nullable()->after('moment_status');
            $table->string('moment_sns_id', 191)->nullable()->after('moment_shared_at');
            $table->string('moment_error', 500)->nullable()->after('moment_sns_id');
        });

        Schema::table('robot_moment_configs', function (Blueprint $table): void {
            // 标记为代理发圈使用的平台账号配置。
            $table->boolean('agent_share_default')->default(false)->index()->after('enabled');
        });
    }

    public function down(): void
    {
        Schema::table('robot_moment_configs', function (Blueprint $table): void {
            $table->dropColumn('agent_share_default');
        });

        Schema::table('campus_agent_posts', function (Blueprint $table): void {
            $table->dropColumn(['images', 'moment_status', 'moment_shared_at', 'moment_sns_id', 'moment_error']);
        });
    }
};
