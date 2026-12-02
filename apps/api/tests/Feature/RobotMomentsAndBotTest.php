<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Permission;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Robot\Services\RobotMomentDispatchService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class RobotMomentsAndBotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_moment_config_crud_preview_manual_send_and_sent_list(): void
    {
        [, $token] = $this->adminWithPermissions('moment-admin');
        $this->verify($token);
        config()->set('services.xp.api_key', 'xp-test-key');
        Http::fake([
            'https://xp.vvbot.cc/api/wx/moments' => Http::response([
                'code' => 200,
                'data' => ['status' => 'initiated', 'sns_id' => 'sns-100', 'queued' => true],
            ]),
            'https://xp.vvbot.cc/api/wx/moments/mine*' => Http::response([
                'code' => 200,
                'data' => [
                    'account' => 'wxid_bot',
                    'count' => 1,
                    'moments' => [['sns_id' => 'sns-100', 'post_id' => 'p-1', 'create_time' => 1, 'text' => '你好', 'images' => []]],
                ],
            ]),
        ]);

        $created = $this->withToken($token)->postJson('/api/v1/admin/robot/moments/configs', $this->momentPayload())
            ->assertCreated()
            ->assertJsonPath('data.name', '朋友圈自动转发')
            ->assertJsonCount(1, 'data.moment_targets')
            ->json('data');

        $this->withToken($token)->getJson('/api/v1/admin/robot/moments/configs')
            ->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $created['id']);

        $this->withToken($token)->patchJson('/api/v1/admin/robot/moments/configs/'.$created['id'].'/status', ['enabled' => false])
            ->assertOk()->assertJsonPath('data.enabled', false);

        $this->withToken($token)->postJson('/api/v1/admin/robot/moments/preview', [
            'filter_rules' => $this->momentPayload()['filter_rules'],
            'template_config' => $this->momentPayload()['template_config'],
        ])->assertOk()->assertJsonPath('data.content_count', 0)->assertJsonStructure(['data' => ['message', 'images']]);

        $sent = $this->withToken($token)->postJson('/api/v1/admin/robot/moments/send', [
            'device_id' => 'dev-1',
            'wxid' => 'wxid_bot',
            'text' => '手动发圈内容',
            'images' => ['https://example.com/cover.jpg'],
        ], ['Idempotency-Key' => 'moment-send-key-123456'])->assertCreated()
            ->assertJsonPath('data.channel', 'moment')
            ->json('data');
        $this->assertSame('SUBMITTED', $sent['status']);

        $this->assertDatabaseHas('robot_message_requests', ['channel' => 'moment', 'wxid' => 'wxid_bot']);

        $this->withToken($token)->getJson('/api/v1/admin/robot/moments/sent?device_id=dev-1&wxid=wxid_bot')
            ->assertOk()->assertJsonPath('data.count', 1)->assertJsonCount(1, 'data.items');

        $this->withToken($token)->deleteJson('/api/v1/admin/robot/moments/sent', [
            'device_id' => 'dev-1',
            'wxid' => 'wxid_bot',
            'sns_id' => 'sns-100',
        ])->assertOk();
    }

    public function test_auto_moment_dispatch_forwards_new_post_once(): void
    {
        [, $token] = $this->adminWithPermissions('moment-dispatch');
        $this->verify($token);
        config()->set('services.xp.api_key', 'xp-test-key');
        Http::fake([
            'https://xp.vvbot.cc/api/wx/moments' => Http::response([
                'code' => 200,
                'data' => ['status' => 'initiated', 'sns_id' => 'sns-auto', 'queued' => true],
            ]),
        ]);

        $campus = Campus::query()->create([
            'code' => 'moment-campus', 'name' => '朋友圈测试大学', 'status' => 'active',
            'catalog_type' => 'manual', 'catalog_status' => 'manual',
        ]);
        $user = User::query()->create([
            'public_id' => (string) Str::ulid(), 'nickname' => '发布者', 'phone' => '13800001111',
        ]);
        CommunityPost::query()->create([
            'public_id' => (string) Str::ulid(),
            'campus_id' => $campus->id,
            'user_id' => $user->id,
            'title' => '新帖子标题',
            'content' => '新帖子内容',
            'category_code' => 'guide',
            'visibility' => 'public',
            'status' => 'published',
            'published_version_no' => 1,
            'published_at' => now()->subMinute(),
            'idempotency_key_hash' => hash('sha256', 'moment-post-1'),
        ]);

        $payload = $this->momentPayload('自动发圈配置');
        $payload['filter_rules']['campus_id'] = null;
        $payload['filter_rules']['categories'] = [];
        $created = $this->withToken($token)->postJson('/api/v1/admin/robot/moments/configs', $payload)
            ->assertCreated()->json('data');

        $result = app(RobotMomentDispatchService::class)->dispatchDue($created['id']);
        $this->assertSame(1, $result['dispatched']);
        $this->assertDatabaseHas('robot_message_requests', ['channel' => 'moment', 'trigger_type' => 'AUTO_MOMENT']);
        $this->assertDatabaseHas('robot_moment_logs', ['status' => 'success', 'content_type' => 'community_post']);

        $again = app(RobotMomentDispatchService::class)->dispatchDue($created['id']);
        $this->assertSame(0, $again['dispatched']);
        $this->assertDatabaseCount('robot_message_requests', 1);
    }

    public function test_reply_rule_and_inbound_webhook_replies_once(): void
    {
        [, $token] = $this->adminWithPermissions('reply-admin');
        $this->verify($token);
        config()->set('services.xp.api_key', 'xp-test-key');
        Http::fake([
            'https://xp.vvbot.cc/api/msg/send-group' => Http::response([
                'code' => 200,
                'data' => ['cmd_id' => 'cmd-reply-1', 'status' => 'QUEUED'],
            ]),
        ]);

        $this->withToken($token)->postJson('/api/v1/admin/robot/bot/reply-rules', [
            'name' => '欢迎语',
            'enabled' => true,
            'match_type' => 'contains',
            'keyword' => '你好',
            'reply_content' => '您好，这里是校园助手。',
            'priority' => 10,
            'is_fallback' => false,
        ])->assertCreated()->assertJsonPath('data.keyword', '你好');

        $webhook = $this->withToken($token)->getJson('/api/v1/admin/robot/bot/webhook')
            ->assertOk()->json('data');
        $this->assertNotEmpty($webhook['token']);

        $payload = [
            'event' => 'CHAT_MESSAGE',
            'data' => [
                'kind' => 'inbound_message',
                'msg_id' => 'msg-reply-1',
                'wxid' => 'wxid_bot',
                'device_id' => 'dev-1',
                'talker' => 'wxid_friend',
                'sender' => 'wxid_friend',
                'content' => '你好，在吗',
            ],
        ];
        $this->postJson('/api/v1/robot/xp/inbound?token='.$webhook['token'], $payload)
            ->assertOk()->assertJsonPath('data.matched', true)->assertJsonPath('data.status', 'success');
        $this->assertDatabaseHas('robot_reply_logs', ['msg_id' => 'msg-reply-1', 'status' => 'success']);

        $this->postJson('/api/v1/robot/xp/inbound?token='.$webhook['token'], $payload)
            ->assertOk()->assertJsonPath('data.status', 'duplicate');
        $this->postJson('/api/v1/robot/xp/inbound?token=wrong', $payload)->assertStatus(401);
        Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/api/msg/send-group')
            && ($request['to_user'] ?? null) === 'wxid_friend');
    }

    public function test_bot_friends_funnels_and_broadcast(): void
    {
        [, $token] = $this->adminWithPermissions('bot-admin');
        $this->verify($token);
        config()->set('services.xp.api_key', 'xp-test-key');
        Http::fake([
            'https://xp.vvbot.cc/api/wx/friends/requests*' => Http::response(['code' => 200, 'data' => ['requests' => [['encrypt_talker' => 'v3_x', 'wxid' => 'wxid_new']], 'count' => 1]]),
            'https://xp.vvbot.cc/api/wx/friends/accept' => Http::response(['code' => 200, 'data' => ['accepted' => true]]),
            'https://xp.vvbot.cc/api/wx/friends*' => Http::response(['code' => 200, 'data' => ['friends' => [['wxid' => 'wxid_friend', 'nickname' => '好友']], 'count' => 1]]),
            'https://xp.vvbot.cc/api/wx/friend-funnels*' => Http::response(['code' => 200, 'data' => ['rules' => [['id' => 1, 'name' => '欢迎']]]]),
            'https://xp.vvbot.cc/api/msg/send-group' => Http::response(['code' => 200, 'data' => ['cmd_id' => 'cmd-broadcast', 'status' => 'QUEUED']]),
        ]);

        $this->withToken($token)->getJson('/api/v1/admin/robot/bot/friends?device_id=dev-1&wxid=wxid_bot')
            ->assertOk()->assertJsonPath('data.count', 1)->assertJsonPath('data.items.0.wxid', 'wxid_friend');
        $this->withToken($token)->getJson('/api/v1/admin/robot/bot/friend-requests?device_id=dev-1&wxid=wxid_bot')
            ->assertOk()->assertJsonPath('data.count', 1);
        $this->withToken($token)->postJson('/api/v1/admin/robot/bot/friend-requests/accept', [
            'device_id' => 'dev-1', 'wxid' => 'wxid_bot', 'encrypt_talker' => 'v3_x',
        ])->assertOk()->assertJsonPath('data.accepted', true);

        $this->withToken($token)->getJson('/api/v1/admin/robot/bot/funnels?device_id=dev-1&wxid=wxid_bot')
            ->assertOk()->assertJsonCount(1, 'data.items');

        $this->withToken($token)->postJson('/api/v1/admin/robot/bot/funnels', [
            'device_id' => 'dev-1',
            'wxid' => 'wxid_bot',
            'name' => '扫码自动欢迎',
            'enabled' => true,
            'auto_accept' => true,
            'welcome_enabled' => true,
            'welcome_content' => '你好，欢迎加入。',
        ])->assertCreated();

        $broadcast = $this->withToken($token)->postJson('/api/v1/admin/robot/bot/broadcast', [
            'device_id' => 'dev-1',
            'wxid' => 'wxid_bot',
            'targets' => [
                ['target_type' => 'group', 'target_id' => 'group@chatroom', 'target_name' => '测试群'],
                ['target_type' => 'friend', 'target_id' => 'wxid_friend', 'target_name' => '好友'],
            ],
            'msg_type' => 'text',
            'message' => '群发内容',
        ], ['Idempotency-Key' => 'broadcast-key-123456'])->assertCreated()
            ->assertJsonCount(2, 'data.items')->json('data.items');
        $this->assertSame(['group', 'private'], array_column($broadcast, 'channel'));
    }

    /** @return array<string, mixed> */
    private function momentPayload(string $name = '朋友圈自动转发'): array
    {
        return [
            'name' => $name,
            'description' => '测试朋友圈转发',
            'enabled' => true,
            'filter_rules' => [
                'content_type' => 'community_post',
                'platforms' => [],
                'campus_id' => null,
                'categories' => [],
                'post_statuses' => ['published'],
                'aggregate_interval' => 1,
                'min_messages' => 1,
                'max_messages' => 10,
                'quiet_start' => null,
                'quiet_end' => null,
                'active_weekdays' => [1, 2, 3, 4, 5, 6, 7],
            ],
            'template_config' => [
                'template' => '${title}',
                'footer' => null,
                'keywords' => [],
                'content_max_length' => 200,
                'link_format' => 'url_link',
                'image_limit' => 9,
            ],
            'moment_targets' => [[
                'device_id' => 'dev-1',
                'device_name' => 'iPhone',
                'wxid' => 'wxid_bot',
                'account_name' => '运营微信',
            ]],
        ];
    }

    private function verify(string $token): void
    {
        $this->withToken($token)->postJson('/api/v1/admin/auth/verify', ['password' => 'AdminPassword12345!'])->assertOk();
    }

    /** @return array{AdminUser, string} */
    private function adminWithPermissions(string $account): array
    {
        $admin = AdminUser::query()->create([
            'account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!', 'status' => 'active',
        ]);
        $role = Role::query()->create(['code' => $account.'-role', 'name' => $account, 'system_role' => false]);
        $role->permissions()->attach(Permission::query()
            ->whereIn('code', ['robot.view', 'robot.settings_manage', 'robot.message_send'])
            ->pluck('id'));
        $admin->roles()->attach($role->id);

        return [$admin, $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account, 'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token')];
    }
}
