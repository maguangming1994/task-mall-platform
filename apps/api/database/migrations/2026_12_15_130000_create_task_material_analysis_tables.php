<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 素材包分析任务：发布人一次性给一批图（上传 / ZIP / 网盘链接），先入库再去重、AI 分类。
        Schema::create('task_material_analysis_jobs', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('name', 120);
            // upload（逐张上传）/ zip（压缩包）/ netdisk（网盘分享链接）
            $table->string('source_type', 16);
            $table->string('source_url', 500)->nullable();
            $table->string('extract_code', 20)->nullable();
            $table->string('status', 24)->default('ready')->index();
            $table->unsignedInteger('total_images')->default(0);
            $table->unsignedInteger('analyzed_images')->default(0);
            $table->string('error_message', 500)->nullable();
            $table->string('release_policy', 24)->default('usage_based');
            $table->foreignId('task_material_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by_admin_id')->constrained('admin_users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('task_material_analysis_images', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('task_material_analysis_job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_asset_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->string('original_name', 255);
            $table->char('sha256', 64);
            $table->char('phash', 16)->nullable();
            $table->string('label', 40)->nullable();
            $table->decimal('confidence', 4, 2)->nullable();
            $table->string('reason', 200)->nullable();
            // pending 待分类 / classified 已分类 / ignored 人工忽略 / duplicate 重复图
            $table->string('status', 16)->default('pending')->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['task_material_analysis_job_id', 'sha256'], 'material_analysis_job_sha_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_material_analysis_images');
        Schema::dropIfExists('task_material_analysis_jobs');
    }
};
