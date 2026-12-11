<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_public_data_evidences', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('task_submission_id')->unique()->constrained()->restrictOnDelete();
            $table->text('original_url');
            $table->text('normalized_url')->nullable();
            $table->char('note_id', 24)->nullable()->index();
            $table->char('screenshot_file_id', 26);
            $table->json('threshold_snapshot');
            $table->string('link_status', 24)->default('pending');
            $table->json('link_metrics')->nullable();
            $table->json('link_raw_metrics')->nullable();
            $table->string('link_error', 500)->nullable();
            $table->timestampTz('link_started_at')->nullable();
            $table->timestampTz('link_finished_at')->nullable();
            $table->string('ocr_status', 24)->default('pending');
            $table->json('ocr_metrics')->nullable();
            $table->json('ocr_raw_metrics')->nullable();
            $table->string('ocr_error', 500)->nullable();
            $table->longText('ocr_text')->nullable();
            $table->timestampTz('ocr_started_at')->nullable();
            $table->timestampTz('ocr_finished_at')->nullable();
            $table->string('source_state', 24)->default('pending');
            $table->json('comparisons')->nullable();
            $table->unsignedInteger('warning_count')->default(0);
            $table->timestampTz('compared_at')->nullable();
            $table->timestamps();
            $table->index(['link_status', 'ocr_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_public_data_evidences');
    }
};
