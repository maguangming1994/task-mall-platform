<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('robot_post_bot_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('robot_post_bot_id');
            // scheduled：调度器自动触发；manual：后台手动「立即发一条」
            $table->string('trigger', 16)->default('scheduled');
            // success：发布成功；failed：发布失败（含无内容/无管理员/上游异常）
            $table->string('status', 16)->default('failed');
            $table->string('content_source', 16)->nullable();
            $table->string('title', 200)->nullable();
            $table->unsignedBigInteger('community_post_id')->nullable();
            $table->text('error')->nullable();
            $table->json('context')->nullable();
            $table->timestamps();

            $table->index(['robot_post_bot_id', 'created_at']);
            $table->index(['robot_post_bot_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('robot_post_bot_logs');
    }
};
