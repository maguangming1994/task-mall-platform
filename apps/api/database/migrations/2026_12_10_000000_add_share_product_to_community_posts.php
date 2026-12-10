<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('community_posts', function (Blueprint $table): void {
            $table->foreignId('store_product_id')->nullable()->after('user_id')
                ->constrained('store_products')->nullOnDelete();
            $table->string('product_name')->nullable()->after('store_product_id');
            $table->string('product_cover_url')->nullable()->after('product_name');
            $table->unsignedBigInteger('product_price_amount')->nullable()->after('product_cover_url');
            $table->unsignedBigInteger('product_store_id')->nullable()->after('product_price_amount');
            $table->string('product_store_name')->nullable()->after('product_store_id');
        });
    }

    public function down(): void
    {
        Schema::table('community_posts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('store_product_id');
            $table->dropColumn([
                'product_name',
                'product_cover_url',
                'product_price_amount',
                'product_store_id',
                'product_store_name',
            ]);
        });
    }
};
