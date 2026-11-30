<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\ExpressPickup\Services\ReceiptTemplateService;
use App\Modules\Settings\Services\PageSchemeService;
use App\Modules\Settings\Services\SystemSettingService;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DecorationSchemeAndReceiptTest extends TestCase
{
    use RefreshDatabase;

    public function test_scheme_overview_derives_defaults_and_activation_mirrors_live_pages(): void
    {
        [, $token] = $this->admin('scheme-owner');
        $this->publishLiveBanner($token);

        $overview = $this->withToken($token)->getJson('/api/v1/admin/decoration/schemes')
            ->assertOk()
            ->json('data');
        $this->assertSame(2, $overview['schema_version']);
        $this->assertCount(4, $overview['schemes']);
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
        $this->assertStringContainsString('<C><B>快递代取</B></C>', $compiled);
        $this->assertStringContainsString('取件码：8-2-3021', $compiled);
        $this->assertStringContainsString(str_repeat('-', 32), $compiled);
        $this->assertStringContainsString('<C><QR>EP123</QR></C>', $compiled);
        $this->assertNull($service->compiledForScene('delivery', ['order_no' => 'EP123']));

        $preview = $this->withToken($token)->postJson('/api/v1/admin/decoration/receipt-templates/preview', [
            'paper_width' => 58,
            'blocks' => $this->receiptBlocks(),
        ])->assertOk()->json('data');
        $this->assertStringContainsString('<C><B>快递代取</B></C>', $preview['content']);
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

    public function test_specialized_decoration_keys_stay_out_of_generic_settings(): void
    {
        [, $token] = $this->admin('scheme-settings-guard');
        $response = $this->withToken($token)->getJson('/api/v1/admin/settings')->assertOk();
        $keys = collect($response->json('data.items'))->pluck('setting_key');
        $this->assertFalse($keys->contains('decoration.schemes'));
        $this->assertFalse($keys->contains('decoration.receipt_templates'));
        $this->assertFalse($keys->contains('decoration.pages'));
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
