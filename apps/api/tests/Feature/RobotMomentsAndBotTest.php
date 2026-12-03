<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Permission;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Robot\Models\RobotWechatBotConfig;
use App\Modules\Robot\Services\RobotMomentConfigService;
use App\Modules\Robot\Services\RobotMomentDispatchService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
            ->assertJsonPath('data.template_config.images.0', 'https://example.com/fixed-moment.jpg')
            ->assertJsonPath('data.template_config.image_source', 'first')
            ->json('data');

        $this->withToken($token)->getJson('/api/v1/admin/robot/moments/configs')
            ->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $created['id'])
            ->assertJsonPath('data.items.0.template_config.images.0', 'https://example.com/fixed-moment.jpg')
            ->assertJsonPath('data.items.0.template_config.image_source', 'first');

        $copiedMoment = $this->withToken($token)->postJson('/api/v1/admin/robot/moments/configs/'.$created['id'].'/duplicate')
            ->assertCreated()
            ->assertJsonPath('data.enabled', false)
            ->assertJsonCount(1, 'data.moment_targets')
            ->json('data');
        $this->assertSame('朋友圈自动转发 · 副本', $copiedMoment['name']);
        $this->assertNotSame($created['moment_targets'][0]['target_id'], $copiedMoment['moment_targets'][0]['target_id']);
        $this->assertSame('https://example.com/fixed-moment.jpg', $copiedMoment['template_config']['images'][0]);
        $this->assertSame('first', $copiedMoment['template_config']['image_source']);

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
            'images' => [
                'https://waimai-1253859704.cos.ap-shanghai.myqcloud.com/images/cover.jpg',
                'https://example.com/cover.jpg',
            ],
        ], ['Idempotency-Key' => 'moment-send-key-123456'])->assertCreated()
            ->assertJsonPath('data.channel', 'moment')
            ->json('data');
        $this->assertSame('SUBMITTED', $sent['status']);

        $this->assertDatabaseHas('robot_message_requests', ['channel' => 'moment', 'wxid' => 'wxid_bot']);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://xp.vvbot.cc/api/wx/moments'
            && $request['images'] === [
                'http://waimai-1253859704.cos.ap-shanghai.myqcloud.com/images/cover.jpg',
                'https://example.com/cover.jpg',
            ]);

        $this->withToken($token)->getJson('/api/v1/admin/robot/moments/sent?device_id=dev-1&wxid=wxid_bot')
            ->assertOk()->assertJsonPath('data.count', 1)->assertJsonCount(1, 'data.items');

        $this->withToken($token)->deleteJson('/api/v1/admin/robot/moments/sent', [
            'device_id' => 'dev-1',
            'wxid' => 'wxid_bot',
            'sns_id' => 'sns-100',
        ])->assertOk();
    }

    public function test_moment_image_download_failure_is_definitive_failure(): void
    {
        [, $token] = $this->adminWithPermissions('moment-image-failure');
        $this->verify($token);
        config()->set('services.xp.api_key', 'xp-test-key');
        Http::fake([
            'https://xp.vvbot.cc/api/wx/moments' => Http::response([
                'code' => 500,
                'msg' => 'image download failed after 1 attempt',
                'data' => ['native_fallback_reason' => 'tls handshake failed host=waimai-1253859704.cos.ap-shanghai.myqcloud.com'],
            ], 500),
        ]);

        $this->withToken($token)->postJson('/api/v1/admin/robot/moments/send', [
            'device_id' => 'dev-1',
            'wxid' => 'wxid_bot',
            'text' => '图片下载失败测试',
            'images' => ['https://waimai-1253859704.cos.ap-shanghai.myqcloud.com/images/cover.jpg'],
        ], ['Idempotency-Key' => 'moment-image-failed-001'])->assertCreated()
            ->assertJsonPath('data.status', 'SUBMIT_FAILED')
            ->assertJsonPath('data.error_code', 'XP_SUBMIT_FAILED');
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
        $post = CommunityPost::query()->create([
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
        $versionId = DB::table('community_post_versions')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'community_post_id' => $post->id,
            'version_no' => 1,
            'title' => '新帖子标题',
            'content' => '新帖子内容',
            'review_status' => 'approved',
            'rule_snapshot' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $fileId = DB::table('uploaded_files')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'owner_user_id' => $user->id,
            'purpose' => 'community_post',
            'original_name' => 'cover.jpg',
            'extension' => 'jpg',
            'declared_mime' => 'image/jpeg',
            'detected_mime' => 'image/jpeg',
            'declared_size' => 1024,
            'actual_size' => 1024,
            'sha256' => hash('sha256', 'moment-cover'),
            'disk' => 'local',
            'quarantine_path' => 'quarantine/'.Str::ulid().'.jpg',
            'status' => 'clean',
            'idempotency_key_hash' => hash('sha256', 'moment-cover-file'),
            'ticket_expires_at' => now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('community_attachments')->insert([
            'community_post_version_id' => $versionId,
            'uploaded_file_id' => $fileId,
            'file_type' => 'image',
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $secondFileId = DB::table('uploaded_files')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'owner_user_id' => $user->id,
            'purpose' => 'community_post',
            'original_name' => 'cover-2.jpg',
            'extension' => 'jpg',
            'declared_mime' => 'image/jpeg',
            'detected_mime' => 'image/jpeg',
            'declared_size' => 1024,
            'actual_size' => 1024,
            'sha256' => hash('sha256', 'moment-cover-2'),
            'disk' => 'local',
            'quarantine_path' => 'quarantine/'.Str::ulid().'.jpg',
            'status' => 'clean',
            'idempotency_key_hash' => hash('sha256', 'moment-cover-file-2'),
            'ticket_expires_at' => now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('community_attachments')->insert([
            'community_post_version_id' => $versionId,
            'uploaded_file_id' => $secondFileId,
            'file_type' => 'image',
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $momentConfigs = app(RobotMomentConfigService::class);
        $allImages = $momentConfigs->momentImages(collect([$post->fresh()]), [
            'image_limit' => 9, 'images' => [], 'image_source' => 'all',
        ]);
        $firstImages = $momentConfigs->momentImages(collect([$post->fresh()]), [
            'image_limit' => 9, 'images' => [], 'image_source' => 'first',
        ]);
        $this->assertCount(2, $allImages);
        $this->assertCount(1, $firstImages);
        $this->assertSame($allImages[0], $firstImages[0]);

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

        // 入站事件必须来自已配置的机器人账号与设备，否则应被拒绝。
        RobotWechatBotConfig::query()->create([
            'name' => '入站回复机器人',
            'device_id' => 'dev-1',
            'wxid' => 'wxid_bot',
            'account_name' => '运营微信',
            'settings' => [],
        ]);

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

    public function test_wechat_bot_config_crud_and_default_switch(): void
    {
        [, $token] = $this->adminWithPermissions('bot-config-admin');
        $payload = [
            'name' => '校园号 A',
            'device_id' => 'dev-1',
            'device_name' => 'iPhone',
            'wxid' => 'wxid_bot',
            'account_name' => '运营微信',
            'account_type' => 'PERSONAL',
            'settings' => [
                'private_message' => ['msg_type' => 'text', 'message' => '你好，这里是校园助手。'],
                'broadcast' => ['msg_type' => 'text', 'message' => '群发默认内容'],
            ],
            'is_default' => true,
        ];

        $created = $this->withToken($token)->postJson('/api/v1/admin/robot/bot/configs', $payload)
            ->assertCreated()
            ->assertJsonPath('data.name', '校园号 A')
            ->assertJsonPath('data.is_default', true)
            ->assertJsonPath('data.settings.private_message.message', '你好，这里是校园助手。')
            ->assertJsonPath('data.settings.broadcast.message', '群发默认内容')
            ->json('data');

        $second = $this->withToken($token)->postJson('/api/v1/admin/robot/bot/configs', array_merge($payload, [
            'name' => '校园号 B',
        ]))->assertCreated()->json('data');

        $this->withToken($token)->getJson('/api/v1/admin/robot/bot/configs')
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.id', $second['id'])
            ->assertJsonPath('data.items.0.is_default', true);

        $this->withToken($token)->putJson('/api/v1/admin/robot/bot/configs/'.$created['id'], array_merge($payload, [
            'name' => '校园号 A2',
            'is_default' => false,
            'settings' => ['private_message' => ['msg_type' => 'image', 'image' => 'https://example.com/a.jpg']],
        ]))->assertOk()
            ->assertJsonPath('data.name', '校园号 A2')
            ->assertJsonPath('data.is_default', false)
            ->assertJsonPath('data.settings.private_message.msg_type', 'image');

        $this->withToken($token)->deleteJson('/api/v1/admin/robot/bot/configs/'.$created['id'])
            ->assertOk()
            ->assertJsonPath('data.deleted', true);
        $this->assertSoftDeleted('robot_wechat_bot_configs', ['public_id' => $created['id']]);

        // 删除后可以重新使用同一名称创建配置。
        $this->withToken($token)->postJson('/api/v1/admin/robot/bot/configs', array_merge($payload, [
            'name' => '校园号 A2',
            'is_default' => false,
        ]))->assertCreated()->assertJsonPath('data.name', '校园号 A2');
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
                'image_source' => 'first',
                'images' => ['https://example.com/fixed-moment.jpg'],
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
