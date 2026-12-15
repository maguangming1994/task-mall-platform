<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminSession;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Permission;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Community\Models\CommunityPostVersion;
use App\Modules\Robot\Models\RobotPostBot;
use App\Modules\Robot\Services\RobotPostAiService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RobotPostBotTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $adminUser;

    protected function setUp(): void
    {
        parent::setUp();
        // 本组用例统一走 legacy robot_ai 配置：本机 .env 若配了真实 AI 凭据，
        // primary provider 会优先生效并绕过 Http::fake，导致误发真实请求。
        config()->set('services.ai.providers.primary', []);
        config()->set('services.ai.providers.fallback', []);
        $this->seed(DatabaseSeeder::class);
        $this->adminUser = AdminUser::query()->create([
            'account' => 'post-bot-owner', 'display_name' => '发帖运营', 'password' => 'AdminPassword12345!', 'status' => 'active',
        ]);
    }

    public function test_pool_bot_publishes_one_post_per_tick_and_rotates_templates(): void
    {
        $campus = $this->campus();
        $bot = $this->bot($campus, ['content_source' => 'pool', 'min_gap_minutes' => 1]);
        $this->template($bot, '今天食堂的新窗口', '一食堂二楼新开了一个窗口，${campus}的同学们去试了吗？味道比想象中好，排队也不久。');
        $this->template($bot, '图书馆自习攻略', '期末临近，${campus}图书馆四楼靠窗的位置最安静，建议早上八点前到，插座也充足。

');

        $this->artisan('robot:post-bots')->assertExitCode(0);

        $post = CommunityPost::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame('今天食堂的新窗口', $post->title);
        $this->assertSame('guide', $post->category_code);
        $this->assertSame('published', $post->status);
        $this->assertSame($campus->id, $post->campus_id);
        $author = User::query()->findOrFail($post->user_id);
        $this->assertTrue($author->is_bot);
        $this->assertSame('发布科技大学小助手', $author->nickname);
        $this->assertTrue(CommunityPostVersion::query()->where('community_post_id', $post->id)->exists());

        $bot->refresh();
        $this->assertSame(1, $bot->posted_today);
        $this->assertNotNull($bot->last_posted_at);
        $this->assertSame(1, $bot->templates()->whereNotNull('used_at')->count());
        $this->assertDatabaseHas('robot_post_bot_logs', [
            'robot_post_bot_id' => $bot->id,
            'trigger' => 'scheduled',
            'status' => 'success',
            'content_source' => 'pool',
            'title' => '今天食堂的新窗口',
            'community_post_id' => $post->id,
            'error' => null,
        ]);

        $this->travel(2)->minutes();
        $this->artisan('robot:post-bots')->assertExitCode(0);
        $this->assertSame(2, CommunityPost::query()->where('category_code', 'guide')->count());
        $this->assertSame(2, $bot->refresh()->templates()->whereNotNull('used_at')->count());
    }

    public function test_bot_publishes_multiple_posts_per_tick_and_respects_daily_limit(): void
    {
        $campus = $this->campus();
        $bot = $this->bot($campus, ['content_source' => 'pool', 'posts_per_day' => 100, 'posts_per_run' => 3, 'min_gap_minutes' => 1]);
        foreach ([1, 2, 3, 4] as $index) {
            $this->template($bot, '批量发帖模板'.$index, '这是用于验证每分钟批量发帖的正文内容，第'.$index.'条，长度满足要求。');
        }

        $this->artisan('robot:post-bots')->assertExitCode(0);

        $this->assertSame(3, CommunityPost::query()->count(), '一次调度发布 3 条');
        $this->assertSame(3, CommunityPost::query()->where('status', 'published')->count(), '批量帖子均自动通过审核上线');
        $this->assertSame(3, CommunityPost::query()->distinct()->count('title'));
        $this->assertSame(3, $bot->refresh()->posted_today);

        $bot->update(['posts_per_day' => 4]);
        $this->travel(2)->minutes();
        $this->artisan('robot:post-bots')->assertExitCode(0);
        $this->assertSame(4, CommunityPost::query()->count(), '每日剩余额度只允许再发 1 条');

        $this->travel(2)->minutes();
        $this->artisan('robot:post-bots')->assertExitCode(0);
        $this->assertSame(4, CommunityPost::query()->count(), '达到每日上限后停止');

        // 模板用完后按最久未使用轮换，不能一直重复同一条模板。
        $bot->update(['posts_per_day' => 100]);
        $this->travel(2)->minutes();
        $this->artisan('robot:post-bots')->assertExitCode(0);
        $latestTitles = CommunityPost::query()->orderByDesc('id')->limit(3)->pluck('title');
        $this->assertCount(3, $latestTitles->unique(), '同一批次内模板不重复');
    }

    public function test_bot_respects_daily_limit_and_active_window(): void
    {
        $campus = $this->campus();
        $bot = $this->bot($campus, ['content_source' => 'pool', 'posts_per_day' => 1, 'min_gap_minutes' => 1]);
        $this->template($bot, '限量帖子一', '这是发帖机器人用于验证每日上限的第一条正文内容，长度足够。');
        $this->template($bot, '限量帖子二', '这是发帖机器人用于验证每日上限的第二条正文内容，长度足够。');

        $this->artisan('robot:post-bots')->assertExitCode(0);
        $this->travel(2)->minutes();
        $this->artisan('robot:post-bots')->assertExitCode(0);
        $this->assertSame(1, CommunityPost::query()->count(), '达到每日上限后不再发布');

        $bot->update(['posts_per_day' => 5, 'active_start' => '00:00', 'active_end' => '00:01']);
        $this->artisan('robot:post-bots')->assertExitCode(0);
        $this->assertSame(1, CommunityPost::query()->count(), '不在活跃时段内不发布');
    }

    public function test_history_bot_reposts_popular_post_and_skips_duplicates(): void
    {
        $campus = $this->campus();
        $author = User::query()->create(['campus_id' => $campus->id, 'nickname' => '原帖作者', 'status' => 'active']);
        CommunityPost::query()->create([
            'campus_id' => $campus->id, 'user_id' => $author->id, 'title' => '校园跑步路线推荐',
            'content' => '围绕操场三圈再绕湖一圈，风景很好，适合傍晚跑步。', 'category_code' => 'guide',
            'status' => 'published', 'published_at' => now()->subDays(10), 'like_count' => 30,
            'comment_count' => 2, 'favorite_count' => 1, 'idempotency_key_hash' => hash('sha256', 'history-source'),
        ]);
        $bot = $this->bot($campus, ['content_source' => 'history', 'min_gap_minutes' => 1, 'history_min_likes' => 10]);

        $this->artisan('robot:post-bots')->assertExitCode(0);
        $this->assertSame(2, CommunityPost::query()->count());
        $this->assertSame('校园跑步路线推荐', CommunityPost::query()->orderByDesc('id')->value('title'));

        $this->travel(2)->minutes();
        $this->artisan('robot:post-bots')->assertExitCode(0);
        $this->assertSame(2, CommunityPost::query()->count(), '同一历史帖子不重复搬运');
        $this->assertNotNull($bot->refresh()->last_error);
    }

    public function test_ai_bot_publishes_generated_post(): void
    {
        config()->set('services.robot_ai', ['base_url' => 'https://ai.example.com/v1', 'api_key' => 'ai-secret', 'model' => 'demo-model']);
        Http::fake([
            'https://ai.example.com/v1/chat/completions' => Http::response(['choices' => [[
                'message' => ['content' => '{"title":"图书馆占座小技巧","content":"期末周图书馆座位紧张，建议先在小程序里查看空位，再错峰前往。"}'],
            ]]]),
        ]);
        $campus = $this->campus();
        $bot = $this->bot($campus, ['content_source' => 'ai', 'min_gap_minutes' => 1]);

        $this->artisan('robot:post-bots')->assertExitCode(0);
        $this->assertSame('图书馆占座小技巧', CommunityPost::query()->orderByDesc('id')->value('title'));
        $this->assertNull($bot->refresh()->last_error);
    }

    public function test_ai_bot_skips_duplicate_titles_and_publishes_next_candidate(): void
    {
        config()->set('services.robot_ai', ['base_url' => 'https://ai.example.com/v1', 'api_key' => 'ai-secret', 'model' => 'demo-model']);
        Http::fake([
            'https://ai.example.com/v1/chat/completions' => Http::response(['choices' => [[
                'message' => ['content' => json_encode(['items' => [
                    ['title' => '图书馆占座小技巧', 'content' => '重复标题的正文内容，长度需要满足社区发帖要求。'],
                    ['title' => '图书馆闭馆前的自习安排', 'content' => '闭馆前一小时人少安静，适合整理笔记和复盘当天的课程。'],
                ]], JSON_UNESCAPED_UNICODE)],
            ]]]),
        ]);
        $campus = $this->campus();
        $author = User::query()->create(['campus_id' => $campus->id, 'nickname' => '校园小助手', 'status' => 'active', 'is_bot' => true]);
        CommunityPost::query()->create([
            'campus_id' => $campus->id, 'user_id' => $author->id, 'title' => '图书馆占座小技巧',
            'content' => '这是此前已经发布过的同标题帖子正文，用于验证去重逻辑。', 'category_code' => 'guide',
            'status' => 'published', 'published_at' => now()->subDay(), 'idempotency_key_hash' => hash('sha256', 'ai-dup'),
        ]);
        $bot = $this->bot($campus, ['content_source' => 'ai', 'author_user_id' => $author->id, 'min_gap_minutes' => 1]);

        $this->artisan('robot:post-bots')->assertExitCode(0);

        $this->assertSame(2, CommunityPost::query()->count());
        $this->assertSame('图书馆闭馆前的自习安排', CommunityPost::query()->orderByDesc('id')->value('title'));
        $this->assertNull($bot->refresh()->last_error);
    }

    public function test_ai_bot_does_not_publish_when_all_candidates_are_duplicates(): void
    {
        config()->set('services.robot_ai', ['base_url' => 'https://ai.example.com/v1', 'api_key' => 'ai-secret', 'model' => 'demo-model']);
        Http::fake([
            'https://ai.example.com/v1/chat/completions' => Http::response(['choices' => [[
                'message' => ['content' => json_encode(['items' => [
                    ['title' => '图书馆占座小技巧', 'content' => '重复标题的正文内容，长度需要满足社区发帖要求。'],
                    ['title' => '图书馆占座小技巧 ', 'content' => '仅空格差异的重复标题，也应被过滤。'],
                ]], JSON_UNESCAPED_UNICODE)],
            ]]]),
        ]);
        $campus = $this->campus();
        $author = User::query()->create(['campus_id' => $campus->id, 'nickname' => '校园小助手', 'status' => 'active', 'is_bot' => true]);
        CommunityPost::query()->create([
            'campus_id' => $campus->id, 'user_id' => $author->id, 'title' => '图书馆占座小技巧',
            'content' => '这是此前已经发布过的同标题帖子正文，用于验证去重逻辑。', 'category_code' => 'guide',
            'status' => 'published', 'published_at' => now()->subDay(), 'idempotency_key_hash' => hash('sha256', 'ai-dup-all'),
        ]);
        $bot = $this->bot($campus, ['content_source' => 'ai', 'author_user_id' => $author->id, 'min_gap_minutes' => 1]);

        $this->artisan('robot:post-bots')->assertExitCode(0);

        $this->assertSame(1, CommunityPost::query()->count(), '全部候选重复时不发布新帖');
        $this->assertStringContainsString('不重复', (string) $bot->refresh()->last_error);
    }

    public function test_ai_bot_records_upstream_failure_without_publishing(): void
    {
        config()->set('services.robot_ai', ['base_url' => 'https://ai.example.com/v1', 'api_key' => 'ai-secret', 'model' => 'demo-model']);
        Http::fake(['https://ai.example.com/v1/chat/completions' => Http::response(['error' => 'upstream'], 502)]);
        $bot = $this->bot($this->campus(), ['content_source' => 'ai']);

        $this->artisan('robot:post-bots')->assertExitCode(0);
        $this->assertSame(0, CommunityPost::query()->count());
        $this->assertStringContainsString('AI 返回异常', (string) $bot->refresh()->last_error);
        $log = $bot->logs()->sole();
        $this->assertSame('scheduled', $log->trigger);
        $this->assertSame('failed', $log->status);
        $this->assertSame('ai', $log->content_source);
        $this->assertStringContainsString('AI 返回异常', (string) $log->error);
    }

    public function test_admin_can_review_and_filter_publish_logs(): void
    {
        [, $token] = $this->adminWithPermissions('post-bot-logs', ['robot.view', 'robot.settings_manage']);
        AdminSession::query()->whereNull('revoked_at')->update(['verified_at' => now()->subHours(13)]);
        $this->verify($token);
        $campus = $this->campus();
        $bot = $this->bot($campus, [
            'content_source' => 'pool', 'active_start' => '00:00', 'active_end' => '00:00',
        ]);
        $otherBot = $this->bot($campus, ['name' => '其他发帖机器人', 'enabled' => false]);
        $otherBot->logs()->create(['trigger' => 'scheduled', 'status' => 'success', 'content_source' => 'pool']);

        $this->artisan('robot:post-bots')->assertExitCode(0);
        $this->assertDatabaseHas('robot_post_bot_logs', [
            'robot_post_bot_id' => $bot->id,
            'trigger' => 'scheduled',
            'status' => 'failed',
            'community_post_id' => null,
        ]);

        $this->template($bot, '日志联动测试标题', '这是用于验证手动发布日志与后台查询联动的正文内容，长度足够。');
        $postId = $this->withToken($token)->postJson('/api/v1/admin/robot/post-bots/'.$bot->public_id.'/publish')
            ->assertOk()->json('data.post_id');

        $this->withToken($token)->getJson('/api/v1/admin/robot/post-bots/'.$bot->public_id.'/logs?page_size=1')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.pagination.last_page', 2)
            ->assertJsonPath('data.items.0.trigger', 'manual')
            ->assertJsonPath('data.items.0.status', 'success')
            ->assertJsonPath('data.items.0.title', '日志联动测试标题')
            ->assertJsonPath('data.items.0.post_id', $postId);

        $failed = $this->withToken($token)->getJson('/api/v1/admin/robot/post-bots/'.$bot->public_id.'/logs?status=failed')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.trigger', 'scheduled')
            ->assertJsonPath('data.items.0.status', 'failed')
            ->assertJsonPath('data.items.0.post_id', null)
            ->json('data.items.0');
        $this->assertStringContainsString('没有可用的内容来源', (string) $failed['error']);

        $this->withToken($token)->getJson('/api/v1/admin/robot/post-bots/'.$bot->public_id.'/logs?status=invalid')
            ->assertStatus(422);
    }

    public function test_admin_can_crud_bot_templates_and_publish_now(): void
    {
        [$admin, $token] = $this->adminWithPermissions('post-bot-admin', ['robot.view', 'robot.settings_manage']);
        AdminSession::query()->whereNull('revoked_at')->update(['verified_at' => now()->subHours(13)]);
        $this->verify($token);
        $campus = $this->campus();

        $created = $this->withToken($token)->postJson('/api/v1/admin/robot/post-bots', [
            'name' => '活跃度小助手', 'enabled' => true, 'campus_id' => $campus->public_id,
            'category_code' => 'experience', 'content_source' => 'pool', 'posts_per_day' => 3,
            'posts_per_run' => 3,
            'active_start' => '08:00', 'active_end' => '22:00', 'min_gap_minutes' => 60,
            'active_weekdays' => [1, 2, 3, 4, 5, 6, 7],
        ])->assertOk()->json('data');
        $this->assertSame('活跃度小助手', $created['name']);
        $this->assertSame(3, $created['posts_per_day']);
        $this->assertSame(3, $created['posts_per_run']);

        $botId = $created['id'];
        $template = $this->withToken($token)->postJson('/api/v1/admin/robot/post-bots/'.$botId.'/templates', [
            'title' => '模板标题测试', 'content' => '模板正文内容，长度需要超过十个字符才能通过校验。',
        ])->assertOk()->json('data');
        $this->withToken($token)->getJson('/api/v1/admin/robot/post-bots/'.$botId.'/templates')
            ->assertOk()->assertJsonCount(1, 'data.items');

        $this->withToken($token)->postJson('/api/v1/admin/robot/post-bots/'.$botId.'/publish')
            ->assertOk()->assertJsonPath('data.title', '模板标题测试');
        $this->assertSame(1, CommunityPost::query()->count());

        $this->withToken($token)->deleteJson('/api/v1/admin/robot/post-bots/'.$botId.'/templates/'.$template['id'])->assertOk();
        $this->withToken($token)->patchJson('/api/v1/admin/robot/post-bots/'.$botId.'/status', ['enabled' => false])
            ->assertOk()->assertJsonPath('data.enabled', false);
        $this->withToken($token)->deleteJson('/api/v1/admin/robot/post-bots/'.$botId)->assertOk();
        $this->assertSoftDeleted('robot_post_bots', ['public_id' => $botId]);
        $this->assertTrue((bool) $admin->id);
    }

    public function test_admin_can_duplicate_post_bot_with_templates(): void
    {
        [, $token] = $this->adminWithPermissions('post-bot-copy', ['robot.view', 'robot.settings_manage']);
        AdminSession::query()->whereNull('revoked_at')->update(['verified_at' => now()->subHours(13)]);
        $this->verify($token);
        $campus = $this->campus();

        $created = $this->withToken($token)->postJson('/api/v1/admin/robot/post-bots', [
            'name' => '待复制发帖机器人', 'enabled' => true, 'campus_id' => $campus->public_id,
            'category_code' => 'experience', 'content_source' => 'pool', 'posts_per_day' => 3,
            'posts_per_run' => 1,
            'active_start' => '08:00', 'active_end' => '22:00', 'min_gap_minutes' => 60,
            'active_weekdays' => [1, 2, 3, 4, 5, 6, 7],
        ])->assertOk()->json('data');
        $this->withToken($token)->postJson('/api/v1/admin/robot/post-bots/'.$created['id'].'/templates', [
            'title' => '复制模板标题', 'content' => '复制模板正文内容，长度需要超过十个字符才能通过校验。',
        ])->assertOk();

        $copy = $this->withToken($token)->postJson('/api/v1/admin/robot/post-bots/'.$created['id'].'/duplicate', [
            'name' => '待复制发帖机器人副本',
        ])->assertCreated()
            ->assertJsonPath('data.name', '待复制发帖机器人副本')
            ->assertJsonPath('data.enabled', false)
            ->json('data');

        $this->withToken($token)->getJson('/api/v1/admin/robot/post-bots/'.$copy['id'].'/templates')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.title', '复制模板标题');
        $this->assertDatabaseCount('robot_post_templates', 2);
    }

    public function test_admin_can_ai_generate_preview_and_bulk_import_pool_templates(): void
    {
        config()->set('services.robot_ai', ['base_url' => 'https://ai.example.com/v1', 'api_key' => 'ai-secret', 'model' => 'demo-model']);
        $payload = ['items' => [
            ['title' => '食堂新窗口探店', 'content' => '一食堂二楼新开的窗口排队不长，番茄牛腩面分量足，价格也友好。'],
            ['title' => '图书馆自习座位攻略', 'content' => '期末周座位紧张，建议早上八点前到四楼靠窗，插座多也更安静。'],
        ]];
        Http::fake([
            'https://ai.example.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => json_encode($payload, JSON_UNESCAPED_UNICODE)]]],
            ]),
        ]);
        [, $token] = $this->adminWithPermissions('post-bot-ai', ['robot.view', 'robot.settings_manage']);
        AdminSession::query()->whereNull('revoked_at')->update(['verified_at' => now()->subHours(13)]);
        $this->verify($token);
        $bot = $this->bot($this->campus());

        $items = $this->withToken($token)->postJson('/api/v1/admin/robot/post-bots/'.$bot->public_id.'/templates/ai-generate', [
            'count' => 2,
            'instruction' => '围绕食堂和图书馆',
        ])->assertOk()->assertJsonCount(2, 'data.items')->json('data.items');
        $this->assertSame(0, $bot->templates()->count(), 'AI 生成仅返回预览，不直接落库');

        $this->withToken($token)->postJson('/api/v1/admin/robot/post-bots/'.$bot->public_id.'/templates/bulk', [
            'items' => [$items[0], $items[1]],
        ])->assertCreated()->assertJsonCount(2, 'data.items');
        $this->assertSame(2, $bot->templates()->where('enabled', true)->count());
        $this->assertDatabaseHas('operation_logs', ['action' => 'robot.post_template.bulk_create']);

        $this->withToken($token)->postJson('/api/v1/admin/robot/post-bots/'.$bot->public_id.'/templates/bulk', [
            'items' => [$items[0], $items[1]],
        ])->assertStatus(422)->assertJsonPath('code', 'ROBOT_AI_TEMPLATES_DUPLICATED');
        $this->assertSame(2, $bot->templates()->count(), '重复标题不重复导入帖子池');
    }

    public function test_admin_ai_generation_avoids_pool_titles_and_filters_near_duplicates(): void
    {
        config()->set('services.robot_ai', ['base_url' => 'https://ai.example.com/v1', 'api_key' => 'ai-secret', 'model' => 'demo-model']);
        $requests = [];
        Http::fake([
            'https://ai.example.com/v1/chat/completions' => function ($request) use (&$requests) {
                $requests[] = $request->data();

                return Http::response(['choices' => [['message' => ['content' => json_encode(['items' => [
                    ['title' => '图书馆占座小技巧', 'content' => '图书馆座位紧张的时候，可以提前看一下空位再去，避开高峰期体验会好一些。'],
                    ['title' => '图书馆抢座小技巧，亲测有效！', 'content' => '图书馆座位紧张的时候，可以提前看一下空位再去，避开高峰期体验会好一些。'],
                    ['title' => '食堂新窗口探店', 'content' => '一食堂二楼新开了一个窗口，菜品不算多，分量和价格都比较适合学生，饭点人会多一些。'],
                    ['title' => '食堂新窗口探店体验', 'content' => '另一条内容完全不同的正文，用来验证标题高度相似时会被过滤掉，不会写进候选列表。'],
                    ['title' => '社团招新怎么选', 'content' => '社团招新时可以先去体验一次活动，看看时间安排和氛围是否适合自己，再决定要不要报名。'],
                ]], JSON_UNESCAPED_UNICODE)]]]]);
            },
        ]);
        [, $token] = $this->adminWithPermissions('post-bot-ai-dup', ['robot.view', 'robot.settings_manage']);
        AdminSession::query()->whereNull('revoked_at')->update(['verified_at' => now()->subHours(13)]);
        $this->verify($token);
        $bot = $this->bot($this->campus());
        $bot->templates()->create([
            'title' => '图书馆占座小技巧',
            'content' => '帖子池已有内容，用于验证 AI 生成会避开已有标题。',
            'enabled' => true,
            'sort' => 0,
        ]);

        $items = $this->withToken($token)->postJson('/api/v1/admin/robot/post-bots/'.$bot->public_id.'/templates/ai-generate', [
            'count' => 5,
        ])->assertOk()->json('data.items');

        $this->assertSame(['食堂新窗口探店', '社团招新怎么选'], array_column($items, 'title'), '已有标题、近似标题和重复正文都应被过滤');

        $prompt = json_encode($requests[0]['messages'] ?? [], JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('图书馆占座小技巧', $prompt, '帖子池已有标题应进入避让清单');
        $this->assertStringContainsString('实训、实习、兼职等单一主题最多出现一条', $prompt);
        $this->assertStringContainsString('禁止使用', $prompt);
    }

    public function test_ai_single_post_rotates_angle_between_runs_in_same_day(): void
    {
        config()->set('services.robot_ai', ['base_url' => 'https://ai.example.com/v1', 'api_key' => 'ai-secret', 'model' => 'demo-model']);
        $prompts = [];
        Http::fake([
            'https://ai.example.com/v1/chat/completions' => function ($request) use (&$prompts) {
                $payload = $request->data();
                $prompts[] = (string) ($payload['messages'][1]['content'] ?? '');
                $index = count($prompts);

                return Http::response(['choices' => [['message' => ['content' => json_encode([
                    'title' => '角度轮换测试帖子'.$index,
                    'content' => '这是用于验证单条生成时角度会随当日已发数量轮换的正文，第'.$index.'条，长度满足社区发帖要求。',
                ], JSON_UNESCAPED_UNICODE)]]]]);
            },
        ]);
        $bot = $this->bot($this->campus(), ['content_source' => 'ai']);
        $service = app(RobotPostAiService::class);

        $bot->forceFill(['posted_date' => now()->toDateString(), 'posted_today' => 0])->save();
        $service->generate($bot, 1);
        $bot->forceFill(['posted_today' => 1])->save();
        $service->generate($bot, 1);

        $this->assertCount(2, $prompts);
        $this->assertNotSame('', $this->firstAngleLine($prompts[0]));
        $this->assertNotSame(
            $this->firstAngleLine($prompts[0]),
            $this->firstAngleLine($prompts[1]),
            '同一天连续生成单条帖子也要轮换主题角度，不能总是实训',
        );
    }

    public function test_ai_generation_reports_missing_configuration_without_calling_upstream(): void
    {
        config()->set('services.robot_ai', ['base_url' => '', 'api_key' => '', 'model' => '']);
        Http::fake();
        [, $token] = $this->adminWithPermissions('post-bot-ai-empty', ['robot.view', 'robot.settings_manage']);
        AdminSession::query()->whereNull('revoked_at')->update(['verified_at' => now()->subHours(13)]);
        $this->verify($token);
        $bot = $this->bot($this->campus());

        $this->withToken($token)->postJson('/api/v1/admin/robot/post-bots/'.$bot->public_id.'/templates/ai-generate', ['count' => 3])
            ->assertStatus(422)
            ->assertJsonPath('code', 'ROBOT_AI_GENERATE_FAILED');
        Http::assertNothingSent();
        $this->assertSame(0, $bot->templates()->count());
    }

    private function firstAngleLine(string $prompt): string
    {
        return preg_match('/【逐条角度】[^\n]*\n1\. ([^\n]+)/u', $prompt, $matches) === 1 ? trim($matches[1]) : '';
    }

    private function campus(): Campus
    {
        return Campus::query()->firstOrCreate(
            ['code' => 'post-bot-campus'],
            ['name' => '发布科技大学', 'status' => 'active', 'catalog_type' => 'manual', 'catalog_status' => 'manual'],
        );
    }

    /** @param array<string, mixed> $overrides */
    private function bot(Campus $campus, array $overrides = []): RobotPostBot
    {
        return RobotPostBot::query()->create(array_merge([
            'name' => '发帖测试机器人', 'enabled' => true, 'campus_id' => $campus->id,
            'category_code' => 'guide', 'content_source' => 'pool', 'posts_per_day' => 5,
            'active_weekdays' => [1, 2, 3, 4, 5, 6, 7], 'active_start' => '00:00', 'active_end' => '23:59',
            'min_gap_minutes' => 1, 'history_min_likes' => 0,
            'created_by_admin_id' => $this->adminUser->id,
        ], $overrides));
    }

    private function template(RobotPostBot $bot, string $title, string $content): void
    {
        $bot->templates()->create(['title' => $title, 'content' => $content, 'enabled' => true, 'sort' => 0]);
    }

    private function verify(string $token): void
    {
        $this->withToken($token)->postJson('/api/v1/admin/auth/verify', ['password' => 'AdminPassword12345!'])->assertOk();
    }

    /** @param array<int, string> $permissions @return array{AdminUser, string} */
    private function adminWithPermissions(string $account, array $permissions): array
    {
        $admin = AdminUser::query()->create([
            'account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!', 'status' => 'active',
        ]);
        $role = Role::query()->create(['code' => $account.'-role', 'name' => $account, 'system_role' => false]);
        $role->permissions()->attach(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $admin->roles()->attach($role->id);
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account, 'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');

        return [$admin, $token];
    }
}
