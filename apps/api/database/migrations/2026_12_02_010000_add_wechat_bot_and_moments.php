<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('robot_message_requests', function (Blueprint $table): void {
            $table->string('channel', 16)->default('group')->after('trigger_type')->index();
        });

        Schema::table('robot_xp_credentials', function (Blueprint $table): void {
            $table->string('inbound_token', 64)->nullable()->unique()->after('api_key');
        });

        Schema::create('robot_moment_configs', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 26)->unique();
            $table->string('name', 191);
            $table->text('description')->nullable();
            $table->boolean('enabled')->default(true)->index();
            $table->json('filter_rules');
            $table->json('template_config');
            $table->json('moment_targets');
            // 游标沿用自增 id，但朋友圈与群转发各自独立，避免不同内容类型串用。
            $table->unsignedBigInteger('last_forwarded_post_id')->default(0);
            $table->timestampTz('last_forwarded_at')->nullable();
            $table->timestampTz('last_dispatch_at')->nullable();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('robot_moment_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 26)->unique();
            $table->foreignId('moment_config_id')->nullable()->constrained('robot_moment_configs')->nullOnDelete();
            $table->string('content_type', 32)->default('community_post')->index();
            $table->unsignedBigInteger('content_id')->index();
            $table->string('device_id', 191);
            $table->string('wxid', 191);
            $table->string('status', 32)->default('pending')->index();
            $table->foreignId('message_request_id')->nullable()->constrained('robot_message_requests')->nullOnDelete();
            $table->string('sns_id', 191)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->boolean('manual')->default(false);
            $table->timestampTz('forwarded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('robot_reply_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 26)->unique();
            $table->string('name', 191);
            $table->boolean('enabled')->default(true)->index();
            $table->string('account_wxid', 191)->nullable()->index();
            $table->string('match_type', 16)->default('contains');
            $table->string('keyword', 191)->default('');
            $table->text('reply_content');
            $table->integer('priority')->default(0);
            $table->boolean('is_fallback')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('robot_reply_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 26)->unique();
            $table->string('msg_id', 191)->nullable()->unique();
            $table->foreignId('rule_id')->nullable()->constrained('robot_reply_rules')->nullOnDelete();
            $table->string('account_wxid', 191)->index();
            $table->string('talker', 191)->index();
            $table->string('sender', 191)->nullable();
            $table->text('incoming')->nullable();
            $table->text('reply')->nullable();
            $table->string('status', 32)->default('pending')->index();
            $table->string('error_message', 500)->nullable();
            $table->timestampTz('replied_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('robot_reply_logs');
        Schema::dropIfExists('robot_reply_rules');
        Schema::dropIfExists('robot_moment_logs');
        Schema::dropIfExists('robot_moment_configs');

        Schema::table('robot_xp_credentials', function (Blueprint $table): void {
            $table->dropUnique(['inbound_token']);
            $table->dropColumn('inbound_token');
        });

        Schema::table('robot_message_requests', function (Blueprint $table): void {
            $table->dropIndex(['channel']);
            $table->dropColumn('channel');
        });
    }
};
