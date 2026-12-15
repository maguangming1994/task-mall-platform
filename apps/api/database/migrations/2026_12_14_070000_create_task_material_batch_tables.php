<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 素材包：一次上传、按槽位配对成组，发布时锁定并生成固定的发放序列。
        Schema::create('task_material_batches', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('name', 120);
            // [{key,label}]，例如门头图 / 菜单图 / 收银图。
            $table->json('slot_definitions');
            $table->unsignedInteger('set_count')->default(0);
            $table->string('status', 24)->default('ready')->index();
            $table->char('snapshot_hash', 64);
            $table->string('shuffle_seed', 64)->nullable();
            $table->string('release_policy', 24)->default('usage_based');
            $table->foreignId('task_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('task_version_id')->nullable()->constrained()->restrictOnDelete()->unique();
            $table->foreignId('created_by_admin_id')->constrained('admin_users')->restrictOnDelete();
            $table->timestampTz('locked_at')->nullable();
            $table->timestamps();
        });

        // 素材组：一组即一名接单人可拿到的全部图片；set_no 是业务序号，dispatch_rank 是打乱后的发放顺序。
        Schema::create('task_material_sets', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('task_material_batch_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('set_no');
            $table->string('status', 24)->default('available')->index();
            $table->unsignedInteger('dispatch_rank')->nullable();
            $table->foreignId('allocated_task_claim_id')->nullable()->constrained('task_claims')->restrictOnDelete()->unique();
            $table->foreignId('allocated_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('allocated_at')->nullable();
            $table->timestampTz('first_viewed_at')->nullable();
            $table->unsignedInteger('release_count')->default(0);
            $table->timestampTz('last_released_at')->nullable();
            $table->timestamps();
            $table->unique(['task_material_batch_id', 'set_no']);
            $table->index(['task_material_batch_id', 'status', 'dispatch_rank']);
        });

        // 素材明细：一组内每个槽位一张图，sha256 用于全库去重，phash 用于提交时的感知比对。
        Schema::create('task_material_assets', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('task_material_set_id')->constrained()->cascadeOnDelete();
            $table->string('slot_key', 40);
            $table->foreignId('media_asset_id')->constrained('media_assets')->restrictOnDelete();
            $table->char('sha256', 64)->index();
            $table->char('phash', 16)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['task_material_set_id', 'slot_key']);
        });

        // 分配流水：谁在哪次领取拿到哪一组、最终是回收还是作废。
        Schema::create('task_material_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_material_set_id')->constrained()->restrictOnDelete();
            $table->foreignId('task_claim_id')->constrained()->restrictOnDelete()->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('status', 24)->default('allocated')->index();
            $table->timestampTz('allocated_at');
            $table->timestampTz('released_at')->nullable();
            $table->string('release_trigger', 40)->nullable();
            $table->timestamps();
            $table->index(['task_material_set_id', 'allocated_at']);
        });

        Schema::table('task_submissions', function (Blueprint $table) {
            // 提交时与所分配素材组的感知哈希比对结果，仅作预检提示，不替代人工审核。
            $table->json('material_match')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('task_submissions', function (Blueprint $table) {
            $table->dropColumn('material_match');
        });
        Schema::dropIfExists('task_material_allocations');
        Schema::dropIfExists('task_material_assets');
        Schema::dropIfExists('task_material_sets');
        Schema::dropIfExists('task_material_batches');
    }
};
