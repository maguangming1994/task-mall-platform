<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 课程类目（两级）
        Schema::create('course_categories', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('parent_id')->nullable()->constrained('course_categories')->nullOnDelete();
            $table->string('name', 40);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('status', 16)->default('active')->index();
            $table->timestamps();
        });

        // 课程主表
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('tutor_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('course_categories')->nullOnDelete();
            $table->string('type', 16)->default('video')->comment('video/column');
            $table->string('title', 120);
            $table->string('subtitle', 200)->nullable();
            $table->string('cover', 500)->nullable();
            $table->text('intro')->nullable();
            $table->string('sale_type', 16)->default('free')->comment('free/points/cash');
            $table->unsignedInteger('price_cents')->default(0);
            $table->unsignedInteger('original_price_cents')->default(0);
            $table->unsignedInteger('points_price')->default(0);
            $table->string('visible_scope', 16)->default('campus')->comment('campus/all');
            $table->string('status', 24)->default('draft')->comment('draft/pending/published/rejected/suspended/archived');
            $table->string('reject_reason', 255)->nullable();
            $table->decimal('rating', 3, 2)->default(5);
            $table->unsignedInteger('student_count')->default(0);
            $table->unsignedInteger('lesson_count')->default(0);
            $table->timestampTz('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['campus_id', 'status']);
            $table->index(['status', 'type']);
            $table->index(['tutor_id', 'status']);
            $table->index(['visible_scope', 'status']);
        });

        // 章节
        Schema::create('course_chapters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->string('title', 120);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['course_id', 'sort_order']);
        });

        // 课时
        Schema::create('course_lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chapter_id')->constrained('course_chapters')->cascadeOnDelete();
            $table->string('type', 16)->default('video')->comment('video/article/quiz');
            $table->string('title', 120);
            $table->string('media_url', 500)->nullable();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->longText('content')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_trial')->default(false);
            $table->timestamps();
            $table->index(['chapter_id', 'sort_order']);
        });

        // 随堂测验
        Schema::create('course_quizzes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_id')->unique()->constrained('course_lessons')->cascadeOnDelete();
            $table->unsignedInteger('pass_score')->default(60);
            $table->unsignedInteger('max_attempts')->default(3);
            $table->json('questions');
            $table->timestamps();
        });

        // 报名（同时作为支付凭证）
        Schema::create('course_enrollments', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('source', 16)->default('free')->comment('free/points/cash');
            $table->string('status', 24)->default('pending_payment')->comment('pending_payment/active/learning/completed/cancelled');
            $table->unsignedInteger('price_cents')->default(0);
            $table->unsignedInteger('paid_amount_cents')->default(0);
            $table->string('payment_method', 16)->nullable();
            $table->unsignedInteger('progress')->default(0);
            $table->string('idempotency_key_hash', 64)->nullable()->unique();
            $table->timestampTz('paid_at')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index(['course_id', 'status']);
            $table->index(['campus_id', 'status']);
        });

        // 答题记录（依赖报名表）
        Schema::create('course_quiz_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained('course_quizzes')->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained('course_enrollments')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('score')->default(0);
            $table->string('status', 16)->default('failed')->comment('passed/failed');
            $table->json('answers');
            $table->timestampTz('submitted_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'quiz_id']);
        });

        // 学习进度
        Schema::create('course_lesson_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained('course_enrollments')->cascadeOnDelete();
            $table->foreignId('lesson_id')->constrained('course_lessons')->cascadeOnDelete();
            $table->unsignedInteger('position_seconds')->default(0);
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->timestampTz('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['enrollment_id', 'lesson_id']);
        });

        // 导师 / 班主任认证申请
        Schema::create('course_role_applications', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 20)->comment('tutor/class_teacher');
            $table->foreignId('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('real_name', 40);
            $table->string('identity_type', 24);
            $table->json('materials');
            $table->string('intro', 500)->nullable();
            $table->string('status', 16)->default('pending')->comment('pending/approved/rejected');
            $table->foreignId('reviewer_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('review_remark', 255)->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'role', 'status']);
            $table->index(['role', 'status']);
        });

        // 导师档案
        Schema::create('course_tutor_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 60)->nullable();
            $table->string('bio', 500)->nullable();
            $table->json('tags')->nullable();
            $table->decimal('rating', 3, 2)->default(5);
            $table->unsignedInteger('course_count')->default(0);
            $table->unsignedInteger('student_count')->default(0);
            $table->string('status', 16)->default('active');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_tutor_profiles');
        Schema::dropIfExists('course_role_applications');
        Schema::dropIfExists('course_lesson_progress');
        Schema::dropIfExists('course_quiz_attempts');
        Schema::dropIfExists('course_enrollments');
        Schema::dropIfExists('course_quizzes');
        Schema::dropIfExists('course_lessons');
        Schema::dropIfExists('course_chapters');
        Schema::dropIfExists('courses');
        Schema::dropIfExists('course_categories');
    }
};
