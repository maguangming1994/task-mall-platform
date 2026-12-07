<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('community_posts', function (Blueprint $table): void {
            $table->timestamp('circle_pinned_until')->nullable()->after('circle_pinned_at');
            $table->timestamp('circle_featured_until')->nullable()->after('circle_featured_at');
            $table->unsignedInteger('circle_pin_order')->default(0)->after('circle_featured_until');
        });

        Schema::create('circle_moderation_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('circle_id')->nullable()->constrained('circles')->nullOnDelete();
            $table->foreignId('post_id')->nullable()->constrained('community_posts')->nullOnDelete();
            $table->string('actor_type', 16);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name', 60)->default('');
            $table->string('action', 32);
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['circle_id', 'created_at']);
            $table->index('action');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('circle_moderation_logs');
        Schema::table('community_posts', function (Blueprint $table): void {
            $table->dropColumn(['circle_pinned_until', 'circle_featured_until', 'circle_pin_order']);
        });
    }
};
