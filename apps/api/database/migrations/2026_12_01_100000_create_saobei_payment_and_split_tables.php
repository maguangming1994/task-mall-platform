<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saobei_settings', function (Blueprint $table) {
            $table->id();
            $table->string('driver', 16)->default('local');
            $table->string('inst_no', 32)->default('');
            $table->string('merchant_no', 32)->default('');
            $table->string('terminal_id', 32)->default('');
            $table->text('terminal_key')->nullable();
            $table->string('brand_no', 32)->default('');
            $table->string('split_channel', 16)->default('');
            $table->string('platform_account_no', 64)->default('');
            $table->string('notify_url', 255)->default('');
            $table->string('refund_notify_url', 255)->default('');
            $table->boolean('split_enabled')->default(false);
            $table->boolean('enabled')->default(false);
            $table->unsignedSmallInteger('timeout_seconds')->default(15);
            $table->unsignedSmallInteger('degrade_days')->default(30);
            $table->timestamp('last_tested_at')->nullable();
            $table->string('last_test_status', 16)->nullable();
            $table->string('last_test_message', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('saobei_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 32)->unique();
            $table->string('owner_type', 16);
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->string('cbk_account_no', 64);
            $table->string('account_name', 128)->nullable();
            $table->string('channel', 16)->default('');
            $table->string('status', 16)->default('pending');
            $table->unsignedBigInteger('bound_by_admin_id')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('remark', 255)->nullable();
            $table->timestamps();
            $table->unique(['owner_type', 'owner_id'], 'saobei_accounts_owner_unique');
            $table->index(['cbk_account_no', 'status']);
        });

        Schema::create('payment_split_plans', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 32)->unique();
            $table->unsignedBigInteger('payment_id')->unique();
            $table->string('business_type', 32);
            $table->unsignedBigInteger('business_id');
            $table->string('channel', 16)->default('saobei');
            $table->unsignedInteger('total_cents')->default(0);
            $table->unsignedInteger('platform_cents')->default(0);
            $table->string('status', 24)->default('pending_freeze');
            $table->timestamp('frozen_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->unsignedSmallInteger('retry_count')->default(0);
            $table->timestamp('next_retry_at')->nullable();
            $table->string('degrade_reason', 255)->nullable();
            $table->string('provider_split_no', 64)->nullable();
            $table->string('provider_finish_no', 64)->nullable();
            $table->timestamps();
            $table->index(['status', 'next_retry_at']);
            $table->index(['business_type', 'business_id']);
        });

        Schema::create('payment_split_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_id');
            $table->string('role', 24);
            $table->string('owner_type', 16);
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->unsignedBigInteger('account_id')->nullable();
            $table->unsignedBigInteger('business_item_id')->nullable();
            $table->unsignedSmallInteger('ratio_bps')->default(0);
            $table->unsignedInteger('amount_cents')->default(0);
            $table->string('status', 24)->default('pending');
            $table->string('provider_trace_no', 64)->nullable();
            $table->string('fallback_reason', 255)->nullable();
            $table->boolean('wallet_fallback')->default(false);
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();
            $table->index(['plan_id', 'status']);
            $table->index(['owner_type', 'owner_id']);
        });

        Schema::create('payment_split_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_id');
            $table->string('action', 24);
            $table->text('request_summary')->nullable();
            $table->text('response_summary')->nullable();
            $table->string('status', 16);
            $table->string('error_code', 64)->nullable();
            $table->string('error_message', 255)->nullable();
            $table->timestamps();
            $table->index(['plan_id', 'action']);
        });

        Schema::create('saobei_split_ratio_overrides', function (Blueprint $table) {
            $table->id();
            $table->string('role_code', 24)->unique();
            $table->unsignedSmallInteger('bps')->default(0);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->timestamp('cbk_settled_at')->nullable()->after('refunded_quantity');
        });
        Schema::table('express_pickup_orders', function (Blueprint $table) {
            $table->timestamp('cbk_settled_at')->nullable();
        });
        Schema::table('course_enrollments', function (Blueprint $table) {
            $table->timestamp('cbk_settled_at')->nullable();
        });
        Schema::table('courses', function (Blueprint $table) {
            $table->unsignedSmallInteger('tutor_share_bps')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn('tutor_share_bps');
        });
        Schema::table('course_enrollments', function (Blueprint $table) {
            $table->dropColumn('cbk_settled_at');
        });
        Schema::table('express_pickup_orders', function (Blueprint $table) {
            $table->dropColumn('cbk_settled_at');
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('cbk_settled_at');
        });
        Schema::dropIfExists('saobei_split_ratio_overrides');
        Schema::dropIfExists('payment_split_events');
        Schema::dropIfExists('payment_split_items');
        Schema::dropIfExists('payment_split_plans');
        Schema::dropIfExists('saobei_accounts');
        Schema::dropIfExists('saobei_settings');
    }
};
