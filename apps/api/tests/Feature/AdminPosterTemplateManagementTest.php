<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Permission;
use App\Modules\Admin\Models\Role;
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

    private function createTemplate(): PosterTemplate
    {
        return PosterTemplate::query()->create([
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
        ]);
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
