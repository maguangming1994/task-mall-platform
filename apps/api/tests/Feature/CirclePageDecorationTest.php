<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Circle\Models\Circle;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/**
 * 圈子 DIY 装修：后台保存 5 个一级页面，用户端仅拉取已启用页面。
 */
class CirclePageDecorationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seed(DatabaseSeeder::class);
    }

    public function test_admin_can_save_circle_decoration_and_member_can_read_enabled_pages(): void
    {
        $circle = $this->createCircle();
        [, $adminToken] = $this->loginAdmin();
        [$memberToken] = $this->phoneLoginUnbound('13800139601');
        $this->withToken($memberToken)->postJson('/api/v1/circles/join-by-code', ['code' => 'DIY2026'])->assertOk();

        // 保存圈首页 + 动态页；非法组件类型会被清洗
        $this->withToken($adminToken)->putJson('/api/v1/admin/circles/'.$circle->public_id.'/decoration', [
            'pages' => [
                'home' => [
                    'title' => '考研互助圈',
                    'sections' => [
                        ['id' => 's1', 'type' => 'rich_text', 'enabled' => true, 'props' => ['content' => '欢迎来到圈子']],
                        ['id' => 's2', 'type' => 'not_allowed_type', 'enabled' => true, 'props' => []],
                    ],
                ],
                'posts' => [
                    'sections' => [
                        ['id' => 's3', 'type' => 'post_list', 'enabled' => true, 'props' => ['title' => '圈内动态', 'limit' => 10]],
                    ],
                ],
            ],
            'enabled' => ['home' => true, 'posts' => true],
        ])->assertOk()
            ->assertJsonPath('data.enabled.home', true)
            ->assertJsonPath('data.pages.home.title', '考研互助圈')
            ->assertJsonCount(1, 'data.pages.home.sections')
            ->assertJsonPath('data.pages.home.sections.0.type', 'rich_text');

        // 用户端：圈成员可拿到已启用页面
        $pages = $this->withToken($memberToken)->withHeaders(['X-Circle-Id' => $circle->public_id])
            ->getJson('/api/v1/circles/'.$circle->public_id.'/decoration')
            ->assertOk()
            ->json('data.pages');
        $this->assertArrayHasKey('home', $pages);
        $this->assertArrayHasKey('posts', $pages);
        $this->assertArrayNotHasKey('tasks', $pages);
        $this->assertSame('rich_text', $pages['home']['sections'][0]['type']);

        // 停用圈首页后，用户端回落默认布局
        $this->withToken($adminToken)->putJson('/api/v1/admin/circles/'.$circle->public_id.'/decoration', [
            'enabled' => ['home' => false],
        ])->assertOk()->assertJsonPath('data.enabled.home', false);

        $pagesAfterDisable = $this->withToken($memberToken)->withHeaders(['X-Circle-Id' => $circle->public_id])
            ->getJson('/api/v1/circles/'.$circle->public_id.'/decoration')
            ->assertOk()
            ->json('data.pages');
        $this->assertArrayNotHasKey('home', $pagesAfterDisable);
        $this->assertArrayHasKey('posts', $pagesAfterDisable);
    }

    public function test_non_member_cannot_read_circle_decoration(): void
    {
        $circle = $this->createCircle();
        [$outsiderToken] = $this->phoneLoginUnbound('13800139602');

        $this->withToken($outsiderToken)->withHeaders(['X-Circle-Id' => $circle->public_id])
            ->getJson('/api/v1/circles/'.$circle->public_id.'/decoration')
            ->assertStatus(403)
            ->assertJsonPath('code', 'CIRCLE_MEMBERSHIP_REQUIRED');
    }

    public function test_reset_removes_all_circle_decoration(): void
    {
        $circle = $this->createCircle();
        [, $adminToken] = $this->loginAdmin();

        $this->withToken($adminToken)->putJson('/api/v1/admin/circles/'.$circle->public_id.'/decoration', [
            'pages' => ['home' => ['sections' => [['id' => 'a', 'type' => 'rich_text', 'enabled' => true, 'props' => ['content' => 'hi']]]]],
            'enabled' => ['home' => true],
        ])->assertOk();

        $this->withToken($adminToken)->deleteJson('/api/v1/admin/circles/'.$circle->public_id.'/decoration')
            ->assertOk()
            ->assertJsonPath('data.enabled.home', false)
            ->assertJsonCount(0, 'data.pages.home.sections');
    }

    private function createCircle(): Circle
    {
        return Circle::query()->create([
            'campus_id' => null,
            'access_mode' => Circle::ACCESS_CODE,
            'join_code' => 'DIY2026',
            'name' => 'DIY 装修测试圈',
            'category' => 'study',
            'is_published' => true,
        ]);
    }

    /**
     * @return array{0: AdminUser, 1: string}
     */
    private function loginAdmin(): array
    {
        $admin = AdminUser::query()->create([
            'account' => 'circle-decoration-admin',
            'display_name' => '圈子装修管理员',
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));
        $login = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'circle-decoration-admin',
            'password' => 'StrongPassword123!',
        ])->assertOk();

        return [$admin, $login->json('data.access_token')];
    }

    /**
     * @return array{0: string, 1: User}
     */
    private function phoneLoginUnbound(string $phone): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'circle-diy-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();
        $user = User::query()->where('public_id', $login->json('data.user.id'))->firstOrFail();

        return [$login->json('data.access_token'), $user];
    }
}
