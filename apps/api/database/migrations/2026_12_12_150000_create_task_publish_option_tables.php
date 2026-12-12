<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_scenarios', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 40);
            $table->string('description', 500)->nullable();
            $table->boolean('talent_only')->default(false);
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('task_tags', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 30)->unique();
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        $now = now();
        $scenarios = [
            ['code' => 'user_bounty', 'name' => '发布悬赏', 'description' => '用户发布悬赏，由普通用户参与。', 'talent_only' => false],
            ['code' => 'platform_task', 'name' => '平台任务', 'description' => '平台官方发布的普通任务。', 'talent_only' => false],
            ['code' => 'growth_challenge', 'name' => '成长挑战', 'description' => '围绕成长目标开展的普通挑战任务。', 'talent_only' => false],
            ['code' => 'referral_milestone', 'name' => '推荐里程碑', 'description' => '围绕推荐关系达成里程碑的普通任务。', 'talent_only' => false],
            ['code' => 'talent_task', 'name' => '达人任务', 'description' => '仅允许达人参与的专属任务。', 'talent_only' => true],
        ];
        DB::table('task_scenarios')->insert(collect($scenarios)->map(fn (array $scenario, int $index): array => [
            ...$scenario,
            'sort' => ($index + 1) * 10,
            'enabled' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all());

        DB::table('task_tags')->insert(collect(['悬赏', '活动', '电商', '截图', '达人', '校园活动'])->map(fn (string $name, int $index): array => [
            'name' => $name,
            'sort' => ($index + 1) * 10,
            'enabled' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all());
    }

    public function down(): void
    {
        Schema::dropIfExists('task_tags');
        Schema::dropIfExists('task_scenarios');
    }
};
