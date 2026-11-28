<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table): void {
            $table->json('tags')->nullable()->after('description');
            $table->boolean('is_recommended')->default(false)->after('tags');
            $table->unsignedInteger('heat')->default(0)->after('is_recommended');
            $table->integer('sort_weight')->default(0)->after('heat');
            $table->string('business_status', 16)->default('open')->after('sort_weight')->index();
            $table->string('announcement', 500)->nullable()->after('business_status');
            $table->unsignedBigInteger('min_order_amount')->default(0)->after('announcement');
            $table->unsignedBigInteger('packaging_fee_amount')->default(0)->after('min_order_amount');
            $table->unsignedInteger('delivery_minutes')->default(30)->after('packaging_fee_amount');
            $table->unsignedInteger('delivery_radius_meters')->default(3000)->after('delivery_minutes');
            $table->boolean('support_delivery')->default(true)->after('delivery_radius_meters');
            $table->boolean('support_pickup')->default(false)->after('support_delivery');
            $table->string('service_phone', 30)->nullable()->after('support_pickup');
            $table->string('license_no', 60)->nullable()->after('service_phone');
            $table->date('license_expire_at')->nullable()->after('license_no');
            $table->string('food_license_no', 60)->nullable()->after('license_expire_at');
            $table->date('food_license_expire_at')->nullable()->after('food_license_no');
            $table->decimal('rating_avg', 3, 1)->default(0)->after('food_license_expire_at');
            $table->unsignedInteger('rating_count')->default(0)->after('rating_avg');
        });

        Schema::table('store_products', function (Blueprint $table): void {
            $table->unsignedInteger('sold_count')->default(0)->after('status');
            $table->integer('sort_weight')->default(0)->after('sold_count');
        });

        Schema::create('store_reviews', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('order_item_id')->nullable()->unique()->constrained('order_items')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->string('content', 1000)->nullable();
            $table->json('images')->nullable();
            $table->boolean('is_anonymous')->default(false);
            $table->string('status', 16)->default('visible')->index();
            $table->string('reply_content', 500)->nullable();
            $table->timestampTz('replied_at')->nullable();
            $table->foreignId('replied_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
            $table->index(['store_id', 'status', 'created_at']);
            $table->index('user_id');
        });

        Schema::create('store_activities', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->string('type', 24)->index();
            $table->string('title', 80);
            $table->unsignedBigInteger('threshold_amount')->default(0);
            $table->unsignedBigInteger('discount_amount');
            $table->boolean('enabled')->default(true);
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->timestamps();
            $table->index(['store_id', 'enabled']);
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->string('remark', 255)->nullable()->after('address_snapshot');
            $table->string('store_fulfillment_mode', 16)->nullable()->after('remark');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn(['remark', 'store_fulfillment_mode']);
        });

        Schema::dropIfExists('store_activities');
        Schema::dropIfExists('store_reviews');

        Schema::table('store_products', function (Blueprint $table): void {
            $table->dropColumn(['sold_count', 'sort_weight']);
        });

        Schema::table('stores', function (Blueprint $table): void {
            $table->dropColumn([
                'tags', 'is_recommended', 'heat', 'sort_weight', 'business_status', 'announcement',
                'min_order_amount', 'packaging_fee_amount', 'delivery_minutes', 'delivery_radius_meters',
                'support_delivery', 'support_pickup', 'service_phone', 'license_no', 'license_expire_at',
                'food_license_no', 'food_license_expire_at', 'rating_avg', 'rating_count',
            ]);
        });
    }
};
