<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 圈公告历史与已读状态：
 * - circle_announcements 保存每次公告变更，供成员查看历史；
 * - circles.announcement_updated_at 标记最新公告时间；
 * - circle_members.announcement_read_at 记录成员最近阅读时间。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('circle_announcements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('circle_id')->constrained('circles')->cascadeOnDelete();
            $table->text('content');
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['circle_id', 'created_at']);
        });

        Schema::table('circles', function (Blueprint $table): void {
            $table->timestamp('announcement_updated_at')->nullable()->after('announcement');
        });

        Schema::table('circle_members', function (Blueprint $table): void {
            $table->timestamp('announcement_read_at')->nullable()->after('last_active_at');
        });

        // 回填现有公告，避免升级后历史为空、已读状态误判
        DB::table('circles')->whereNotNull('announcement')->orderBy('id')->chunkById(100, function ($circles): void {
            foreach ($circles as $circle) {
                $timestamp = $circle->updated_at ?? now();
                DB::table('circles')->where('id', $circle->id)->update(['announcement_updated_at' => $timestamp]);
                DB::table('circle_announcements')->insert([
                    'circle_id' => $circle->id,
                    'content' => $circle->announcement,
                    'published_by' => $circle->owner_user_id,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('circle_members', function (Blueprint $table): void {
            $table->dropColumn('announcement_read_at');
        });
        Schema::table('circles', function (Blueprint $table): void {
            $table->dropColumn('announcement_updated_at');
        });
        Schema::dropIfExists('circle_announcements');
    }
};
