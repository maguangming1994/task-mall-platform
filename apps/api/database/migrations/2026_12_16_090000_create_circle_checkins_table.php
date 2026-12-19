<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 圈内学习打卡：每个成员每天在每个圈子只能打卡一次，
 * 打卡记录可同步生成一条圈内动态（synced_post_id）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('circle_checkins', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 26)->unique();
            $table->foreignId('circle_id')->constrained('circles')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('checkin_date');
            $table->text('content');
            $table->json('image_file_ids')->nullable();
            $table->unsignedInteger('reward_points')->default(0);
            $table->foreignId('synced_post_id')->nullable()->constrained('community_posts')->nullOnDelete();
            $table->timestamps();
            $table->unique(['circle_id', 'user_id', 'checkin_date']);
            $table->index(['circle_id', 'checkin_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('circle_checkins');
    }
};
