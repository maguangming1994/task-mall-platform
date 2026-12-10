<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Permission;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\Campus\Models\RegionAssignment;
use App\Modules\Poster\Models\PosterTemplate;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminPosterTemplateManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    /**
     * 回归：路由段为 {posterTemplate:public_id}，控制器参数必须同名。
     * 之前签名为 $template 导致绑定失败注入空模型，保存/删除时 forgetResolved(null) 500。
     */
    public function test_show_update_destroy_use_public_id_route_binding(): void
    {
        [, $token] = $this->settingsAdmin('poster-manager');
        $template = $this->createTemplate();
        $countBefore = PosterTemplate::query()->count();

        $this->withToken($token)
            ->getJson('/api/v1/admin/poster-templates/'.$template->public_id)
            ->assertOk()
            ->assertJsonPath('data.template.code', PosterTemplate::CODE_COMMUNITY_POST)
            ->assertJsonPath('data.template.name', '原始海报');

        $this->withToken($token)
            ->putJson('/api/v1/admin/poster-templates/'.$template->public_id, [
                'name' => '更新后的海报',
                'is_default' => true,
                'is_active' => true,
                'background_type' => 'gradient',
                'background_value' => ['stops' => ['#0e799d', '#76df63'], 'angle' => 135],
                'banner_config' => ['label_text' => 'CAMPUS'],
                'body_config' => ['x' => 20, 'y' => 190, 'bg_w' => 290, 'bg_h' => 280],
                'qrcode_config' => ['size' => 80],
                'date_rule' => null,
            ])
            ->assertOk()
            ->assertJsonPath('data.template.name', '更新后的海报')
            ->assertJsonPath('data.template.body_config.x', 20);

        // 更新只改原记录，不产生新行
        $this->assertSame($countBefore, PosterTemplate::query()->count());
        $this->assertDatabaseHas('poster_templates', [
            'id' => $template->id,
            'name' => '更新后的海报',
        ]);

        $this->withToken($token)
            ->deleteJson('/api/v1/admin/poster-templates/'.$template->public_id)
            ->assertOk()
            ->assertJsonPath('data.deleted', true);
        $this->assertDatabaseMissing('poster_templates', ['id' => $template->id]);

        $this->withToken($token)
            ->deleteJson('/api/v1/admin/poster-templates/'.$template->public_id)
            ->assertNotFound();
    }

    public function test_update_invalidates_public_resolved_template_cache(): void
    {
        [, $token] = $this->settingsAdmin('poster-cache-manager');
        $template = $this->createTemplate();

        $this->getJson('/api/v1/poster-templates/'.PosterTemplate::CODE_COMMUNITY_POST)
            ->assertOk()
            ->assertJsonPath('data.template.name', '原始海报');

        $this->withToken($token)
            ->putJson('/api/v1/admin/poster-templates/'.$template->public_id, [
                'name' => '新名称生效',
                'background_type' => 'gradient',
            ])
            ->assertOk();

        $this->getJson('/api/v1/poster-templates/'.PosterTemplate::CODE_COMMUNITY_POST)
            ->assertOk()
            ->assertJsonPath('data.template.name', '新名称生效');
    }

    public function test_custom_params_round_trip_and_reject_reserved_keys(): void
    {
        [, $token] = $this->settingsAdmin('poster-param-manager');
        $template = $this->createTemplate();

        $this->withToken($token)
            ->putJson('/api/v1/admin/poster-templates/'.$template->public_id, [
                'custom_params' => ['service_wechat' => '客服微信 abc123', 'activity_code' => ' 2026 '],
            ])
            ->assertOk()
            ->assertJsonPath('data.template.custom_params.service_wechat', '客服微信 abc123');

        // 公共接口同步返回自定义参数，供小程序端替换 {key}
        $this->getJson('/api/v1/poster-templates/'.PosterTemplate::CODE_COMMUNITY_POST)
            ->assertOk()
            ->assertJsonPath('data.template.custom_params.activity_code', '2026');

        $this->withToken($token)
            ->putJson('/api/v1/admin/poster-templates/'.$template->public_id, [
                'custom_params' => ['title' => '占用系统参数'],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('details.errors.custom_params.0', '参数名 title 为系统保留参数，请更换。');
    }

    public function test_public_resolution_prefers_campus_then_district_city_province_and_global(): void
    {
        $schoolCampus = $this->createCampus('poster-school', '学校模板学校', '浙江省', '杭州市', '西湖区');
        $districtCampus = $this->createCampus('poster-district', '区县模板学校', '浙江省', '杭州市', '西湖区');
        $cityCampus = $this->createCampus('poster-city', '市级模板学校', '浙江省', '杭州市', '滨江区');
        $provinceCampus = $this->createCampus('poster-province', '省级模板学校', '浙江省', '宁波市', null);
        $globalCampus = $this->createCampus('poster-global', '平台模板学校', '北京市', '北京市', null);

        $this->createTemplate(['name' => '平台模板', 'priority' => 500]);
        $this->createTemplate([
            'name' => '省级模板', 'region_level' => 'province', 'region_province' => '浙江省',
        ]);
        $this->createTemplate([
            'name' => '市级模板', 'region_level' => 'city', 'region_province' => '浙江省', 'region_city' => '杭州市',
        ]);
        $this->createTemplate([
            'name' => '区县模板', 'region_level' => 'district', 'region_province' => '浙江省', 'region_city' => '杭州市', 'region_district' => '西湖区',
        ]);
        $this->createTemplate(['name' => '学校模板', 'campus_id' => $schoolCampus->id]);

        foreach ([
            [$schoolCampus, '学校模板'],
            [$districtCampus, '区县模板'],
            [$cityCampus, '市级模板'],
            [$provinceCampus, '省级模板'],
            [$globalCampus, '平台模板'],
        ] as [$campus, $expectedName]) {
            $this->getJson('/api/v1/poster-templates/'.PosterTemplate::CODE_COMMUNITY_POST.'?campus_id='.$campus->id)
                ->assertOk()
                ->assertJsonPath('data.template.name', $expectedName);
        }
    }

    public function test_agents_can_only_manage_templates_in_their_assigned_scope(): void
    {
        $ownCampus = $this->createCampus('poster-agent-own', '代理本校', '浙江省', '杭州市', '西湖区');
        $otherCampus = $this->createCampus('poster-agent-other', '其他学校', '浙江省', '宁波市', '海曙区');
        $ownTemplate = $this->createTemplate(['name' => '本校代理模板', 'campus_id' => $ownCampus->id]);
        $otherTemplate = $this->createTemplate(['name' => '其他学校模板', 'campus_id' => $otherCampus->id]);
        $globalTemplate = $this->createTemplate(['name' => '平台全局模板']);
        $ownRegionTemplate = $this->createTemplate([
            'name' => '本区域模板', 'region_level' => 'city', 'region_province' => '浙江省', 'region_city' => '杭州市',
        ]);
        $otherRegionTemplate = $this->createTemplate([
            'name' => '其他区域模板', 'region_level' => 'city', 'region_province' => '浙江省', 'region_city' => '宁波市',
        ]);

        [$campusAgent, $campusToken] = $this->roleAdmin('poster-campus-agent', 'campus_agent');
        $campusAgent->campuses()->attach($ownCampus->id, ['is_primary' => true]);
        [$regionAgent, $regionToken] = $this->roleAdmin('poster-region-agent', 'region_agent');
        RegionAssignment::query()->create([
            'admin_user_id' => $regionAgent->id,
            'level' => 'city',
            'province' => '浙江省',
            'city' => '杭州市',
        ]);

        $this->withToken($campusToken)->getJson('/api/v1/admin/poster-templates/scope-options')
            ->assertOk()
            ->assertJsonPath('data.scope', 'campus')
            ->assertJsonPath('data.campuses.0.id', $ownCampus->id)
            ->assertJsonCount(1, 'data.campuses');
        $campusItems = $this->withToken($campusToken)->getJson('/api/v1/admin/poster-templates')
            ->assertOk()->json('data.items');
        $this->assertSame(['本校代理模板'], array_column($campusItems, 'name'));
        $this->withToken($campusToken)->getJson('/api/v1/admin/poster-templates/'.$ownTemplate->public_id)->assertOk();
        $this->withToken($campusToken)->getJson('/api/v1/admin/poster-templates/'.$otherTemplate->public_id)->assertForbidden();
        $this->withToken($campusToken)->putJson('/api/v1/admin/poster-templates/'.$otherTemplate->public_id, ['name' => '越权修改'])->assertForbidden();
        $this->withToken($campusToken)->deleteJson('/api/v1/admin/poster-templates/'.$globalTemplate->public_id)->assertForbidden();

        $this->withToken($campusToken)->postJson('/api/v1/admin/poster-templates', [
            'code' => PosterTemplate::CODE_COMMUNITY_POST,
            'name' => '越权新建',
            'background_type' => 'gradient',
            'campus_id' => $otherCampus->id,
        ])->assertUnprocessable();
        $this->withToken($campusToken)->postJson('/api/v1/admin/poster-templates', [
            'code' => PosterTemplate::CODE_COMMUNITY_POST,
            'name' => '自动归属本校',
            'background_type' => 'gradient',
        ])->assertCreated()->assertJsonPath('data.template.campus_id', $ownCampus->id);

        $this->withToken($regionToken)->getJson('/api/v1/admin/poster-templates/scope-options')
            ->assertOk()
            ->assertJsonPath('data.scope', 'region')
            ->assertJsonPath('data.regions.0.level', 'city')
            ->assertJsonPath('data.regions.0.city', '杭州市');
        $regionItems = $this->withToken($regionToken)->getJson('/api/v1/admin/poster-templates')
            ->assertOk()->json('data.items');
        $this->assertSame(['本区域模板'], array_column($regionItems, 'name'));
        $this->withToken($regionToken)->getJson('/api/v1/admin/poster-templates/'.$ownRegionTemplate->public_id)->assertOk();
        $this->withToken($regionToken)->putJson('/api/v1/admin/poster-templates/'.$otherRegionTemplate->public_id, ['name' => '越权修改'])->assertForbidden();
        $this->withToken($regionToken)->postJson('/api/v1/admin/poster-templates', [
            'code' => PosterTemplate::CODE_COMMUNITY_POST,
            'name' => '自动归属本区域',
            'background_type' => 'gradient',
        ])->assertCreated()
            ->assertJsonPath('data.template.region_level', 'city')
            ->assertJsonPath('data.template.region_city', '杭州市');
    }

    public function test_default_flags_are_independent_and_campus_cache_is_invalidated(): void
    {
        [, $token] = $this->settingsAdmin('poster-scope-defaults');
        $campus = $this->createCampus('poster-default-campus', '默认独立学校', '浙江省', '杭州市', '西湖区');
        $payload = [
            'code' => PosterTemplate::CODE_COMMUNITY_POST,
            'background_type' => 'gradient',
            'is_default' => true,
            'is_active' => true,
        ];

        $globalId = $this->withToken($token)->postJson('/api/v1/admin/poster-templates', [
            ...$payload, 'name' => '独立平台默认', 'scope_type' => 'global',
        ])->assertCreated()->json('data.template.id');
        $this->withToken($token)->postJson('/api/v1/admin/poster-templates', [
            ...$payload,
            'name' => '平台配置区域默认',
            'scope_type' => 'region',
            'region_level' => 'city',
            'region_province' => '浙江省',
            'region_city' => '杭州市',
        ])->assertCreated()
            ->assertJsonPath('data.template.scope_type', 'region')
            ->assertJsonPath('data.template.region_city', '杭州市');
        $firstCampusId = $this->withToken($token)->postJson('/api/v1/admin/poster-templates', [
            ...$payload, 'name' => '学校默认一', 'scope_type' => 'campus', 'campus_id' => $campus->id,
        ])->assertCreated()->json('data.template.id');
        $secondCampusPublicId = $this->withToken($token)->postJson('/api/v1/admin/poster-templates', [
            ...$payload, 'name' => '学校默认二', 'scope_type' => 'campus', 'campus_id' => $campus->id,
        ])->assertCreated()->json('data.template.public_id');

        $this->assertDatabaseHas('poster_templates', ['id' => $globalId, 'is_default' => true]);
        $this->assertDatabaseHas('poster_templates', ['id' => $firstCampusId, 'is_default' => false]);
        $this->getJson('/api/v1/poster-templates/'.PosterTemplate::CODE_COMMUNITY_POST.'?campus_id='.$campus->id)
            ->assertOk()->assertJsonPath('data.template.name', '学校默认二');

        $this->withToken($token)->putJson('/api/v1/admin/poster-templates/'.$secondCampusPublicId, [
            'name' => '学校默认二已更新',
        ])->assertOk();
        $this->getJson('/api/v1/poster-templates/'.PosterTemplate::CODE_COMMUNITY_POST.'?campus_id='.$campus->id)
            ->assertOk()->assertJsonPath('data.template.name', '学校默认二已更新');
        $this->getJson('/api/v1/poster-templates/'.PosterTemplate::CODE_COMMUNITY_POST)
            ->assertOk()->assertJsonPath('data.template.name', '独立平台默认');
    }

    private function createCampus(string $code, string $name, ?string $province, ?string $city, ?string $district): Campus
    {
        return Campus::query()->create([
            'public_id' => (string) Str::ulid(),
            'code' => $code,
            'name' => $name,
            'catalog_type' => 'manual',
            'catalog_status' => 'manual',
            'status' => 'active',
            'province' => $province,
            'city' => $city,
            'district' => $district,
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function createTemplate(array $overrides = []): PosterTemplate
    {
        return PosterTemplate::query()->create(array_merge([
            'public_id' => (string) Str::ulid(),
            'code' => PosterTemplate::CODE_COMMUNITY_POST,
            'name' => '原始海报',
            'canvas_width' => 330,
            'canvas_height' => 520,
            'background_type' => 'gradient',
            'background_value' => ['stops' => ['#0e799d', '#19c6d1', '#76df63'], 'angle' => 135],
            'banner_config' => ['label_text' => 'TASK MALL · CAMPUS'],
            'body_config' => ['card_bg' => 'rgba(255,255,255,.96)'],
            'qrcode_config' => ['cta_text' => '扫码查看详情'],
            'priority' => 10,
            'is_default' => true,
            'is_active' => true,
        ], $overrides));
    }

    /** @return array{AdminUser,string} */
    private function roleAdmin(string $account, string $roleCode): array
    {
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => $account,
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', $roleCode)->value('id'));
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account,
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');

        return [$admin, $token];
    }

    /** @return array{AdminUser,string} */
    private function settingsAdmin(string $account): array
    {
        $role = Role::query()->create([
            'code' => $account.'_role',
            'name' => '海报模板管理员',
            'system_role' => false,
        ]);
        $role->permissions()->attach(Permission::query()->where('code', 'settings.manage')->value('id'));
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => $account,
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $admin->roles()->attach($role->id);
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account,
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');

        return [$admin, $token];
    }
}
