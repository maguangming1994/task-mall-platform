<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cps_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 40)->unique();
            $table->boolean('enabled')->default(false);
            $table->string('mode', 20)->default('mock');
            $table->string('app_key', 128)->nullable();
            $table->text('app_secret')->nullable();
            $table->string('promotion_id', 128)->nullable();
            $table->string('base_url', 255)->default('https://openapi.yunzhanxinxi.com');
            $table->string('alliance_base_url', 255)->default('https://alliance.yunzhanxinxi.com');
            $table->unsignedSmallInteger('timeout_seconds')->default(15);
            $table->timestampTz('last_tested_at')->nullable();
            $table->string('last_test_result', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('cps_promotions', function (Blueprint $table): void {
            $table->id();
            $table->string('promotion_id', 128)->unique();
            $table->string('name', 120);
            $table->string('biz', 80)->nullable();
            $table->string('status', 20)->default('active');
            $table->string('remark', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('cps_businesses', function (Blueprint $table): void {
            $table->id();
            $table->string('platform_code', 80)->unique();
            $table->string('name', 120);
            $table->string('type', 80)->nullable();
            $table->string('group', 80)->nullable();
            $table->string('status', 20)->default('active');
            $table->json('raw_payload')->nullable();
            $table->timestampTz('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('cps_links', function (Blueprint $table): void {
            $table->id();
            $table->string('promotion_id', 128)->nullable();
            $table->string('biz', 80)->nullable();
            $table->string('link_type', 20)->default('h5');
            $table->string('title', 200)->nullable();
            $table->string('item_id', 128)->nullable();
            $table->text('origin_url');
            $table->text('promotion_url');
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->json('raw_payload')->nullable();
            $table->timestamps();
            $table->index(['biz', 'created_at']);
        });

        Schema::create('cps_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('platform_order_no', 128)->unique();
            $table->string('biz', 80)->nullable();
            $table->string('platform', 80)->nullable();
            $table->string('title', 255)->nullable();
            $table->integer('paid_amount_cents')->default(0);
            $table->integer('commission_cents')->default(0);
            $table->string('settle_status', 30)->default('pending');
            $table->string('status', 30)->default('paid');
            $table->timestampTz('ordered_at')->nullable();
            $table->timestampTz('settled_at')->nullable();
            $table->timestampTz('synced_at')->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamps();
            $table->index(['settle_status', 'ordered_at']);
        });

        Schema::create('cps_settlements', function (Blueprint $table): void {
            $table->id();
            $table->string('settlement_no', 128)->unique();
            $table->string('platform', 80)->nullable();
            $table->unsignedInteger('order_count')->default(0);
            $table->integer('amount_cents')->default(0);
            $table->string('status', 30)->default('pending');
            $table->timestampTz('settled_at')->nullable();
            $table->timestampTz('synced_at')->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamps();
            $table->index(['status', 'settled_at']);
        });

        Schema::create('cps_callback_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('event_id', 128)->nullable()->index();
            $table->string('event_hash', 64)->unique();
            $table->string('business', 80)->nullable();
            $table->string('event_type', 80)->nullable();
            $table->string('status', 30)->default('received');
            $table->unsignedInteger('retry_count')->default(0);
            $table->json('payload');
            $table->string('message', 500)->nullable();
            $table->timestampTz('received_at')->nullable();
            $table->timestampTz('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('cps_proxy_goods', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 200);
            $table->string('source_platform', 80)->nullable();
            $table->string('source_item_id', 128)->nullable();
            $table->text('image_url')->nullable();
            $table->text('description')->nullable();
            $table->integer('price_cents')->default(0);
            $table->integer('service_fee_cents')->default(0);
            $table->string('status', 20)->default('draft');
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::create('cps_proxy_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_no', 64)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('goods_id')->nullable()->constrained('cps_proxy_goods')->nullOnDelete();
            $table->string('goods_name', 200);
            $table->integer('price_cents')->default(0);
            $table->integer('service_fee_cents')->default(0);
            $table->integer('total_cents')->default(0);
            $table->string('status', 30)->default('pending');
            $table->string('receiver_name', 80)->nullable();
            $table->string('receiver_phone', 40)->nullable();
            $table->text('receiver_address')->nullable();
            $table->string('remark', 500)->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cps_proxy_orders');
        Schema::dropIfExists('cps_proxy_goods');
        Schema::dropIfExists('cps_callback_logs');
        Schema::dropIfExists('cps_settlements');
        Schema::dropIfExists('cps_orders');
        Schema::dropIfExists('cps_links');
        Schema::dropIfExists('cps_businesses');
        Schema::dropIfExists('cps_promotions');
        Schema::dropIfExists('cps_settings');
    }
};
