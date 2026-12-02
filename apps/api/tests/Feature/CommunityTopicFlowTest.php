<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Community\Models\CommunityTopic;
use App\Modules\Community\Services\CommunityContentService;
use App\Modules\Settings\Models\SystemSettingDefinition;
use App\Modules\Settings\Services\PageDecorationService;
use App\Modules\Settings\Services\SystemSettingValidator;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CommunityTopicFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('s3');
    }

    public function test_admin_topic_crud_public_current_and_post_participation(): void
    {
        $admin = $this->admin('topic-admin', 'super_admin');
        $token = $this->login($admin);

        $created = $this->withToken($token)->postJson('/api/v1/admin/community/topics', [
            'title' => '#期末周的图书馆，你常坐哪一层？',
            'cover_url' => 'https://example.com/topic-cover.jpg',
            'avatars' => ['https://example.com/topic-avatar-1.jpg', 'https://example.com/topic-avatar-2.jpg'],
            'tag_text' => '今日话题',
            'subtitle' => '校园日常 · 逛学校',
            'category_code' => 'experience',
            'participant_base' => 28000,
            'status' => 'active',
            'sort_order' => 10,
        ])->assertCreated()->assertJsonPath('data.topic.title', '#期末周的图书馆，你常坐哪一层？')
            ->assertJsonPath('data.topic.participant_count', 28000);

        $topicId = $created->json('data.topic.id');
        $this->flushHeaders();
        $this->getJson('/api/v1/community/topics/current')
            ->assertOk()
            ->assertJsonPath('data.topic.id', $topicId)
            ->assertJsonPath('data.topic.participant_text', '2.8万人在聊')
            ->assertJsonPath('data.topic.avatars.0', 'https://example.com/topic-avatar-1.jpg')
            ->assertJsonPath('data.topic.category_label', '经验分享');

        $topic = CommunityTopic::query()->where('public_id', $topicId)->firstOrFail();
        $user = User::factory()->create(['status' => 'active']);
        $service = app(CommunityContentService::class);
        $post = $service->createPost($user, [
            'title' => '图书馆四楼靠窗位置真的绝了',
            'content' => '下午三点的光刚好落在桌上，带杯冰美式坐一下午，效率比在宿舍高太多。',
            'topic_id' => $topic->id,
        ], 'community-topic-participate-1');
        $service->reviewPost($admin, $post, ['decision' => 'approve', 'note' => '内容合规。']);

        $this->getJson('/api/v1/community/topics/current')
            ->assertOk()
            ->assertJsonPath('data.topic.participant_count', 28001);

        $this->withToken($token)->putJson("/api/v1/admin/community/topics/{$topicId}", [
            'title' => '期末周的图书馆，你常坐哪一层？',
            'tag_text' => '今日话题',
            'status' => 'ended',
        ])->assertOk()->assertJsonPath('data.topic.status', 'ended');

        $this->flushHeaders();
        $this->getJson('/api/v1/community/topics/current')->assertOk()->assertJsonPath('data.topic', null);

        $this->withToken($token)->deleteJson("/api/v1/admin/community/topics/{$topicId}")
            ->assertOk()->assertJsonPath('data.deleted', true);
        $this->assertDatabaseMissing('community_topics', ['public_id' => $topicId]);
    }

    public function test_decoration_supports_topic_sections_and_home_blueprint(): void
    {
        $config = app(PageDecorationService::class)->emptyConfig();
        $types = array_column($config['pages']['home']['sections'], 'type');
        $this->assertContains('today_topic', $types);
        $this->assertContains('category_grid', $types);
        $this->assertContains('hot_list', $types);

        $definition = SystemSettingDefinition::query()->where('setting_key', 'decoration.pages')->firstOrFail();
        $normalized = app(SystemSettingValidator::class)->validate($definition, [
            'schema_version' => 1,
            'pages' => [
                'home' => [
                    'name' => '首页',
                    'sections' => [
                        [
                            'id' => 'sec-topic',
                            'type' => 'today_topic',
                            'enabled' => true,
                            'style' => [],
                            'props' => [
                                'data_source' => 'topic',
                                'tag_text' => '今日话题',
                                'title' => '话题标题',
                                'hot_text' => '2.8万人在聊',
                                'subtitle' => '校园日常',
                                'cover_url' => '',
                                'avatars' => ['https://example.com/avatar-1.jpg'],
                                'overlay_opacity' => 45,
                                'height_rpx' => 360,
                                'radius_rpx' => 24,
                                'show_avatars' => true,
                                'link_type' => 'community',
                                'link_value' => '',
                            ],
                        ],
                        [
                            'id' => 'sec-cats',
                            'type' => 'category_grid',
                            'enabled' => true,
                            'style' => [],
                            'props' => [
                                'columns' => 6,
                                'tile_size_rpx' => 96,
                                'radius_rpx' => 22,
                                'label_color' => '#3C4961',
                                'items' => [
                                    ['label' => '校园日常', 'mark' => '校', 'count_text' => '1.2k', 'tone' => 'green', 'icon_url' => '', 'link_type' => 'community', 'link_value' => ''],
                                ],
                            ],
                        ],
                        [
                            'id' => 'sec-hot',
                            'type' => 'hot_list',
                            'enabled' => true,
                            'style' => [],
                            'props' => [
                                'title' => '校园热榜',
                                'subtitle' => '',
                                'more_text' => '完整榜单',
                                'link_type' => 'community',
                                'link_value' => '',
                                'data_source' => 'manual',
                                'limit' => 4,
                                'show_heat' => true,
                                'items' => [
                                    ['title' => '榜单内容', 'tag_text' => '热', 'tag_tone' => 'red', 'heat_text' => '3.1w', 'link_type' => 'community', 'link_value' => ''],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $sections = $normalized['pages']['home']['sections'];
        $this->assertSame(['today_topic', 'category_grid', 'hot_list'], array_column($sections, 'type'));
        $this->assertSame('今日话题', $sections[0]['props']['tag_text']);
        $this->assertSame(['https://example.com/avatar-1.jpg'], $sections[0]['props']['avatars']);
        $this->assertSame('1.2k', $sections[1]['props']['items'][0]['count_text']);
        $this->assertSame('校园热榜', $sections[2]['props']['title']);
    }

    private function admin(string $account, string $role): AdminUser
    {
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => $account,
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', $role)->value('id'));

        return $admin;
    }

    private function login(AdminUser $admin): string
    {
        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $admin->account,
            'password' => 'StrongPassword123!',
        ])->assertOk()->json('data.access_token');
    }
}
