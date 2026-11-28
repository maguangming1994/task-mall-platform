<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cloud_products', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('name', 160);
            $table->string('subtitle', 255)->nullable();
            $table->text('description')->nullable();
            $table->string('category', 60)->nullable()->index();
            $table->string('cover_url', 1500)->nullable();
            $table->json('gallery_images')->nullable();
            $table->string('status', 24)->default('draft')->index();
            $table->unsignedInteger('sort_weight')->default(0);
            $table->unsignedBigInteger('lock_version')->default(1);
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'sort_weight']);
        });

        Schema::create('cloud_product_skus', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('cloud_product_id')->constrained('cloud_products')->cascadeOnDelete();
            $table->string('name', 160);
            $table->json('specs')->nullable();
            $table->string('image_url', 1500)->nullable();
            $table->string('fulfillment_type', 32)->default('logistics');
            $table->unsignedInteger('weight_grams')->nullable();
            $table->unsignedBigInteger('suggested_cash_amount')->default(0);
            $table->string('status', 24)->default('active')->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index('cloud_product_id');
        });

        Schema::table('store_products', function (Blueprint $table): void {
            $table->char('cloud_product_public_id', 26)->nullable()->after('campus_id')->index();
            $table->unique(['store_id', 'cloud_product_public_id']);
        });
    }

    public function down(): void
    {
        Schema::table('store_products', function (Blueprint $table): void {
            $table->dropUnique(['store_id', 'cloud_product_public_id']);
            $table->dropColumn('cloud_product_public_id');
        });

        Schema::dropIfExists('cloud_product_skus');
        Schema::dropIfExists('cloud_products');
    }
};
