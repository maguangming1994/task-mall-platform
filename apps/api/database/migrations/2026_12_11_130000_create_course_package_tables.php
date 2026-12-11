<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 课程包：多门已发布课程打包售卖
        Schema::create('course_packages', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('course_categories')->nullOnDelete();
            $table->string('title', 120);
            $table->string('subtitle', 200)->nullable();
            $table->string('cover', 500)->nullable();
            $table->text('intro')->nullable();
            $table->string('access_type', 16)->default('free')->comment('free/paid/permission');
            $table->json('access_rules')->nullable();
            $table->string('sale_type', 16)->default('free')->comment('free/points/cash');
            $table->unsignedInteger('price_cents')->default(0);
            $table->unsignedInteger('original_price_cents')->default(0);
            $table->unsignedInteger('points_price')->default(0);
            $table->string('visible_scope', 16)->default('campus')->comment('campus/all');
            $table->string('status', 24)->default('draft')->comment('draft/published/suspended');
            $table->unsignedInteger('course_count')->default(0);
            $table->unsignedInteger('student_count')->default(0);
            $table->timestampTz('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['campus_id', 'status']);
            $table->index(['status', 'access_type']);
            $table->index(['visible_scope', 'status']);
        });

        // 课程包内课程
        Schema::create('course_package_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('course_packages')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['package_id', 'course_id']);
            $table->index(['package_id', 'sort_order']);
        });

        // 课程包报名（同时作为支付凭证）
        Schema::create('course_package_enrollments', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('package_id')->constrained('course_packages')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('source', 16)->default('free')->comment('free/points/cash/permission');
            $table->string('status', 24)->default('pending_payment')->comment('pending_payment/active/cancelled');
            $table->unsignedInteger('price_cents')->default(0);
            $table->unsignedInteger('paid_amount_cents')->default(0);
            $table->string('payment_method', 16)->nullable();
            $table->string('idempotency_key_hash', 64)->nullable()->unique();
            $table->timestampTz('paid_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index(['package_id', 'status']);
            $table->index(['campus_id', 'status']);
        });

        // 包报名解锁的单课报名：记录来源包报名，便于取消时级联
        Schema::table('course_enrollments', function (Blueprint $table) {
            $table->foreignId('package_enrollment_id')
                ->nullable()
                ->after('course_id')
                ->constrained('course_package_enrollments')
                ->nullOnDelete();
            $table->index('package_enrollment_id');
        });
    }

    public function down(): void
    {
        Schema::table('course_enrollments', function (Blueprint $table) {
            $table->dropForeign(['package_enrollment_id']);
            $table->dropIndex(['package_enrollment_id']);
            $table->dropColumn('package_enrollment_id');
        });
        Schema::dropIfExists('course_package_enrollments');
        Schema::dropIfExists('course_package_items');
        Schema::dropIfExists('course_packages');
    }
};
