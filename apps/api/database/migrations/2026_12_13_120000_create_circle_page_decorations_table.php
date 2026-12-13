<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 圈子 DIY 装修：每个圈子可独立装修圈首页与四个一级页面。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('circle_page_decorations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('circle_id')->constrained('circles')->cascadeOnDelete();
            // home / posts / tasks / courses / mine
            $table->string('page_key', 32);
            $table->json('page')->nullable();
            // 未启用时保留内容，但用户端不生效，回落默认布局
            $table->boolean('is_enabled')->default(false);
            $table->foreignId('updated_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['circle_id', 'page_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('circle_page_decorations');
    }
};
