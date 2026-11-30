<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_media_storages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admin_user_id')->unique()->constrained('admin_users')->cascadeOnDelete();
            $table->string('provider', 32)->default('tencent_cos');
            $table->boolean('enabled')->default(false)->index();
            $table->string('endpoint', 500)->nullable();
            $table->string('region', 80)->nullable();
            $table->string('bucket', 120)->nullable();
            $table->string('private_bucket', 120)->nullable();
            $table->string('public_base_url', 500)->nullable();
            $table->text('access_key')->nullable();
            $table->text('secret_key')->nullable();
            $table->timestampTz('last_tested_at')->nullable();
            $table->string('last_test_status', 24)->nullable();
            $table->string('last_test_message', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_media_storages');
    }
};
