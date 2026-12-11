<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('task_public_data_evidences', function (Blueprint $table) {
            $table->string('collector_agent_id', 64)->nullable()->after('link_error');
            $table->string('link_lease_token', 64)->nullable()->after('collector_agent_id');
            $table->timestampTz('link_leased_until')->nullable()->after('link_lease_token');
            $table->unsignedInteger('link_attempts')->default(0)->after('link_leased_until');
            $table->index(['link_status', 'link_leased_until'], 'task_public_data_agent_lease_idx');
        });

        Schema::create('task_public_data_collector_settings', function (Blueprint $table) {
            $table->id();
            $table->string('collector_mode', 24)->default('server');
            $table->foreignId('updated_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('task_public_data_collector_settings')->insert([
            'collector_mode' => 'server',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('task_public_data_collector_settings');
        Schema::table('task_public_data_evidences', function (Blueprint $table) {
            $table->dropIndex('task_public_data_agent_lease_idx');
            $table->dropColumn(['collector_agent_id', 'link_lease_token', 'link_leased_until', 'link_attempts']);
        });
    }
};
