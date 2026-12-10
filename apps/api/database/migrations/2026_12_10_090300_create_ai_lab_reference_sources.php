<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_lab_reference_sources', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('scope_type', 10);
            $table->unsignedBigInteger('scope_id');
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('platform', 16)->default('upload');
            $table->string('source_url', 500)->nullable();
            $table->string('platform_video_id', 64)->nullable();
            $table->string('title', 255)->nullable();
            $table->string('author_name', 128)->nullable();
            $table->string('cover_url', 500)->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->json('metadata_json')->nullable();
            $table->string('media_status', 24)->default('requires_upload');
            $table->string('storage_disk', 20)->nullable();
            $table->string('storage_path', 500)->nullable();
            $table->string('mime_type', 40)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->timestamp('rights_confirmed_at')->nullable();
            $table->string('fetch_status', 16)->default('pending');
            $table->string('error_code', 40)->nullable();
            $table->string('error_message', 255)->nullable();
            $table->timestamps();

            $table->index(['scope_type', 'scope_id', 'created_at'], 'ai_lab_reference_sources_scope_index');
            $table->index(['platform', 'platform_video_id'], 'ai_lab_reference_sources_platform_video_index');
            $table->index(['fetch_status', 'created_at'], 'ai_lab_reference_sources_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_lab_reference_sources');
    }
};
