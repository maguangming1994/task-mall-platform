<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_call_logs', function (Blueprint $table) {
            $table->id();
            $table->string('scene', 40);
            $table->string('provider', 20);
            $table->string('model', 80);
            $table->string('prompt_version', 40)->nullable();
            $table->string('status', 20);
            $table->string('error_code', 40)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('subject_type', 60)->nullable();
            $table->string('subject_id', 60)->nullable();
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('completion_tokens')->default(0);
            $table->unsignedBigInteger('cost_micros')->default(0);
            $table->unsignedInteger('latency_ms')->default(0);
            $table->char('input_hash', 64)->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['scene', 'created_at'], 'ai_call_logs_scene_created');
            $table->index(['status', 'created_at'], 'ai_call_logs_status_created');
            $table->index('input_hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_call_logs');
    }
};
