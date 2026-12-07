<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('community_post_circles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('community_post_id')->constrained('community_posts')->cascadeOnDelete();
            $table->foreignId('circle_id')->constrained('circles')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['community_post_id', 'circle_id']);
            $table->index(['circle_id', 'community_post_id']);
        });

        // 兼容存量单圈帖子：把已有 circle_id 回填为多圈关联。
        DB::table('community_posts')
            ->whereNotNull('circle_id')
            ->orderBy('id')
            ->chunkById(200, function ($posts): void {
                $rows = $posts->map(fn ($post) => [
                    'community_post_id' => $post->id,
                    'circle_id' => $post->circle_id,
                    'created_at' => $post->created_at ?? now(),
                    'updated_at' => $post->updated_at ?? now(),
                ])->all();
                DB::table('community_post_circles')->insertOrIgnore($rows);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_post_circles');
    }
};
