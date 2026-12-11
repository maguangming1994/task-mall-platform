<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 达人等级规则：综合成长积分达到阈值即升级，只升不降。
        Schema::create('talent_levels', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name', 40);
            $table->unsignedInteger('min_growth_score')->default(0);
            $table->json('benefits')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
            $table->index(['enabled', 'min_growth_score']);
        });

        // 达人任务类目字典：趣味 / 口播 / 探店 / 剧情 / 测评 / 种草 / 挑战，后台可新增。
        Schema::create('talent_task_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name', 40);
            $table->string('color', 16)->nullable();
            $table->string('description', 200)->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
            $table->index(['enabled', 'sort']);
        });

        Schema::table('talent_profiles', function (Blueprint $table) {
            $table->string('level_code', 24)->default('L1')->after('status');
            $table->unsignedBigInteger('growth_score')->default(0)->after('level_code');
            $table->unsignedInteger('accepted_task_count')->default(0)->after('growth_score');
            $table->unsignedBigInteger('total_play_count')->default(0)->after('accepted_task_count');
            $table->unsignedBigInteger('total_view_count')->default(0)->after('total_play_count');
            $table->index('level_code');
        });

        // 成长积分流水：按任务领取维度幂等入账，避免同一单重复计分。
        Schema::create('talent_growth_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('talent_profile_id')->constrained('talent_profiles')->cascadeOnDelete();
            $table->foreignId('task_claim_id')->nullable()->constrained('task_claims')->nullOnDelete();
            $table->foreignId('task_submission_id')->nullable()->constrained('task_submissions')->nullOnDelete();
            $table->string('source_type', 24)->default('task_claim');
            $table->unsignedBigInteger('source_id');
            $table->integer('accepted_task_delta')->default(0);
            $table->bigInteger('play_count_delta')->default(0);
            $table->bigInteger('view_count_delta')->default(0);
            $table->integer('score_delta')->default(0);
            $table->unsignedBigInteger('growth_score_after')->default(0);
            $table->string('level_code_before', 24)->nullable();
            $table->string('level_code_after', 24)->nullable();
            $table->string('remark', 255)->nullable();
            $table->timestamps();
            $table->unique(['source_type', 'source_id'], 'talent_growth_source_unique');
            $table->index(['talent_profile_id', 'created_at']);
        });

        Schema::table('task_submissions', function (Blueprint $table) {
            $table->unsignedBigInteger('play_count')->default(0)->after('file_public_ids');
            $table->unsignedBigInteger('view_count')->default(0)->after('play_count');
        });

        $now = now();
        DB::table('talent_levels')->insert([
            ['code' => 'L1', 'name' => '新芽达人', 'min_growth_score' => 0, 'benefits' => json_encode(['完成入驻，可领取基础达人任务'], JSON_UNESCAPED_UNICODE), 'sort' => 1, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'L2', 'name' => '创作新人', 'min_growth_score' => 500, 'benefits' => json_encode(['解锁全部普通达人任务'], JSON_UNESCAPED_UNICODE), 'sort' => 2, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'L3', 'name' => '优质创作者', 'min_growth_score' => 1500, 'benefits' => json_encode(['任务列表优先推荐', '专属等级标识'], JSON_UNESCAPED_UNICODE), 'sort' => 3, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'L4', 'name' => '内容达人', 'min_growth_score' => 3000, 'benefits' => json_encode(['解锁高价任务', '结算加速 T+1'], JSON_UNESCAPED_UNICODE), 'sort' => 4, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'L5', 'name' => '头部达人', 'min_growth_score' => 5000, 'benefits' => json_encode(['平台签约合作', '首页达人曝光位', '专属运营支持'], JSON_UNESCAPED_UNICODE), 'sort' => 5, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('talent_profiles')->whereNull('level_code')->update(['level_code' => 'L1', 'updated_at' => $now]);

        DB::table('talent_task_categories')->insert([
            ['code' => 'fun', 'name' => '趣味类', 'color' => 'green', 'description' => '街采、整活、趣味互动等轻松向内容', 'sort' => 1, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'talk', 'name' => '口播类', 'color' => 'purple', 'description' => '好物讲解、口播种草等出镜讲解内容', 'sort' => 2, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'shop', 'name' => '探店类', 'color' => 'blue', 'description' => '门店、餐饮、校园周边探店体验', 'sort' => 3, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'story', 'name' => '剧情类', 'color' => 'orange', 'description' => '短剧、情景演绎等剧情向内容', 'sort' => 4, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'review', 'name' => '测评类', 'color' => 'gray', 'description' => '产品、服务实测与横向对比', 'sort' => 5, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'seed', 'name' => '种草类', 'color' => 'red', 'description' => '好物分享、使用体验种草', 'sort' => 6, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'challenge', 'name' => '挑战类', 'color' => 'dark', 'description' => '话题挑战、打卡任务等互动内容', 'sort' => 7, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::table('task_submissions', function (Blueprint $table) {
            $table->dropColumn(['play_count', 'view_count']);
        });

        Schema::dropIfExists('talent_growth_logs');

        Schema::table('talent_profiles', function (Blueprint $table) {
            $table->dropIndex(['level_code']);
            $table->dropColumn(['level_code', 'growth_score', 'accepted_task_count', 'total_play_count', 'total_view_count']);
        });

        Schema::dropIfExists('talent_task_categories');
        Schema::dropIfExists('talent_levels');
    }
};
