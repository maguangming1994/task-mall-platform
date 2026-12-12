<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\Campus\Models\DealerPurchaseOrder;
use App\Modules\Campus\Services\DealerReceiptPrintService;
use App\Modules\ExpressPickup\Models\ExpressPickupOrder;
use App\Modules\ExpressPickup\Services\ReceiptPrintService;
use App\Modules\ExpressPickup\Services\ReceiptTemplateService;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Settings\Services\PageDecorationService;
use App\Modules\Settings\Services\PageSchemeService;
use App\Modules\Settings\Services\SystemSettingService;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Services\StoreReceiptPrintService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class DecorationSchemeAndReceiptTest extends TestCase
{
    use RefreshDatabase;

    public function test_decoration_template_library_lists_and_applies_templates(): void
    {
        [, $token] = $this->admin('template-owner');

        $library = $this->withToken($token)->getJson('/api/v1/admin/decoration/templates')
            ->assertOk()
            ->json('data');
        $this->assertGreaterThanOrEqual(8, count($library['items']));
        $template = collect($library['items'])->firstWhere('page_key', 'home');
        $this->assertNotNull($template);
        $this->assertNotEmpty($template['page']['sections']);

        $applied = $this->withToken($token)->postJson(
            "/api/v1/admin/decoration/templates/{$template['id']}/apply",
            ['name' => '模板套用首页'],
        )->assertCreated()
            ->json('data.scheme');
        $this->assertSame('模板套用首页', $applied['name']);
        $this->assertSame('home', $applied['page_key']);
        $this->assertSame(
            array_column($template['page']['sections'], 'type'),
            array_column($applied['page']['sections'], 'type'),
        );
        $this->assertDatabaseHas('operation_logs', ['action' => 'page_scheme.create_from_template']);

        $updated = $this->withToken($token)->putJson(
            "/api/v1/admin/decoration/templates/{$template['id']}",
            [
                'name' => '模板改名',
                'description' => '更新后的模板说明',
                'tags' => ['自定义'],
                'accent' => '#123456',
                'page' => $template['page'],
            ],
        )->assertOk()->json('data.template');
        $this->assertSame('模板改名', $updated['name']);
        $this->assertSame(['自定义'], $updated['tags']);

        $reloaded = collect(
            $this->withToken($token)->getJson('/api/v1/admin/decoration/templates')->json('data.items'),
        )->firstWhere('id', $template['id']);
        $this->assertSame('模板改名', $reloaded['name']);
        $this->assertDatabaseHas('operation_logs', ['action' => 'page_template.update']);
    }

    public function test_scheme_overview_derives_defaults_and_activation_mirrors_live_pages(): void
    {
        [, $token] = $this->admin('scheme-owner');
        $this->publishLiveBanner($token);

        $overview = $this->withToken($token)->getJson('/api/v1/admin/decoration/schemes')
            ->assertOk()
            ->json('data');
        $this->assertSame(2, $overview['schema_version']);
        $this->assertCount(6, $overview['schemes']);
        $this->assertSame('default-home', $overview['pages']['all']['home']['h5']);
        $this->assertTrue($overview['schemes'][0]['derived']);
        $this->assertNull($overview['schemes'][0]['campus_id']);
        $this->assertNull($overview['schemes'][0]['campus_name']);
        $this->assertTrue($overview['schemes'][0]['active']['h5']);

        $schemeId = $this->withToken($token)->postJson('/api/v1/admin/decoration/schemes', [
            'name' => '国庆活动首页',
            'page_key' => 'home',
        ])->assertCreated()->json('data.scheme.id');

        $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$schemeId}", [
            'name' => '国庆活动首页',
            'page' => $this->richTextPage('国庆快乐'),
            'reason' => '保存国庆活动方案。',
        ])->assertOk();

        // 方案保存不影响线上，只有启用公众号渠道后才镜像到页面装修。
        $this->getJson('/api/v1/page-decoration')
            ->assertOk()
            ->assertJsonPath('data.pages.home.sections.0.type', 'banner');

        $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$schemeId}/channel", [
            'channel' => 'h5',
            'enabled' => true,
        ])->assertOk()
            ->assertJsonPath('data.pages.all.home.h5', $schemeId);

        $live = $this->getJson('/api/v1/page-decoration')->assertOk()->json('data');
        $this->assertSame('rich_text', $live['pages']['home']['sections'][0]['type']);
        $this->assertStringContainsString('国庆快乐', (string) $live['pages']['home']['sections'][0]['props']['html']);
        $this->assertCount(1, $live['pages']['home']['sections']);
        $this->assertDatabaseHas('operation_logs', ['action' => 'page_scheme.channel']);
    }

    public function test_home_page_supports_coupon_marquee_and_feature_cards(): void
    {
        [, $token] = $this->admin('scheme-sections');
        $schemeId = $this->createHomeScheme($token, '首页全量区块');

        $section = fn (string $id, string $type, array $props): array => [
            'id' => $id,
            'type' => $type,
            'enabled' => true,
            'style' => [],
            'props' => $props,
        ];
        $page = [
            'name' => '首页',
            'title' => '首页',
            'description' => '',
            'cover_url' => '',
            'background_color' => '',
            'background_url' => '',
            'sections' => [
                $section('sec-coupon', 'coupon', [
                    'title' => '优惠券',
                    'source' => 'manual',
                    'limit' => 3,
                    'items' => [[
                        'title' => '新人专享',
                        'value_text' => '¥10',
                        'condition' => '满 50 可用',
                        'button_text' => '立即领取',
                        'link_type' => 'products',
                    ]],
                ]),
                $section('sec-marquee', 'order_marquee', [
                    'icon_text' => '动',
                    'speed' => 3,
                    'items' => [['text' => '同学刚刚领取了任务']],
                ]),
                $section('sec-tabs', 'tab_nav', [
                    'sticky' => false,
                    'items' => [['label' => '全部', 'link_type' => 'tasks']],
                ]),
                $section('sec-brand', 'brand_card', [
                    'logo_text' => 'TM',
                    'name' => '任务商城',
                    'caption' => 'TASK',
                    'link_type' => 'none',
                ]),
                $section('sec-point', 'point_card', [
                    'points_label' => '我的积分',
                    'sign_button_text' => '每日签到',
                    'link_type' => 'assets',
                ]),
                $section('sec-recommend', 'recommendation_card', [
                    'section_title' => '今日推荐',
                    'section_subtitle' => '从一件简单的小事开始',
                    'title' => '完成新手任务',
                    'description' => '完善资料',
                    'tag' => '简单',
                    'reward_text' => '最高 +300 积分',
                    'time_text' => '约 3 分钟',
                    'icon_text' => '新',
                    'link_type' => 'tasks',
                ]),
                $section('sec-products', 'product_section', [
                    'section_title' => '精选兑换',
                    'section_subtitle' => '三种购买方式',
                    'cards' => [
                        ['id' => 'points-choice', 'eyebrow' => '积分好物', 'title' => '日常精选', 'price_text' => '积分兑换', 'tone' => 'blue', 'link_type' => 'products'],
                        ['id' => 'life-choice', 'eyebrow' => '限时推荐', 'title' => '生活补给', 'price_text' => '现金 / 积分', 'tone' => 'warm', 'link_type' => 'products'],
                    ],
                ]),
                $section('sec-trust', 'trust_card', [
                    'title' => '每一笔资产都有记录',
                    'description' => '积分来源清晰可查',
                    'link_type' => 'assets',
                ]),
            ],
        ];

        $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$schemeId}", [
            'name' => '首页全量区块',
            'page' => $page,
        ])->assertOk();

        $overview = $this->withToken($token)->getJson('/api/v1/admin/decoration/schemes')
            ->assertOk()
            ->json('data');
        $saved = collect($overview['schemes'])->firstWhere('id', $schemeId);
        $this->assertCount(8, $saved['page']['sections']);
        $this->assertSame('coupon', $saved['page']['sections'][0]['type']);
        $this->assertSame(3, $saved['page']['sections'][0]['props']['limit']);
        $this->assertSame('product_section', $saved['page']['sections'][6]['type']);
        $this->assertCount(2, $saved['page']['sections'][6]['props']['cards']);
    }

    public function test_secondary_decoration_feature_sections_can_be_saved_without_losing_props(): void
    {
        [, $token] = $this->admin('secondary-decoration-sections');
        $schemeId = $this->createHomeScheme($token, '第二版功能组件');
        $section = fn (string $type, array $props = []): array => [
            'id' => 'sec-'.$type,
            'type' => $type,
            'enabled' => true,
            'style' => [],
            'props' => $props,
        ];
        $page = $this->richTextPage('');
        $page['name'] = '第二版功能组件';
        $page['sections'] = [
            $section('identity_card', [
                'school_text' => '江西农业工程职业学院',
                'campus_text' => '校本部',
                'role_text' => '学生',
                'caption' => '切换校区',
                'show_switch' => true,
                'data_source' => 'current_user',
                'link_type' => 'none',
            ]),
            $section('circle_group', [
                'data_source' => 'manual',
                'items' => [['id' => 'circle-1', 'name' => '校园互助圈', 'members_text' => '1.2 万人', 'joined' => false, 'link_type' => 'community']],
            ]),
            $section('teamup_group', [
                'items' => [['title' => '周五晚自习搭子', 'tag_text' => '自习', 'joined' => 8, 'quota' => 12, 'deadline_text' => '今晚截止', 'link_type' => 'tasks']],
            ]),
            $section('service_grid', [
                'items' => [['label' => '代取快递', 'note' => '15 分钟送达', 'mark' => '取', 'tone' => 'green', 'link_type' => 'express_pickup']],
            ]),
            $section('stat_grid', [
                'items' => [['label' => '进行中任务', 'value' => '36', 'unit' => '个', 'link_type' => 'tasks']],
            ]),
            $section('provider_group', [
                'items' => [['name' => '李同学', 'meta_text' => '已完成 86 单', 'badges' => ['实名', '好评 98%'], 'price_text' => '¥15 起', 'link_type' => 'tasks']],
            ]),
            $section('channel_filter', [
                'primary_text' => '圈子动态 / 二手集市',
                'secondary_text' => '最新 / 当日热榜',
                'primary_active' => 0,
                'secondary_active' => 1,
                'link_type' => 'community',
            ]),
            $section('creator_group', [
                'items' => [['user_id' => 'user-1', 'name' => '麦麦大王', 'meta_text' => '校园博主', 'followers_text' => '1.2 万粉丝', 'followed' => false, 'link_type' => 'community']],
            ]),
            $section('certification_list', [
                'items' => [['label' => '学生认证', 'desc' => '认证后可接校园任务', 'status_text' => '去认证', 'icon_text' => '学', 'tone' => 'blue', 'link_type' => 'identity']],
            ]),
            $section('publish_entry_group', [
                'title' => '发布',
                'subtitle' => '选择你想发布的内容',
                'columns' => 2,
                'items' => [
                    ['label' => '发帖', 'desc' => '吐槽 / 表白 / 求助', 'icon_text' => '帖', 'badge' => '首发 +100', 'tone' => 'blue', 'link_type' => 'community_publish'],
                    ['label' => '有偿求助', 'desc' => '帮取 / 帮买 / 帮做', 'icon_text' => '帮', 'tone' => 'orange', 'link_type' => 'task_publish'],
                    ['label' => '闲置交易', 'desc' => '出闲置 / 求购宝贝', 'icon_text' => '闲', 'tone' => 'green', 'link_type' => 'second_hand_publish'],
                    ['label' => '发布组团', 'desc' => '找搭子 / 组局', 'icon_text' => '组', 'tone' => 'violet', 'link_type' => 'activity_publish'],
                ],
            ]),
            $section('price_card_group', [
                'items' => [['name' => '喂猫卡', 'price_text' => '¥39', 'unit_text' => '/ 3 次', 'desc' => '上门喂食', 'tag_text' => '热卖', 'link_type' => 'mall']],
            ]),
            $section('join_progress', [
                'data_source' => 'activities',
                'category' => 'study',
                'limit' => 4,
                'items' => [['label' => '周五晚自习搭子', 'joined' => 8, 'quota' => 12, 'deadline_text' => '今晚截止', 'link_type' => 'tasks']],
            ]),
            $section('badge_group', [
                'data_source' => 'manual',
                'items' => [['text' => '实名认证', 'tone' => 'green']],
            ]),
            $section('invite_banner', [
                'title' => '邀请好友',
                'subtitle' => '双方各得奖励',
                'button_text' => '立即邀请',
                'reward_text' => '已邀请 3 人',
                'data_source' => 'referral',
                'link_type' => 'referrals',
            ]),
        ];

        $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$schemeId}", [
            'name' => '第二版功能组件',
            'page' => $page,
        ])->assertOk();

        $overview = $this->withToken($token)->getJson('/api/v1/admin/decoration/schemes')
            ->assertOk()->json('data');
        $saved = collect($overview['schemes'])->firstWhere('id', $schemeId);
        $this->assertSame(array_column($page['sections'], 'type'), array_column($saved['page']['sections'], 'type'));
        $this->assertSame('current_user', $saved['page']['sections'][0]['props']['data_source']);
        $this->assertSame('江西农业工程职业学院', $saved['page']['sections'][0]['props']['school_text']);
        $this->assertSame('发帖', $saved['page']['sections'][9]['props']['items'][0]['label']);
        $this->assertSame('首发 +100', $saved['page']['sections'][9]['props']['items'][0]['badge']);
        $this->assertSame(
            ['community_publish', 'task_publish', 'second_hand_publish', 'activity_publish'],
            array_column($saved['page']['sections'][9]['props']['items'], 'link_type'),
        );
        $this->assertSame('activities', $saved['page']['sections'][11]['props']['data_source']);
        $this->assertSame('referral', $saved['page']['sections'][13]['props']['data_source']);

        $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$schemeId}/channel", [
            'channel' => 'h5',
            'enabled' => true,
        ])->assertOk();
        $live = $this->getJson('/api/v1/page-decoration')->assertOk()->json('data.pages.home.sections');
        $this->assertCount(14, $live);
        $this->assertSame('identity_card', $live[0]['type']);
        $this->assertSame('publish_entry_group', $live[9]['type']);
        $this->assertSame('吐槽 / 表白 / 求助', $live[9]['props']['items'][0]['desc']);
        $this->assertSame('invite_banner', $live[13]['type']);
    }

    public function test_publish_links_require_registered_page_and_canonical_path(): void
    {
        [, $token] = $this->admin('publish-link-validation');
        $schemeId = $this->createHomeScheme($token, '发布直达校验');
        $page = $this->richTextPage('');
        $page['sections'] = [[
            'id' => 'publish-validation',
            'type' => 'publish_entry_group',
            'enabled' => true,
            'style' => [],
            'props' => [
                'items' => [[
                    'label' => '有偿求助',
                    'link_type' => 'task_publish',
                    'link_path' => '',
                ]],
            ],
        ]];

        $unknown = $page;
        $unknown['sections'][0]['props']['items'][0]['link_type'] = 'missing_publish';
        $response = $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$schemeId}", [
            'name' => '发布直达校验',
            'page' => $unknown,
        ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
        $this->assertStringContainsString('未配置有效的发布目标页面', (string) $response->json('message'));

        $wrongPath = $page;
        $wrongPath['sections'][0]['props']['items'][0]['link_path'] = '/pages/not-found/index';
        $response = $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$schemeId}", [
            'name' => '发布直达校验',
            'page' => $wrongPath,
        ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
        $this->assertStringContainsString('发布目标路径与登记的页面不一致', (string) $response->json('message'));

        $page['sections'][0]['props']['items'][0]['link_path'] = 'pages/publisher/index';
        $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$schemeId}", [
            'name' => '发布直达校验',
            'page' => $page,
        ])->assertOk();
        $overview = $this->withToken($token)->getJson('/api/v1/admin/decoration/schemes')->assertOk()->json('data');
        $saved = collect($overview['schemes'])->firstWhere('id', $schemeId);
        $this->assertSame('task_publish', $saved['page']['sections'][0]['props']['items'][0]['link_type']);
        $this->assertSame('/pages/publisher/index', $saved['page']['sections'][0]['props']['items'][0]['link_path']);
    }

    public function test_scheme_channel_is_exclusive_and_active_scheme_cannot_be_deleted(): void
    {
        [, $token] = $this->admin('scheme-guard');
        $first = $this->createHomeScheme($token, '方案一');
        $second = $this->createHomeScheme($token, '方案二');

        $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$first}/channel", [
            'channel' => 'h5',
            'enabled' => true,
        ])->assertOk();
        $overview = $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$second}/channel", [
            'channel' => 'h5',
            'enabled' => true,
        ])->assertOk()->json('data');
        $this->assertSame($second, $overview['pages']['all']['home']['h5']);

        // 小程序渠道读 miniapp 指针，不覆盖公众号线上页面。
        $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$first}/channel", [
            'channel' => 'miniapp',
            'enabled' => true,
        ])->assertOk()->assertJsonPath('data.pages.all.home.miniapp', $first);
        $this->getJson('/api/v1/page-decoration')->assertOk()->assertJsonPath('data.version', 2);

        $this->withToken($token)->deleteJson("/api/v1/admin/decoration/schemes/{$second}")
            ->assertStatus(409);

        $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$second}/channel", [
            'channel' => 'h5',
            'enabled' => false,
        ])->assertOk()->assertJsonPath('data.pages.all.home.h5', null);
        $this->withToken($token)->deleteJson("/api/v1/admin/decoration/schemes/{$second}")
            ->assertOk();
    }

    public function test_campus_scheme_only_affects_its_own_school_and_falls_back_to_global(): void
    {
        [, $token] = $this->admin('scheme-campus-owner');
        $campusA = $this->campus('campus-scheme-a', 'JXAU', '江西农业大学');
        $campusB = $this->campus('campus-scheme-b', 'NCU', '南昌大学');
        $this->publishLiveBanner($token);

        $schemeId = $this->withToken($token)->postJson('/api/v1/admin/decoration/schemes', [
            'name' => 'A 校专属首页',
            'page_key' => 'home',
            'campus_id' => $campusA->id,
        ])->assertCreated()->json('data.scheme.id');

        $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$schemeId}", [
            'name' => 'A 校专属首页',
            'page' => $this->richTextPage('A 校专属'),
            'reason' => '为 A 校配置专属首页。',
        ])->assertOk();

        // 未启用时学校方案不生效，A 校仍看到全站装修。
        $this->getJson('/api/v1/page-decoration', ['X-Campus-Id' => $campusA->public_id])
            ->assertOk()
            ->assertJsonPath('data.pages.home.sections.0.type', 'banner');

        $overview = $this->withToken($token)->getJson('/api/v1/admin/decoration/schemes')->assertOk()->json('data');
        $scheme = collect($overview['schemes'])->firstWhere('id', $schemeId);
        $this->assertSame($campusA->id, $scheme['campus_id']);
        $this->assertSame('江西农业大学', $scheme['campus_name']);
        $this->assertFalse($scheme['active']['h5']);
        $this->assertArrayHasKey((string) $campusA->id, $overview['pages']);

        // 启用公众号渠道后只影响 A 校。
        $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$schemeId}/channel", [
            'channel' => 'h5',
            'enabled' => true,
        ])->assertOk()
            ->assertJsonPath('data.pages.'.$campusA->id.'.home.h5', $schemeId);

        $campusLive = $this->getJson('/api/v1/page-decoration', ['X-Campus-Id' => $campusA->public_id])
            ->assertOk()->json('data');
        $this->assertSame('rich_text', $campusLive['pages']['home']['sections'][0]['type']);
        $this->assertStringContainsString('A 校专属', (string) $campusLive['pages']['home']['sections'][0]['props']['html']);
        // 未配置的页面（社区）继续回落到全站。
        $this->assertCount(0, $campusLive['pages']['community']['sections']);

        // B 校与未绑定学校都回落到全站。
        $this->getJson('/api/v1/page-decoration', ['X-Campus-Id' => $campusB->public_id])
            ->assertOk()
            ->assertJsonPath('data.pages.home.sections.0.type', 'banner');
        $this->getJson('/api/v1/page-decoration')
            ->assertOk()
            ->assertJsonPath('data.pages.home.sections.0.type', 'banner');

        // 停用后 A 校立即回落全站。
        $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$schemeId}/channel", [
            'channel' => 'h5',
            'enabled' => false,
        ])->assertOk();
        $this->getJson('/api/v1/page-decoration', ['X-Campus-Id' => $campusA->public_id])
            ->assertOk()
            ->assertJsonPath('data.pages.home.sections.0.type', 'banner');
    }

    public function test_campus_miniapp_scheme_only_affects_miniapp_of_that_school(): void
    {
        [, $token] = $this->admin('scheme-campus-mini');
        $campusA = $this->campus('campus-mini-a', 'JXAU', '江西农业大学');
        $campusB = $this->campus('campus-mini-b', 'NCU', '南昌大学');
        $this->publishLiveBanner($token);

        $schemeId = $this->withToken($token)->postJson('/api/v1/admin/decoration/schemes', [
            'name' => 'A 校小程序首页',
            'page_key' => 'home',
            'campus_id' => $campusA->id,
        ])->assertCreated()->json('data.scheme.id');
        $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$schemeId}", [
            'name' => 'A 校小程序首页',
            'page' => $this->richTextPage('A 校小程序专属'),
            'reason' => '为 A 校配置小程序首页。',
        ])->assertOk();

        // 只启用小程序渠道。
        $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$schemeId}/channel", [
            'channel' => 'miniapp',
            'enabled' => true,
        ])->assertOk()->assertJsonPath('data.pages.'.$campusA->id.'.home.miniapp', $schemeId);

        // A 校小程序读到专属方案。
        $mini = $this->getJson('/api/v1/page-decoration', [
            'X-Campus-Id' => $campusA->public_id,
            'X-Client-Platform' => 'wechat-mini',
        ])->assertOk()->json('data');
        $this->assertSame('rich_text', $mini['pages']['home']['sections'][0]['type']);
        $this->assertStringContainsString('A 校小程序专属', (string) $mini['pages']['home']['sections'][0]['props']['html']);

        // A 校公众号不读 miniapp 指针，仍是全站装修。
        $this->getJson('/api/v1/page-decoration', [
            'X-Campus-Id' => $campusA->public_id,
            'X-Client-Platform' => 'h5-wechat',
        ])->assertOk()->assertJsonPath('data.pages.home.sections.0.type', 'banner');

        // B 校小程序回落到全站。
        $this->getJson('/api/v1/page-decoration', [
            'X-Campus-Id' => $campusB->public_id,
            'X-Client-Platform' => 'wechat-mini',
        ])->assertOk()->assertJsonPath('data.pages.home.sections.0.type', 'banner');
    }

    public function test_global_miniapp_scheme_applies_to_miniapp_only(): void
    {
        [, $token] = $this->admin('scheme-global-mini');
        $this->publishLiveBanner($token);

        $schemeId = $this->createHomeScheme($token, '全站小程序首页');
        $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$schemeId}", [
            'name' => '全站小程序首页',
            'page' => $this->richTextPage('全站小程序专属'),
            'reason' => '配置全站小程序首页。',
        ])->assertOk();
        $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$schemeId}/channel", [
            'channel' => 'miniapp',
            'enabled' => true,
        ])->assertOk()->assertJsonPath('data.pages.all.home.miniapp', $schemeId);

        // 小程序读取全站 miniapp 方案。
        $mini = $this->getJson('/api/v1/page-decoration', ['X-Client-Platform' => 'wechat-mini'])
            ->assertOk()->json('data');
        $this->assertSame('rich_text', $mini['pages']['home']['sections'][0]['type']);
        $this->assertStringContainsString('全站小程序专属', (string) $mini['pages']['home']['sections'][0]['props']['html']);

        // 公众号与未声明平台仍读已发布的公众号装修。
        $this->getJson('/api/v1/page-decoration', ['X-Client-Platform' => 'h5-wechat'])
            ->assertOk()->assertJsonPath('data.pages.home.sections.0.type', 'banner');
        $this->getJson('/api/v1/page-decoration')
            ->assertOk()->assertJsonPath('data.pages.home.sections.0.type', 'banner');
    }

    public function test_schema_v1_scheme_config_migrates_to_all_site_scope(): void
    {
        [$admin, $token] = $this->admin('scheme-legacy');
        $settings = app(SystemSettingService::class);
        $settings->saveDraft(PageSchemeService::SETTING_KEY, [
            'schema_version' => 1,
            'pages' => ['home' => ['h5' => 'sch-legacy', 'miniapp' => null]],
            'schemes' => [[
                'id' => 'sch-legacy',
                'name' => '老配置首页',
                'page_key' => 'home',
                'page' => $this->richTextPage('老配置'),
                'created_at' => now()->toIso8601String(),
                'updated_at' => now()->toIso8601String(),
            ]],
        ], '写入旧版装修方案配置。', $admin);
        $settings->publish(PageSchemeService::SETTING_KEY, $admin);

        $overview = $this->withToken($token)->getJson('/api/v1/admin/decoration/schemes')->assertOk()->json('data');
        $this->assertSame(PageSchemeService::SCHEMA_VERSION, $overview['schema_version']);
        $this->assertSame('sch-legacy', $overview['pages']['all']['home']['h5']);
        $this->assertNull(collect($overview['schemes'])->firstWhere('id', 'sch-legacy')['campus_id']);
    }

    public function test_campus_dropdown_supports_keyword_search_for_decoration(): void
    {
        [, $token] = $this->admin('scheme-campus-search');
        $this->campus('campus-search-a', 'JXAU', '江西农业大学');
        $this->campus('campus-search-b', 'NCU', '南昌大学');

        $this->withToken($token)->getJson('/api/v1/admin/decoration/campuses?keyword='.urlencode('农业'))
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.name', '江西农业大学');

        // 不存在或已停用的学校不能作为方案区域。
        $this->withToken($token)->postJson('/api/v1/admin/decoration/schemes', [
            'name' => '非法区域首页',
            'page_key' => 'home',
            'campus_id' => 999999,
        ])->assertUnprocessable();
    }

    public function test_receipt_template_binding_compiles_and_disable_falls_back(): void
    {
        [, $token] = $this->admin('receipt-owner');
        $templateId = $this->withToken($token)->postJson('/api/v1/admin/decoration/receipt-templates', [
            'name' => '58mm 快递小票',
            'paper_width' => 58,
            'print_type' => 'express_pickup',
            'status' => 'enabled',
            'blocks' => $this->receiptBlocks(),
        ])->assertCreated()->json('data.template.id');

        $this->withToken($token)->putJson('/api/v1/admin/decoration/receipt-templates/bindings', [
            'bindings' => ['express_pickup' => ['receipt' => $templateId]],
        ])->assertOk()
            ->assertJsonPath('data.bindings.express_pickup.receipt', $templateId)
            ->assertJsonPath('data.bindings.delivery.receipt', null);

        /** @var ReceiptTemplateService $service */
        $service = app(ReceiptTemplateService::class);
        $compiled = $service->compiledForScene('express_pickup', [
            'order_no' => 'EP123',
            'pickup_code' => '8-2-3021',
        ]);
        $this->assertNotNull($compiled);
        $this->assertStringContainsString('<C><B><BOLD>快递代取</BOLD></B></C>', $compiled);
        $this->assertStringContainsString('取件码：8-2-3021', $compiled);
        $this->assertStringContainsString(str_repeat('-', 32), $compiled);
        $this->assertStringContainsString('<C><QR>EP123</QR></C>', $compiled);
        $this->assertNull($service->compiledForScene('delivery', ['order_no' => 'EP123']));

        $preview = $this->withToken($token)->postJson('/api/v1/admin/decoration/receipt-templates/preview', [
            'paper_width' => 58,
            'blocks' => $this->receiptBlocks(),
        ])->assertOk()->json('data');
        $this->assertStringContainsString('<C><B><BOLD>快递代取</BOLD></B></C>', $preview['content']);
        $this->assertStringContainsString('快递代取', $preview['preview']);
        $this->assertStringNotContainsString('<C>', $preview['preview']);
        $this->assertStringContainsString('取件码：8-2-3021', $preview['preview']);

        // 停用后回落到小票机自带模板，编译结果为空。
        $this->withToken($token)->postJson("/api/v1/admin/decoration/receipt-templates/{$templateId}/toggle")
            ->assertOk()
            ->assertJsonPath('data.template.status', 'disabled');
        $this->assertNull($service->compiledForScene('express_pickup', ['order_no' => 'EP123']));

        // 删除模板时自动清理绑定。
        $this->withToken($token)->deleteJson("/api/v1/admin/decoration/receipt-templates/{$templateId}")
            ->assertOk();
        $this->withToken($token)->getJson('/api/v1/admin/decoration/receipt-templates')
            ->assertOk()
            ->assertJsonPath('data.bindings.express_pickup.receipt', null)
            ->assertJsonCount(0, 'data.templates');
    }

    public function test_receipt_template_scopes_variables_by_business_type(): void
    {
        [, $token] = $this->admin('receipt-scope-owner');

        $overview = $this->withToken($token)->getJson('/api/v1/admin/decoration/receipt-templates')
            ->assertOk()
            ->json('data');

        $scene = collect($overview['scenes'])->firstWhere('code', 'mobile_store');
        $this->assertNotNull($scene, '缺少移动门店小票类型。');
        $this->assertSame('active', $scene['status']);

        $groups = collect($overview['variable_groups'])->keyBy('scene');
        $keys = fn (string $code): array => array_column($groups[$code]['variables'], 'key');
        $this->assertContains('${pickup_site}', $keys('express_pickup'));
        $this->assertNotContains('${pickup_site}', $keys('mobile_store'));
        $this->assertContains('${store_tags}', $keys('mobile_store'));
        $this->assertContains('${fulfillment_mode}', $keys('mobile_store'));
        $this->assertContains('${dealer_name}', $keys('dealer_order'));
        $this->assertNotContains('${dealer_name}', $keys('mobile_store'));

        $mobileStarter = $overview['starter_blocks']['mobile_store'];
        $this->assertSame('${store_name}', $mobileStarter[0]['props']['content']);
        $this->assertSame('移动门店（线上外卖/零食配送）', $scene['label']);

        // 变量面板只列真实打印链路会填充的参数，不能出现永远为空的占位符。
        $phantom = ['product_name', 'quantity', 'amount'];
        foreach (['express_pickup', 'mobile_store', 'store_order', 'dealer_order'] as $activeScene) {
            foreach ($phantom as $key) {
                $this->assertNotContains('${'.$key.'}', $keys($activeScene), "场景 {$activeScene} 不应出现无法填充的变量 {$key}。");
            }
        }
        // 推广码/门店链接/商品链接/分销邀请链接都由门店订单快照填充，只有门店订单与移动门店场景可展示。
        foreach (['store_order', 'mobile_store'] as $sceneCode) {
            foreach (['distribution_code', 'store_qr_link', 'product_qr_link', 'distribution_qr_link'] as $key) {
                $this->assertContains('${'.$key.'}', $keys($sceneCode), "场景 {$sceneCode} 缺少 {$key}。");
            }
        }
        foreach (['express_pickup', 'dealer_order'] as $sceneCode) {
            foreach (['distribution_code', 'store_qr_link', 'product_qr_link', 'distribution_qr_link'] as $key) {
                $this->assertNotContains('${'.$key.'}', $keys($sceneCode), "场景 {$sceneCode} 不应出现 {$key}。");
            }
        }
        // 只有经销商打印服务会填充 ${qrcode}，其余场景不得展示。
        $this->assertContains('${qrcode}', $keys('dealer_order'));
        foreach (['express_pickup', 'mobile_store', 'store_order'] as $sceneCode) {
            $this->assertNotContains('${qrcode}', $keys($sceneCode), "场景 {$sceneCode} 不应出现无法填充的变量 qrcode。");
        }
        $this->assertContains('${delivery_fee}', $keys('express_pickup'));
        $this->assertContains('${total}', $keys('express_pickup'));

        // 移动门店模板可直接创建，预览按移动门店口径取样例参数。
        $this->withToken($token)->postJson('/api/v1/admin/decoration/receipt-templates', [
            'name' => '58mm 移动门店小票',
            'paper_width' => 58,
            'print_type' => 'mobile_store',
            'status' => 'enabled',
            'blocks' => $mobileStarter,
        ])->assertCreated()->assertJsonPath('data.template.print_type', 'mobile_store');

        $preview = $this->withToken($token)->postJson('/api/v1/admin/decoration/receipt-templates/preview', [
            'paper_width' => 58,
            'print_type' => 'mobile_store',
            'blocks' => [
                ['id' => 'b1', 'type' => 'text', 'props' => ['content' => '${store_name} ${store_tags}', 'align' => 'left', 'font_size' => 0, 'bold' => 0]],
                ['id' => 'b2', 'type' => 'text', 'props' => ['content' => '${fulfillment_mode} ${expected_at}', 'align' => 'left', 'font_size' => 0, 'bold' => 0]],
            ],
        ])->assertOk()->json('data.preview');
        $this->assertStringContainsString('示例线上零食店 零食饮料/宿舍配送', $preview);
        $this->assertStringContainsString('配送到手', $preview);
    }

    public function test_scene_variable_panels_are_backed_by_real_print_services(): void
    {
        $this->seed(DatabaseSeeder::class);
        [, $token] = $this->admin('receipt-producer-owner');
        $campus = Campus::query()->firstOrFail();

        $overview = $this->withToken($token)->getJson('/api/v1/admin/decoration/receipt-templates')
            ->assertOk()
            ->json('data');
        $groups = collect($overview['variable_groups'])->keyBy('scene');
        $advertised = fn (string $scene): array => array_map(
            static fn (string $key): string => trim($key, '${}'),
            array_column($groups[$scene]['variables'], 'key'),
        );
        // 编译器统一填充的分隔线与空行，不依赖打印服务。
        $compilerFilled = ['divider', 'blank'];

        // 跑腿（快递代取）：变量必须能由快递代取打印服务真实填充。
        $expressOrder = (new ExpressPickupOrder)->forceFill([
            'order_no' => 'EP20260101120000ABCDEF',
            'pickup_site' => '菜鸟驿站（东门）',
            'pickup_code' => '8-2-3021',
            'package_info' => '纸箱小件',
            'package_count' => 1,
            'deliver_building' => '学生公寓 3 号楼',
            'deliver_address' => '3-412',
            'contact_name' => '张同学',
            'contact_phone' => '13800001234',
            'reward_cents' => 500,
            'delivery_fee_cents' => 100,
            'total_cents' => 600,
            'expected_at' => now()->addHour(),
            'remark' => '轻拿轻放',
        ]);
        $expressVars = $this->producedVariables(ReceiptPrintService::class, 'orderVariables', [$expressOrder]);
        $this->assertSame([], array_values(array_diff($advertised('express_pickup'), array_keys($expressVars), $compilerFilled)));
        $this->assertSame('5.00', $expressVars['reward']);
        $this->assertSame('1.00', $expressVars['delivery_fee']);
        $this->assertSame('6.00', $expressVars['total']);

        // 门店订单与移动门店共用门店小票打印服务，变量必须全部可真实填充。
        $store = Store::query()->create([
            'owner_user_id' => $this->user('13800007766')->id,
            'campus_id' => $campus->id,
            'name' => '示例线上零食店',
            'contact_phone' => '13800001234',
            'address' => '示例校区商业街 1 号',
            'status' => Store::STATUS_ACTIVE,
            'tags' => ['零食饮料', '宿舍配送'],
        ]);
        $order = (new Order)->forceFill([
            'campus_id' => $campus->id,
            'order_no' => 'ST20260101120000ABCDEF',
            'store_fulfillment_mode' => 'delivery',
            'address_snapshot' => ['province' => '广东省', 'city' => '广州市', 'district' => '天河区', 'detail' => '学生公寓 1 号'],
            'remark' => '放宿舍门口',
            'pickup_code' => 'A023',
            'fulfill_by' => now()->addMinutes(30),
            'items_cash_amount' => 1590,
            'shipping_amount' => 200,
            'package_fee_amount' => 100,
            'packing_fee_amount' => 50,
            'cash_discount_amount' => 100,
            'fee_discount_amount' => 0,
            'payable_cash_amount' => 1890,
            'paid_wallet_amount' => 1890,
            'cash_payment_method' => 'wechat',
        ]);
        // 商品分销快照里的邀请码就是小票「分销码」组件的真实来源。
        $order->setRelation('items', collect([
            (new OrderItem)->forceFill([
                'store_id' => $store->id,
                'product_public_id' => 'PROD0001',
                'product_name' => '示例商品',
                'quantity' => 1,
                'unit_cash_amount' => 1590,
                'paid_cash_amount' => 1590,
                'distribution_snapshot' => ['l1_user_id' => 0, 'l1_invite_code' => 'PROMO6688'],
            ]),
        ]));
        foreach (['store_order', 'mobile_store'] as $scene) {
            $storeVars = $this->producedVariables(StoreReceiptPrintService::class, 'orderVariables', [$order, $store->id]);
            $this->assertSame([], array_values(array_diff($advertised($scene), array_keys($storeVars), $compilerFilled)));
            $this->assertSame('零食饮料/宿舍配送', $storeVars['store_tags']);
            $this->assertSame('配送到手', $storeVars['fulfillment_mode']);
            $this->assertSame('A023', $storeVars['pickup_code']);
            $this->assertSame('18.90', $storeVars['payable_amount']);
            $this->assertSame('PROMO6688', $storeVars['distribution_code']);
            $this->assertStringContainsString('/#/pages-store/store-home?id='.$store->public_id, $storeVars['store_qr_link']);
            $this->assertStringContainsString('/#/pages-store/product?id=PROD0001', $storeVars['product_qr_link']);
            $this->assertStringContainsString('/#/pages/distribution/apply?code=PROMO6688', $storeVars['distribution_qr_link']);
            $this->assertStringContainsString('学生公寓 1 号', $storeVars['delivery_address']);
        }
        // 经销商：变量必须能由经销商打印服务真实填充。
        $dealerOrder = (new DealerPurchaseOrder)->forceFill([
            'order_no' => 'DP20260101120000ABCDEF',
            'retail_amount' => 15900,
            'purchase_amount' => 14310,
            'remark' => '整箱发货',
            'payment_reference' => 'BANK202601010001',
            'carrier_name' => '顺丰速运',
            'tracking_no' => 'SF1234567890',
        ]);
        $dealerVars = $this->producedVariables(DealerReceiptPrintService::class, 'orderVariables', [$dealerOrder]);
        $this->assertSame([], array_values(array_diff($advertised('dealer_order'), array_keys($dealerVars), $compilerFilled)));
    }

    /**
     * 反射调用打印服务内部的变量装配方法，用于校验变量面板与真实打印口径一致。
     *
     * @param  class-string  $class
     * @param  array<int, mixed>  $arguments
     * @return array<string, string>
     */
    private function producedVariables(string $class, string $method, array $arguments): array
    {
        return (new \ReflectionMethod($class, $method))->invoke(app($class), ...$arguments);
    }

    public function test_receipt_template_sync_to_store_and_dealer_resolves_by_priority(): void
    {
        $this->seed(DatabaseSeeder::class);
        [, $token] = $this->admin('receipt-sync-owner');
        $campus = Campus::query()->firstOrFail();

        // 门店与代理（省市区经销商）
        $owner = $this->user('13800007788');
        $store = Store::query()->create([
            'owner_user_id' => $owner->id,
            'campus_id' => $campus->id,
            'name' => '同步目标门店',
            'contact_phone' => '13800007788',
            'status' => Store::STATUS_ACTIVE,
        ]);
        $dealer = AdminUser::query()->create([
            'account' => 'dealer-sync-target',
            'display_name' => '同步目标代理',
            'password' => 'DealerSyncPassword123!',
        ]);
        $dealer->roles()->attach(Role::query()->where('code', 'region_agent')->value('id'));

        // 1) 门店定向模板：print_type=store_order，同步到该门店
        $storeTplId = $this->withToken($token)->postJson('/api/v1/admin/decoration/receipt-templates', [
            'name' => '门店专属小票',
            'paper_width' => 58,
            'print_type' => 'store_order',
            'status' => 'enabled',
            'store_ids' => [$store->id],
            'blocks' => [['id' => 'b1', 'type' => 'text', 'props' => ['content' => '门店专属内容', 'align' => 'left', 'font_size' => 0, 'bold' => 0]]],
        ])->assertCreated()->json('data.template.id');

        // 2) 代理定向模板：print_type=dealer_order，同步到该代理
        $dealerTplId = $this->withToken($token)->postJson('/api/v1/admin/decoration/receipt-templates', [
            'name' => '代理专属小票',
            'paper_width' => 58,
            'print_type' => 'dealer_order',
            'status' => 'enabled',
            'dealer_ids' => [$dealer->id],
            'blocks' => [['id' => 'b2', 'type' => 'text', 'props' => ['content' => '代理专属内容', 'align' => 'left', 'font_size' => 0, 'bold' => 0]]],
        ])->assertCreated()->json('data.template.id');

        // 3) 全站默认模板：作为场景绑定的兜底
        $defaultTplId = $this->withToken($token)->postJson('/api/v1/admin/decoration/receipt-templates', [
            'name' => '默认小票',
            'paper_width' => 58,
            'print_type' => 'store_order',
            'status' => 'enabled',
            'blocks' => [['id' => 'b3', 'type' => 'text', 'props' => ['content' => '默认内容', 'align' => 'left', 'font_size' => 0, 'bold' => 0]]],
        ])->assertCreated()->json('data.template.id');

        $this->withToken($token)->putJson('/api/v1/admin/decoration/receipt-templates/bindings', [
            'bindings' => [
                'store_order' => ['receipt' => $defaultTplId],
                'dealer_order' => ['receipt' => $defaultTplId],
            ],
        ])->assertOk();

        /** @var ReceiptTemplateService $service */
        $service = app(ReceiptTemplateService::class);
        $vars = ['order_no' => 'ST123'];

        // 门店命中：使用门店定向模板，而非默认
        $storeCompiled = $service->compiledForScene('store_order', $vars, $campus->id, $store->id);
        $this->assertNotNull($storeCompiled);
        $this->assertStringContainsString('门店专属内容', $storeCompiled);
        $this->assertStringNotContainsString('默认内容', $storeCompiled);

        // 非目标门店：回落到默认模板
        $otherCompiled = $service->compiledForScene('store_order', $vars, $campus->id, 999999);
        $this->assertNotNull($otherCompiled);
        $this->assertStringContainsString('默认内容', $otherCompiled);

        // 代理命中：使用代理定向模板
        $dealerCompiled = $service->compiledForScene('dealer_order', $vars, null, null, $dealer->id);
        $this->assertNotNull($dealerCompiled);
        $this->assertStringContainsString('代理专属内容', $dealerCompiled);

        // overview 回显同步目标名称
        $overview = $this->withToken($token)->getJson('/api/v1/admin/decoration/receipt-templates')
            ->assertOk()->json('data.templates');
        $storeTpl = collect($overview)->firstWhere('id', $storeTplId);
        $this->assertSame(['同步目标门店'], $storeTpl['store_names']);
        $dealerTpl = collect($overview)->firstWhere('id', $dealerTplId);
        $this->assertSame(['同步目标代理'], $dealerTpl['dealer_names']);

        // 同步候选列表可按关键词检索到目标门店与代理
        $storeTargets = $this->withToken($token)->getJson('/api/v1/admin/decoration/receipt-templates/sync-stores?keyword=同步目标')
            ->assertOk()->json('data.items');
        $this->assertSame('同步目标门店', collect($storeTargets)->firstWhere('id', $store->id)['name'] ?? null);
        $dealerTargets = $this->withToken($token)->getJson('/api/v1/admin/decoration/receipt-templates/sync-dealers?keyword=同步目标')
            ->assertOk()->json('data.items');
        $this->assertSame('同步目标代理', collect($dealerTargets)->firstWhere('id', $dealer->id)['name'] ?? null);

        // 停用门店定向模板后，门店回落到默认
        $this->withToken($token)->postJson("/api/v1/admin/decoration/receipt-templates/{$storeTplId}/toggle")->assertOk();
        $fallback = $service->compiledForScene('store_order', $vars, $campus->id, $store->id);
        $this->assertNotNull($fallback);
        $this->assertStringContainsString('默认内容', $fallback);
    }

    public function test_bluefox_campus_template_keeps_hero_assets_and_service_menu(): void
    {
        [, $token] = $this->admin('bluefox-template-owner');

        $items = $this->withToken($token)->getJson('/api/v1/admin/decoration/templates')
            ->assertOk()->json('data.items');
        $template = collect($items)->firstWhere('id', 'home-bluefox-campus');
        $this->assertNotNull($template);
        $this->assertSame('home', $template['page_key']);

        $hero = collect($template['page']['sections'])->firstWhere('type', 'campus_hero');
        $this->assertNotNull($hero);
        $this->assertSame('/static/decoration/bg-campus.jpg', $hero['props']['background_url']);
        $this->assertSame('/static/decoration/bluefox-full.jpg', $hero['props']['mascot_url']);
        $this->assertCount(4, $hero['props']['items']);

        $applied = $this->withToken($token)->postJson(
            '/api/v1/admin/decoration/templates/home-bluefox-campus/apply',
            ['name' => '蓝狐首页方案'],
        )->assertCreated()->json('data.scheme');
        $this->assertContains('campus_hero', array_column($applied['page']['sections'], 'type'));
        $this->assertContains('quick_grid', array_column($applied['page']['sections'], 'type'));
    }

    public function test_bluefox_activation_migration_publishes_home_and_nav_only_once(): void
    {
        $this->admin('bluefox-activation');

        $migration = require database_path('migrations/2026_12_08_980000_activate_bluefox_home_decoration.php');
        $migration->up();

        $settings = app(SystemSettingService::class);
        $home = app(PageDecorationService::class)->published()['pages']['home'];
        $this->assertContains('campus_hero', array_column($home['sections'], 'type'));

        $nav = $settings->read('navigation.bottom_tabs');
        $this->assertSame(1, $nav['version']);
        $this->assertSame(['首页', '任务', '积分', '圈子', '我的'], array_column($nav['value']['items'], 'label'));

        $migration->up();
        $this->assertSame(1, $settings->read('navigation.bottom_tabs')['version']);
        $this->assertSame(1, $settings->read('decoration.pages')['version']);
    }

    public function test_bluefox_secondary_pages_are_in_library_and_activate_once(): void
    {
        [, $token] = $this->admin('bluefox-secondary');

        $items = $this->withToken($token)->getJson('/api/v1/admin/decoration/templates')
            ->assertOk()->json('data.items');
        foreach (['community-bluefox' => 'community', 'discover-bluefox' => 'discover', 'message-bluefox' => 'message', 'account-bluefox' => 'account'] as $id => $pageKey) {
            $template = collect($items)->firstWhere('id', $id);
            $this->assertNotNull($template, $id.' 模板缺失');
            $this->assertSame($pageKey, $template['page_key']);
        }

        $migration = require database_path('migrations/2026_12_08_990000_activate_bluefox_secondary_pages.php');
        $migration->up();

        $settings = app(SystemSettingService::class);
        $pages = app(PageDecorationService::class)->published()['pages'];
        foreach (['community', 'discover', 'message', 'account'] as $pageKey) {
            $this->assertNotEmpty($pages[$pageKey]['sections'], $pageKey.' 未上线');
        }
        $nav = $settings->read('navigation.bottom_tabs');
        $this->assertSame(['圈子', '发现', '首页', '消息', '我的'], array_column($nav['value']['items'], 'label'));

        $migration->up();
        $this->assertSame(1, $settings->read('navigation.bottom_tabs')['version']);
        $this->assertSame(1, $settings->read('decoration.pages')['version']);
    }

    public function test_revert_migration_restores_native_pages_and_default_navigation(): void
    {
        $this->admin('bluefox-revert');

        (require database_path('migrations/2026_12_08_980000_activate_bluefox_home_decoration.php'))->up();
        (require database_path('migrations/2026_12_08_990000_activate_bluefox_secondary_pages.php'))->up();
        (require database_path('migrations/2026_12_08_995000_revert_bluefox_decoration.php'))->up();

        $settings = app(SystemSettingService::class);
        $this->assertNull($settings->read('decoration.pages')['version']);
        $this->assertNull($settings->read('navigation.bottom_tabs')['version']);
        $this->assertSame([], app(PageDecorationService::class)->published()['pages']['home']['sections']);
    }

    public function test_specialized_decoration_keys_stay_out_of_generic_settings(): void
    {
        [, $token] = $this->admin('scheme-settings-guard');
        $response = $this->withToken($token)->getJson('/api/v1/admin/settings')->assertOk();
        $keys = collect($response->json('data.items'))->pluck('setting_key');
        $this->assertFalse($keys->contains('decoration.schemes'));
        $this->assertFalse($keys->contains('decoration.receipt_templates'));
        $this->assertFalse($keys->contains('decoration.pages'));
    }

    public function test_custom_page_scheme_keeps_campus_store_and_special_product_sections(): void
    {
        [, $token] = $this->admin('custom-page-owner');

        $schemeId = $this->withToken($token)->postJson('/api/v1/admin/decoration/schemes', [
            'name' => '校园好店专题',
            'page_key' => 'custom',
        ])->assertCreated()->assertJsonPath('data.scheme.page_key', 'custom')->json('data.scheme.id');

        $page = $this->richTextPage('欢迎来到校园好店专题');
        $page['sections'] = [
            ...$page['sections'],
            [
                'id' => 'custom-stores', 'type' => 'campus_stores', 'enabled' => true,
                'props' => ['title' => '本校商家', 'limit' => 4, 'layout' => 'grid', 'link_type' => 'stores'],
            ],
            [
                'id' => 'custom-deals', 'type' => 'special_products', 'enabled' => true,
                'props' => ['title' => '今日特价', 'data_source' => 'auto', 'layout' => 'carousel', 'limit' => 6, 'link_type' => 'products'],
            ],
        ];
        $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$schemeId}", [
            'name' => '校园好店专题',
            'page' => $page,
        ])->assertOk();

        $public = $this->getJson('/api/v1/decoration/schemes/'.$schemeId)->assertOk()->json('data');
        $this->assertSame('custom', $public['page_key']);
        $sections = collect($public['page']['sections'])->keyBy('type');
        $this->assertSame(4, $sections['campus_stores']['props']['limit']);
        $this->assertSame('stores', $sections['campus_stores']['props']['link_type']);
        $this->assertSame('carousel', $sections['special_products']['props']['layout']);
        $this->assertSame('auto', $sections['special_products']['props']['data_source']);
    }

    private function publishLiveBanner(string $token): void
    {
        $this->withToken($token)->putJson('/api/v1/admin/page-decoration/draft', [
            'value' => [
                'schema_version' => 1,
                'pages' => [
                    'home' => ['sections' => [[
                        'id' => 'home-banner',
                        'type' => 'banner',
                        'enabled' => true,
                        'props' => ['items' => []],
                    ]]],
                    'community' => ['sections' => []],
                    'mall' => ['sections' => []],
                    'account' => ['sections' => []],
                ],
            ],
            'reason' => '准备线上默认页面内容。',
        ])->assertOk();
        $this->withToken($token)->postJson('/api/v1/admin/page-decoration/publish', [
            'confirm_publish' => true,
        ])->assertOk();
    }

    private function campus(string $publicId, string $code, string $name): Campus
    {
        return Campus::query()->create([
            'public_id' => $publicId,
            'code' => $code,
            'name' => $name,
            'catalog_type' => 'manual',
            'catalog_status' => 'listed',
            'status' => 'active',
        ]);
    }

    private function createHomeScheme(string $token, string $name): string
    {
        return $this->withToken($token)->postJson('/api/v1/admin/decoration/schemes', [
            'name' => $name,
            'page_key' => 'home',
        ])->assertCreated()->json('data.scheme.id');
    }

    /** @return array<string, mixed> */
    private function richTextPage(string $text): array
    {
        return [
            'name' => '',
            'title' => '',
            'description' => '',
            'cover_url' => '',
            'background_color' => '',
            'background_url' => '',
            'sections' => [[
                'id' => 'home-rich',
                'type' => 'rich_text',
                'enabled' => true,
                'props' => ['html' => '<p>'.$text.'</p>'],
            ]],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function receiptBlocks(): array
    {
        return [
            ['id' => 'blk-title', 'type' => 'text', 'props' => ['content' => '快递代取', 'align' => 'center', 'font_size' => 1, 'bold' => 1]],
            ['id' => 'blk-code', 'type' => 'text', 'props' => ['content' => '取件码：${pickup_code}', 'align' => 'left', 'font_size' => 0, 'bold' => 0]],
            ['id' => 'blk-divider', 'type' => 'divider', 'props' => ['content' => '', 'align' => 'left', 'font_size' => 0, 'bold' => 0]],
            ['id' => 'blk-qr', 'type' => 'qr_code', 'props' => ['content' => '${order_no}', 'align' => 'center', 'font_size' => 0, 'bold' => 0]],
        ];
    }

    private function user(string $phone): User
    {
        return User::query()->create([
            'public_id' => (string) Str::ulid(),
            'nickname' => '用户'.$phone,
            'phone' => $phone,
            'phone_hash' => hash('sha256', $phone),
            'phone_verified_at' => now(),
            'status' => 'active',
        ]);
    }

    /** @return array{AdminUser, string} */
    private function admin(string $account): array
    {
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => $account,
            'password' => 'SettingAdminPassword123!',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account,
            'password' => 'SettingAdminPassword123!',
        ])->assertOk()->json('data.access_token');

        return [$admin, $token];
    }
}
