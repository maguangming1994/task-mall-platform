<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_skus', function (Blueprint $table): void {
            $table->boolean('card_key_enabled')->default(false)->index();
            $table->string('card_key_copy_template', 500)->nullable();
            $table->string('card_key_delivery_note', 500)->nullable();
        });

        Schema::table('store_product_skus', function (Blueprint $table): void {
            $table->boolean('card_key_enabled')->default(false)->index();
            $table->string('card_key_copy_template', 500)->nullable();
            $table->string('card_key_delivery_note', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('store_product_skus', function (Blueprint $table): void {
            $table->dropIndex(['card_key_enabled']);
            $table->dropColumn(['card_key_enabled', 'card_key_copy_template', 'card_key_delivery_note']);
        });

        Schema::table('product_skus', function (Blueprint $table): void {
            $table->dropIndex(['card_key_enabled']);
            $table->dropColumn(['card_key_enabled', 'card_key_copy_template', 'card_key_delivery_note']);
        });
    }
};
