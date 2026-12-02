<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('community_topics', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('campus_id')->nullable()->constrained('campuses')->nullOnDelete();
            $table->string('title', 120);
            $table->string('cover_url', 2048)->nullable();
            $table->json('avatars')->nullable();
            $table->string('tag_text', 16)->default('今日话题');
            $table->string('subtitle', 120)->nullable();
            $table->string('category_code', 32)->nullable();
            $table->unsignedInteger('participant_base')->default(0);
            $table->string('status', 16)->default('draft');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'sort_order']);
            $table->index(['campus_id', 'status']);
        });

        Schema::table('community_posts', function (Blueprint $table) {
            $table->foreignId('topic_id')->nullable()->after('campus_id')->constrained('community_topics')->nullOnDelete();
            $table->index(['topic_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('community_posts', function (Blueprint $table) {
            $table->dropIndex(['topic_id', 'status']);
            $table->dropConstrainedForeignId('topic_id');
        });

        Schema::dropIfExists('community_topics');
    }
};
