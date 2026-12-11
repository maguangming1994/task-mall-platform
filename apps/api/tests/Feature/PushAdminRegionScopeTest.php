<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PushAdminRegionScopeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
    }

    public function test_region_agent_cannot_assign_push_admin_outside_own_region(): void
    {
        Campus::query()->create(['code' => 'GD-SZ', 'name' => '深圳大学', 'province' => '广东省', 'city' => '深圳市', 'district' => '南山区', 'address' => '深圳', 'status' => 'active']);
        Campus::query()->create(['code' => 'JX-GZ', 'name' => '赣南师大', 'province' => '江西省', 'city' => '赣州市', 'district' => '章贡区', 'address' => '赣州', 'status' => 'active']);

        $this->regionAgent('push-region-guard-a', '广东省');
        $token = $this->login('push-region-guard-a');
        $recent = ['X-Admin-Recent-Verification' => base64_encode('push-region-guard-a:AdminPassword12345!:'.time())];

        // 越权：把地推账号分配到江西省（不在自身管辖的广东省内）。
        $this->withToken($token)->withHeaders($recent)
            ->postJson('/api/v1/admin/push/admins', [
                'account' => 'push-out-of-scope', 'display_name' => '越权地推', 'password' => 'AdminPassword12345!',
                'scope' => 'region',
                'regions' => [['level' => 'province', 'province' => '江西省']],
            ])->assertStatus(422);

        $this->assertDatabaseMissing('admin_users', ['account' => 'push-out-of-scope']);
    }

    public function test_region_agent_can_assign_push_admin_within_own_region(): void
    {
        Campus::query()->create(['code' => 'GD-SZ2', 'name' => '深圳职院', 'province' => '广东省', 'city' => '深圳市', 'district' => '南山区', 'address' => '深圳', 'status' => 'active']);

        $this->regionAgent('push-region-guard-b', '广东省');
        $token = $this->login('push-region-guard-b');
        $recent = ['X-Admin-Recent-Verification' => base64_encode('push-region-guard-b:AdminPassword12345!:'.time())];

        $this->withToken($token)->withHeaders($recent)
            ->postJson('/api/v1/admin/push/admins', [
                'account' => 'push-in-scope', 'display_name' => '合规地推', 'password' => 'AdminPassword12345!',
                'scope' => 'region',
                'regions' => [['level' => 'province', 'province' => '广东省']],
            ])->assertCreated()->assertJsonPath('data.role_code', 'region_push_operator');
    }

    public function test_super_admin_can_assign_push_admin_to_any_region(): void
    {
        Campus::query()->create(['code' => 'JX-GZ2', 'name' => '赣南师大2', 'province' => '江西省', 'city' => '赣州市', 'district' => '章贡区', 'address' => '赣州', 'status' => 'active']);

        $this->superAdmin('push-region-super');
        $token = $this->login('push-region-super');
        $recent = ['X-Admin-Recent-Verification' => base64_encode('push-region-super:AdminPassword12345!:'.time())];

        $this->withToken($token)->withHeaders($recent)
            ->postJson('/api/v1/admin/push/admins', [
                'account' => 'push-super-any', 'display_name' => '全局地推', 'password' => 'AdminPassword12345!',
                'scope' => 'region',
                'regions' => [['level' => 'province', 'province' => '江西省']],
            ])->assertCreated();
    }

    private function regionAgent(string $account, string $province): AdminUser
    {
        $admin = AdminUser::query()->create(['account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!', 'status' => 'active']);
        $admin->roles()->attach(Role::query()->where('code', 'region_agent')->value('id'));
        $admin->regionAssignments()->create(['level' => 'province', 'province' => $province]);

        return $admin;
    }

    private function superAdmin(string $account): AdminUser
    {
        $admin = AdminUser::query()->create(['account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!', 'status' => 'active']);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));

        return $admin;
    }

    private function login(string $account): string
    {
        return $this->postJson('/api/v1/admin/auth/login', ['account' => $account, 'password' => 'AdminPassword12345!'])
            ->assertOk()->json('data.access_token');
    }
}
