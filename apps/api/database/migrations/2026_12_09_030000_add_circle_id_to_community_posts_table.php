<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('community_posts', function (Blueprint $table): void {
            $table->foreignId('circle_id')
                ->nullable()
                ->after('topic_id')
                ->constrained('circles')
                ->nullOnDelete();
            $table->index(['circle_id', 'status', 'published_at'], 'community_posts_circle_feed_index');
        });
    }

    public function down(): void
    {
        Schema::table('community_posts', function (Blueprint $table): void {
            $table->dropIndex('community_posts_circle_feed_index');
            $table->dropConstrainedForeignId('circle_id');
        });
    }
};
