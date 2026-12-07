<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 商务合作记录（内部字段，达人端不可见）
        Schema::create('talent_business_records', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('talent_profile_id')->constrained('talent_profiles')->cascadeOnDelete();
            $table->foreignId('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 120);
            $table->string('stage', 24)->default('contacted');
            $table->timestampTz('report_at')->nullable();
            $table->string('report_platform_code', 24)->nullable();
            $table->timestampTz('cooperation_start_at')->nullable();
            $table->timestampTz('cooperation_end_at')->nullable();
            $table->json('cooperation_platform_codes')->nullable();
            $table->string('pricing_mode', 16)->default('fixed');
            $table->unsignedBigInteger('price_cents')->default(0);
            $table->unsignedInteger('commission_rate_bps')->default(0);
            $table->unsignedBigInteger('settlement_basis_cents')->default(0);
            $table->foreignId('bd_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->text('bd_wechat_encrypted')->nullable();
            $table->string('internal_remark', 500)->nullable();
            $table->timestamps();
            $table->index(['campus_id', 'stage']);
            $table->index(['talent_profile_id', 'stage']);
        });

        // 达人结算单
        Schema::create('talent_settlements', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('settlement_no', 40)->unique();
            $table->foreignId('business_record_id')->unique()->constrained('talent_business_records')->cascadeOnDelete();
            $table->foreignId('talent_profile_id')->constrained('talent_profiles')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('amount_cents');
            $table->unsignedBigInteger('basis_cents')->default(0);
            $table->unsignedInteger('rate_bps')->default(0);
            $table->string('pricing_mode', 16);
            $table->string('status', 16)->default('pending');
            $table->char('idempotency_key_hash', 64)->nullable()->unique();
            $table->string('wallet_event_key', 120)->nullable()->unique();
            $table->json('bank_card_snapshot')->nullable();
            $table->string('identity_status', 24)->nullable();
            $table->foreignId('requested_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('reviewed_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampTz('credited_at')->nullable();
            $table->string('remark', 255)->nullable();
            $table->timestamps();
            $table->index(['campus_id', 'status']);
            $table->index(['talent_profile_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('talent_settlements');
        Schema::dropIfExists('talent_business_records');
    }
};
