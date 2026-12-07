<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 达人主营平台字典
        Schema::create('talent_platforms', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name', 40);
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        // 达人类型字典
        Schema::create('talent_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name', 40);
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        // 达人入驻申请
        Schema::create('talent_applications', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 16)->default('pending');
            $table->string('primary_platform_code', 24);
            $table->string('nickname', 80);
            $table->string('gender', 16)->default('unknown');
            $table->json('talent_types');
            $table->text('wechat_encrypted');
            $table->char('wechat_hash', 64)->index();
            $table->text('phone_encrypted');
            $table->char('phone_hash', 64)->index();
            $table->string('intro', 500)->nullable();
            $table->json('materials')->nullable();
            $table->foreignId('reviewer_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('review_remark', 255)->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index(['campus_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        // 申请中的平台账号明细
        Schema::create('talent_application_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained('talent_applications')->cascadeOnDelete();
            $table->string('platform_code', 24);
            $table->string('account_nickname', 80)->nullable();
            $table->string('account_id', 100);
            $table->string('homepage_url', 500)->nullable();
            $table->unsignedBigInteger('follower_count')->default(0);
            $table->unsignedBigInteger('like_count')->default(0);
            $table->unsignedBigInteger('collect_count')->default(0);
            $table->char('fingerprint', 64);
            $table->timestamps();
            $table->unique(['application_id', 'platform_code', 'account_id'], 'talent_app_account_unique');
            $table->index(['platform_code', 'account_id']);
            $table->index('fingerprint');
        });

        // 达人主档
        Schema::create('talent_profiles', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->foreignId('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 16)->default('application');
            $table->string('display_name', 80);
            $table->string('gender', 16)->default('unknown');
            $table->string('primary_platform_code', 24);
            $table->text('wechat_encrypted')->nullable();
            $table->text('phone_encrypted')->nullable();
            $table->string('intro', 500)->nullable();
            $table->string('avatar_url', 500)->nullable();
            $table->string('status', 16)->default('active');
            $table->unsignedBigInteger('follower_count')->default(0);
            $table->unsignedBigInteger('like_count')->default(0);
            $table->unsignedBigInteger('collect_count')->default(0);
            $table->timestampTz('approved_at')->nullable();
            $table->foreignId('approved_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
            $table->index(['campus_id', 'status']);
            $table->index(['status', 'primary_platform_code']);
        });

        // 达人类型标签
        Schema::create('talent_profile_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('talent_profile_id')->constrained('talent_profiles')->cascadeOnDelete();
            $table->string('type_code', 24);
            $table->timestamps();
            $table->unique(['talent_profile_id', 'type_code'], 'talent_profile_type_unique');
        });

        // 达人平台账号
        Schema::create('talent_accounts', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('talent_profile_id')->constrained('talent_profiles')->cascadeOnDelete();
            $table->string('platform_code', 24);
            $table->string('account_nickname', 80)->nullable();
            $table->string('account_id', 100);
            $table->string('homepage_url', 500)->nullable();
            $table->unsignedBigInteger('follower_count')->default(0);
            $table->unsignedBigInteger('like_count')->default(0);
            $table->unsignedBigInteger('collect_count')->default(0);
            $table->boolean('is_primary')->default(false);
            $table->string('status', 16)->default('active');
            $table->timestampTz('data_snapshot_at')->nullable();
            $table->char('account_fingerprint', 64)->nullable()->unique();
            $table->timestamps();
            $table->index(['talent_profile_id', 'platform_code']);
            $table->index(['platform_code', 'account_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('talent_accounts');
        Schema::dropIfExists('talent_profile_types');
        Schema::dropIfExists('talent_profiles');
        Schema::dropIfExists('talent_application_accounts');
        Schema::dropIfExists('talent_applications');
        Schema::dropIfExists('talent_types');
        Schema::dropIfExists('talent_platforms');
    }
};
