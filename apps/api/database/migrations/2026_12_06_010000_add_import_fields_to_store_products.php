<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_products', function (Blueprint $table): void {
            $table->string('unit', 20)->nullable()->after('subtitle');
            $table->unsignedBigInteger('package_fee_amount')->default(0)->after('unit');
            $table->json('tags')->nullable()->after('package_fee_amount');
            $table->json('attributes')->nullable()->after('tags');
            $table->json('toppings')->nullable()->after('attributes');
            $table->unsignedTinyInteger('product_type')->default(3)->after('toppings');
            $table->string('external_code', 80)->nullable()->after('product_type')->index();
            $table->unsignedBigInteger('original_price_amount')->nullable()->after('external_code');
            $table->unsignedBigInteger('member_price_amount')->nullable()->after('original_price_amount');
            $table->unsignedBigInteger('purchase_price_amount')->nullable()->after('member_price_amount');
            $table->unsignedBigInteger('markup_amount')->default(0)->after('purchase_price_amount');
            $table->boolean('is_hot')->default(false)->after('markup_amount');
        });
    }

    public function down(): void
    {
        Schema::table('store_products', function (Blueprint $table): void {
            $table->dropIndex(['external_code']);
            $table->dropColumn([
                'unit', 'package_fee_amount', 'tags', 'attributes', 'toppings', 'product_type',
                'external_code', 'original_price_amount', 'member_price_amount',
                'purchase_price_amount', 'markup_amount', 'is_hot',
            ]);
        });
    }
};
