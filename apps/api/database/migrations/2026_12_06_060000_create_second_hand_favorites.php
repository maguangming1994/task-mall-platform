<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 闲置商品收藏（商品收藏沿用 product_favorites，帖子沿用 community_post_favorites）。
        Schema::create('second_hand_favorites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('second_hand_item_id')->constrained('second_hand_items')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'second_hand_item_id']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('second_hand_favorites');
    }
};
