<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 个人中心浏览足迹：统一记录商品与社区帖子的最近浏览。
        Schema::create('user_browse_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('target_type', 16);
            $table->char('target_public_id', 26);
            $table->timestampTz('viewed_at')->index();
            $table->timestamps();
            $table->unique(['user_id', 'target_type', 'target_public_id']);
            $table->index(['user_id', 'target_type', 'viewed_at']);
        });

        // 商品收藏（社区帖子收藏沿用 community_post_favorites）。
        Schema::create('product_favorites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'product_id']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_favorites');
        Schema::dropIfExists('user_browse_histories');
    }
};
