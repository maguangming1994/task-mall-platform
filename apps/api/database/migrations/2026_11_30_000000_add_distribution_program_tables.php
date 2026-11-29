<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('distribution_levels', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('name', 48);
            // 佣金系数，如 1.100 表示在商品比例基础上上浮 10%
            $table->decimal('coefficient', 6, 3)->default(1.000);
            $table->unsignedBigInteger('min_commission_amount')->default(0);
            $table->unsignedInteger('min_order_count')->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('status', 16)->default('active');
            $table->timestamps();
        });

        Schema::create('distribution_applications', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('campus_id')->nullable();
            $table->string('invite_code', 16)->nullable();
            $table->unsignedBigInteger('parent_user_id')->nullable();
            $table->string('real_name', 40);
            $table->string('contact_phone', 24);
            $table->string('message', 500)->nullable();
            $table->string('status', 16)->default('pending');
            $table->unsignedBigInteger('reviewed_by_admin_id')->nullable();
            $table->string('review_remark', 500)->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status'], 'distribution_application_user_status_index');
            $table->index(['status', 'created_at'], 'distribution_application_status_index');
        });

        Schema::create('distribution_distributors', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('campus_id')->default(0);
            $table->unsignedBigInteger('parent_user_id')->nullable();
            $table->string('invite_code', 16)->unique();
            $table->string('level_code', 16)->default('D1');
            $table->string('status', 16)->default('active');
            $table->timestampTz('approved_at')->nullable();
            $table->unsignedBigInteger('approved_by_admin_id')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->unsignedBigInteger('total_commission_amount')->default(0);
            $table->unsignedInteger('total_order_count')->default(0);
            $table->timestampTz('level_updated_at')->nullable();
            $table->timestamps();
            $table->index(['parent_user_id', 'status'], 'distribution_distributor_parent_index');
            $table->index(['status', 'expires_at'], 'distribution_distributor_status_index');
        });

        Schema::table('distribution_commissions', function (Blueprint $table) {
            // 商品原始比例，与生效比例 rate_bps 区分，便于按等级系数审计
            $table->unsignedInteger('base_rate_bps')->default(0);
            $table->unsignedInteger('coefficient_milli')->default(1000);
            $table->string('beneficiary_level_code', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('distribution_commissions', function (Blueprint $table) {
            $table->dropColumn(['base_rate_bps', 'coefficient_milli', 'beneficiary_level_code']);
        });
        Schema::dropIfExists('distribution_distributors');
        Schema::dropIfExists('distribution_applications');
        Schema::dropIfExists('distribution_levels');
    }
};
