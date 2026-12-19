<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 卡密池：按「平台 / 门店」+ SKU 维度组织，平台池与门店池共用一套表。
        Schema::create('card_key_stocks', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('owner_type', 16)->index();
            $table->foreignId('store_id')->nullable()->constrained('stores')->cascadeOnDelete();
            $table->foreignId('product_sku_id')->nullable()->constrained('product_skus')->cascadeOnDelete();
            $table->foreignId('store_product_sku_id')->nullable()->constrained('store_product_skus')->cascadeOnDelete();
            $table->string('scope_key', 120)->unique();
            $table->string('name', 120);
            $table->string('status', 16)->default('active')->index();
            $table->unsignedBigInteger('total_count')->default(0);
            $table->unsignedBigInteger('available_count')->default(0);
            $table->unsignedBigInteger('sold_count')->default(0);
            $table->unsignedBigInteger('voided_count')->default(0);
            $table->timestampTz('last_imported_at')->nullable();
            $table->timestamps();

            $table->index(['owner_type', 'store_id']);
        });

        Schema::create('card_key_batches', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('card_key_stock_id')->constrained('card_key_stocks')->cascadeOnDelete();
            $table->string('batch_no', 40)->unique();
            $table->string('source_type', 16)->default('excel');
            $table->string('source_name', 255)->nullable();
            $table->json('field_names');
            $table->unsignedBigInteger('total_count')->default(0);
            $table->unsignedBigInteger('available_count')->default(0);
            $table->unsignedBigInteger('sold_count')->default(0);
            $table->unsignedBigInteger('voided_count')->default(0);
            $table->string('status', 16)->default('active')->index();
            $table->string('imported_by_type', 16);
            $table->unsignedBigInteger('imported_by_id')->nullable();
            $table->string('imported_by_name', 80)->nullable();
            $table->unsignedBigInteger('revoked_by_id')->nullable();
            $table->string('revoked_by_name', 80)->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index(['card_key_stock_id', 'status']);
        });

        // 卡密字段配置：每个 SKU 可自定义字段，标记敏感字段与是否参与整条复制。
        Schema::create('card_key_field_templates', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('owner_type', 16)->default('platform');
            $table->foreignId('store_id')->nullable()->constrained('stores')->cascadeOnDelete();
            $table->foreignId('product_sku_id')->nullable()->constrained('product_skus')->cascadeOnDelete();
            $table->foreignId('store_product_sku_id')->nullable()->constrained('store_product_skus')->cascadeOnDelete();
            $table->string('field_key', 40);
            $table->string('field_label', 60);
            $table->boolean('is_sensitive')->default(false);
            $table->boolean('include_in_copy_all')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['product_sku_id', 'sort_order']);
            $table->index(['store_product_sku_id', 'sort_order']);
        });

        Schema::create('card_key_items', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('card_key_stock_id')->constrained('card_key_stocks')->restrictOnDelete();
            $table->foreignId('card_key_batch_id')->constrained('card_key_batches')->restrictOnDelete();
            $table->char('fingerprint_hash', 64);
            $table->text('payload');
            $table->string('masked_preview', 200)->nullable();
            $table->string('status', 16)->default('available')->index();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained('order_items')->nullOnDelete();
            $table->timestampTz('sold_at')->nullable();
            $table->timestampTz('voided_at')->nullable();
            $table->string('void_reason', 200)->nullable();
            $table->timestamps();

            $table->unique(['card_key_stock_id', 'fingerprint_hash']);
            $table->index(['order_item_id']);
            $table->index(['card_key_stock_id', 'status']);
        });

        Schema::create('card_key_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('card_key_stock_id')->nullable()->constrained('card_key_stocks')->nullOnDelete();
            $table->foreignId('card_key_batch_id')->nullable()->constrained('card_key_batches')->nullOnDelete();
            $table->foreignId('card_key_item_id')->nullable()->constrained('card_key_items')->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->string('action', 24)->index();
            $table->string('actor_type', 16)->index();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name', 80)->nullable();
            $table->string('ip', 45)->nullable();
            $table->json('detail')->nullable();
            $table->timestamps();

            $table->index(['created_at']);
        });

        Schema::create('card_key_view_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('card_key_item_id')->constrained('card_key_items')->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->string('viewer_type', 16)->index();
            $table->unsignedBigInteger('viewer_id')->nullable();
            $table->string('view_type', 16)->default('detail');
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            $table->index(['card_key_item_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('card_key_view_logs');
        Schema::dropIfExists('card_key_audit_logs');
        Schema::dropIfExists('card_key_items');
        Schema::dropIfExists('card_key_field_templates');
        Schema::dropIfExists('card_key_batches');
        Schema::dropIfExists('card_key_stocks');
    }
};
