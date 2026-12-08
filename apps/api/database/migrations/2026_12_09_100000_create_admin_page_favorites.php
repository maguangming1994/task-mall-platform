<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 管理员个人页面收藏（后台“常用收藏”菜单的服务端持久化）。
        Schema::create('admin_page_favorites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admin_id')->constrained('admin_users')->cascadeOnDelete();
            $table->string('page_path', 200)->comment('后台路由路径，如 /stores');
            $table->string('page_title', 120)->nullable()->comment('收藏时的页面标题快照，路由改名后仍可展示');
            $table->timestamps();
            $table->unique(['admin_id', 'page_path']);
            $table->index(['admin_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_page_favorites');
    }
};
