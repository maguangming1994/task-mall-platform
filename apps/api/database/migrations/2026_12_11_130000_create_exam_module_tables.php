<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 试题库：单选 / 判断 / 填空
        Schema::create('exam_questions', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('type', 16)->comment('single/judge/fill');
            $table->text('stem');
            $table->json('options')->nullable();
            $table->json('answer');
            $table->text('analysis')->nullable();
            $table->string('category', 60)->nullable();
            $table->string('status', 16)->default('active')->index();
            $table->char('content_hash', 64)->unique();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
            $table->index(['type', 'status']);
        });

        // 导入批次记录
        Schema::create('exam_import_batches', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('original_filename', 255);
            $table->string('source_format', 16)->default('xlsx');
            $table->unsignedInteger('row_count')->default(0);
            $table->unsignedInteger('valid_count')->default(0);
            $table->unsignedInteger('invalid_count')->default(0);
            $table->unsignedInteger('duplicate_count')->default(0);
            $table->json('errors')->nullable();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });

        // 试卷
        Schema::create('exam_papers', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('title', 120);
            $table->string('description', 500)->nullable();
            $table->unsignedInteger('pass_score')->default(60)->comment('百分制及格分');
            $table->unsignedInteger('max_attempts')->default(3);
            $table->unsignedInteger('duration_minutes')->default(30);
            $table->unsignedInteger('total_score')->default(0);
            $table->string('status', 16)->default('draft')->index()->comment('draft/published/archived');
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });

        // 组卷
        Schema::create('exam_paper_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paper_id')->constrained('exam_papers')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('exam_questions')->cascadeOnDelete();
            $table->unsignedInteger('score')->default(5);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['paper_id', 'question_id']);
            $table->index(['paper_id', 'sort_order']);
        });

        // 考核规则：按任务分类绑定试卷与学习资料
        Schema::create('exam_requirements', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('category', 32)->index();
            $table->foreignId('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 120);
            $table->string('description', 500)->nullable();
            $table->foreignId('paper_id')->constrained('exam_papers')->cascadeOnDelete();
            // 兼容任务分类接单门槛：可绑定一个课程包作为学习资料。
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->string('material_mode', 16)->default('course')->comment('course/custom/mixed');
            $table->boolean('require_materials')->default(true);
            $table->unsignedInteger('validity_days')->nullable();
            $table->string('status', 16)->default('draft')->index()->comment('draft/published/disabled');
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'category']);
        });

        // 学习资料：课程课时快照或后台图文
        Schema::create('exam_materials', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('requirement_id')->constrained('exam_requirements')->cascadeOnDelete();
            $table->string('type', 16)->default('article')->comment('course_lesson/article');
            $table->unsignedBigInteger('course_lesson_id')->nullable();
            $table->string('title', 160);
            $table->longText('content')->nullable();
            $table->string('media_url', 500)->nullable();
            $table->string('cover_url', 500)->nullable();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['requirement_id', 'sort_order']);
        });

        // 学习进度（视频进度 / 图文浏览进度）
        Schema::create('exam_material_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_id')->constrained('exam_materials')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('position_seconds')->default(0);
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->unsignedInteger('scroll_percent')->default(0);
            $table->unsignedInteger('dwell_seconds')->default(0);
            $table->timestampTz('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['material_id', 'user_id']);
            $table->index(['user_id', 'completed_at']);
        });

        // 答卷
        Schema::create('exam_attempts', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('paper_id')->constrained('exam_papers')->cascadeOnDelete();
            $table->foreignId('requirement_id')->nullable()->constrained('exam_requirements')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 16)->default('in_progress')->index()->comment('in_progress/passed/failed/expired');
            $table->unsignedInteger('score')->default(0);
            $table->unsignedInteger('earned_points')->default(0);
            $table->unsignedInteger('total_points')->default(0);
            $table->json('answers')->nullable();
            $table->json('detail')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'paper_id']);
            $table->index(['user_id', 'status']);
        });

        // 考核资格
        Schema::create('exam_qualifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('requirement_id')->constrained('exam_requirements')->cascadeOnDelete();
            $table->foreignId('paper_id')->constrained('exam_papers')->cascadeOnDelete();
            $table->foreignId('attempt_id')->nullable()->constrained('exam_attempts')->nullOnDelete();
            $table->unsignedInteger('score')->default(0);
            $table->string('status', 16)->default('valid')->index()->comment('valid/expired/revoked');
            $table->timestampTz('passed_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'requirement_id']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_qualifications');
        Schema::dropIfExists('exam_attempts');
        Schema::dropIfExists('exam_material_progress');
        Schema::dropIfExists('exam_materials');
        Schema::dropIfExists('exam_requirements');
        Schema::dropIfExists('exam_paper_questions');
        Schema::dropIfExists('exam_papers');
        Schema::dropIfExists('exam_import_batches');
        Schema::dropIfExists('exam_questions');
    }
};
