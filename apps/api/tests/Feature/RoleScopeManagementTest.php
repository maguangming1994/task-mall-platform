<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleScopeManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_campus_role_requires_campus_and_scopes_admin_data(): void
    {
        $this->seed(RbacSeeder::class);
        $platformToken = $this->platformToken();
        $own = $this->campus('scope-own', 'SCOPE-OWN', '本校');
        $other = $this->campus('scope-other', 'SCOPE-OTHER', '外校');

        $this->withToken($platformToken)->postJson('/api/v1/admin/roles', [
            'code' => 'campus_operator',
            'name' => '校区运营',
            'scope' => 'campus',
            'permission_codes' => ['campus.manage', 'product.manage'],
            'reason' => '按校区运营岗位创建本校范围角色。',
        ])->assertCreated()->assertJsonPath('data.scope', 'campus');

        $this->withToken($platformToken)->postJson('/api/v1/admin/admin-users', [
            'account' => 'campus-operator',
            'display_name' => '校区运营',
            'password' => 'StrongPassword123!',
            'role_codes' => ['campus_operator'],
        ])->assertUnprocessable()->assertJsonPath('details.errors.campus_ids.0', '本校范围的角色必须至少分配一个学校。');

        $this->withToken($platformToken)->postJson('/api/v1/admin/admin-users', [
            'account' => 'campus-operator',
            'display_name' => '校区运营',
            'password' => 'StrongPassword123!',
            'role_codes' => ['campus_operator'],
            'campus_ids' => [$own->public_id],
        ])->assertCreated()->assertJsonPath('data.campuses.0.name', '本校');

        $token = $this->login('campus-operator');
        $campuses = $this->withToken($token)->getJson('/api/v1/admin/campuses')->assertOk()->json('data.items');
        $this->assertSame([$own->public_id], array_column($campuses, 'id'));
        $this->assertNotContains($other->public_id, array_column($campuses, 'id'));

        $this->withToken($token)->postJson('/api/v1/admin/cloud-products', [])
            ->assertStatus(403)
            ->assertJsonPath('code', 'PLATFORM_ADMIN_REQUIRED');
    }

    public function test_global_custom_role_admin_is_not_campus_scoped(): void
    {
        $this->seed(RbacSeeder::class);
        $platformToken = $this->platformToken();
        $this->campus('global-a', 'GLOBAL-A', '学校 A');
        $this->campus('global-b', 'GLOBAL-B', '学校 B');

        $this->withToken($platformToken)->postJson('/api/v1/admin/roles', [
            'code' => 'global_operator',
            'name' => '全局运营',
            'scope' => 'global',
            'permission_codes' => ['campus.manage'],
            'reason' => '按全局运营岗位创建全局范围角色。',
        ])->assertCreated()->assertJsonPath('data.scope', 'global');

        $this->withToken($platformToken)->postJson('/api/v1/admin/admin-users', [
            'account' => 'global-operator',
            'display_name' => '全局运营',
            'password' => 'StrongPassword123!',
            'role_codes' => ['global_operator'],
        ])->assertCreated();

        $token = $this->login('global-operator');
        $campuses = $this->withToken($token)->getJson('/api/v1/admin/campuses')->assertOk()->json('data.items');
        $this->assertCount(2, $campuses);
    }

    public function test_cannot_switch_role_to_campus_when_admin_has_no_campus(): void
    {
        $this->seed(RbacSeeder::class);
        $platformToken = $this->platformToken();

        $this->withToken($platformToken)->postJson('/api/v1/admin/roles', [
            'code' => 'switchable_role',
            'name' => '待切换角色',
            'scope' => 'global',
            'permission_codes' => ['task.view'],
            'reason' => '用于验证切换本校范围前的学校校验。',
        ])->assertCreated();
        $this->withToken($platformToken)->postJson('/api/v1/admin/admin-users', [
            'account' => 'switchable-admin',
            'display_name' => '待切换管理员',
            'password' => 'StrongPassword123!',
            'role_codes' => ['switchable_role'],
        ])->assertCreated();

        $this->withToken($platformToken)->putJson('/api/v1/admin/roles/switchable_role', [
            'name' => '待切换角色',
            'scope' => 'campus',
            'permission_codes' => ['task.view'],
            'reason' => '切换为本校范围。',
        ])->assertUnprocessable()->assertJsonPath('details.errors.scope.0', '该角色已有管理员未绑定学校，请先为其分配学校后再切换为本校范围。');
    }

    public function test_role_management_permission_cannot_be_granted_to_campus_role(): void
    {
        $this->seed(RbacSeeder::class);

        $this->withToken($this->platformToken())->postJson('/api/v1/admin/roles', [
            'code' => 'campus_rbac',
            'name' => '校区角色管理',
            'scope' => 'campus',
            'permission_codes' => ['rbac.manage'],
            'reason' => '验证角色管理权限不能下放到本校范围角色。',
        ])->assertUnprocessable()->assertJsonPath('details.errors.scope.0', '角色管理权限只能授予全局范围的角色。');
    }

    public function test_switching_role_scope_changes_admin_isolation_immediately(): void
    {
        $this->seed(RbacSeeder::class);
        $this->assertSame('campus', Role::query()->where('code', 'campus_agent')->value('scope'));
        $this->assertSame('region', Role::query()->where('code', 'region_agent')->value('scope'));
        $this->assertSame('global', Role::query()->where('code', 'super_admin')->value('scope'));

        $platformToken = $this->platformToken();
        $own = $this->campus('switch-own', 'SWITCH-OWN', '本校');
        $other = $this->campus('switch-other', 'SWITCH-OTHER', '外校');

        $this->withToken($platformToken)->postJson('/api/v1/admin/roles', [
            'code' => 'scope_switch',
            'name' => '范围切换角色',
            'scope' => 'campus',
            'permission_codes' => ['campus.manage'],
            'reason' => '验证角色范围切换对数据隔离的即时影响。',
        ])->assertCreated();
        $this->withToken($platformToken)->postJson('/api/v1/admin/admin-users', [
            'account' => 'scope-switch-admin',
            'display_name' => '范围切换管理员',
            'password' => 'StrongPassword123!',
            'role_codes' => ['scope_switch'],
            'campus_ids' => [$own->public_id],
        ])->assertCreated();

        $token = $this->login('scope-switch-admin');
        $this->assertSame(
            [$own->public_id],
            array_column($this->withToken($token)->getJson('/api/v1/admin/campuses')->assertOk()->json('data.items'), 'id'),
        );
        $this->withToken($token)->getJson('/api/v1/admin/campuses/'.$other->public_id)
            ->assertStatus(403)
            ->assertJsonPath('code', 'CAMPUS_SCOPE_DENIED');

        $this->withToken($platformToken)->putJson('/api/v1/admin/roles/scope_switch', [
            'name' => '范围切换角色',
            'scope' => 'global',
            'permission_codes' => ['campus.manage'],
            'reason' => '切换为全局范围，验证隔离即时解除。',
        ])->assertOk()->assertJsonPath('data.scope', 'global');

        $this->assertCount(2, $this->withToken($token)->getJson('/api/v1/admin/campuses')->assertOk()->json('data.items'));
        $this->withToken($token)->getJson('/api/v1/admin/campuses/'.$other->public_id)->assertOk();

        $this->withToken($platformToken)->putJson('/api/v1/admin/roles/scope_switch', [
            'name' => '范围切换角色',
            'scope' => 'campus',
            'permission_codes' => ['campus.manage'],
            'reason' => '切换回本校范围，验证隔离即时恢复。',
        ])->assertOk()->assertJsonPath('data.scope', 'campus');

        $this->assertCount(1, $this->withToken($token)->getJson('/api/v1/admin/campuses')->assertOk()->json('data.items'));
        $this->withToken($token)->getJson('/api/v1/admin/campuses/'.$other->public_id)
            ->assertStatus(403)
            ->assertJsonPath('code', 'CAMPUS_SCOPE_DENIED');
    }

    private function platformToken(): string
    {
        $admin = AdminUser::query()->create([
            'account' => 'role-scope-platform',
            'display_name' => '平台管理员',
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));

        return $this->login($admin->account);
    }

    private function login(string $account): string
    {
        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account,
            'password' => 'StrongPassword123!',
        ])->assertOk()->json('data.access_token');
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
}
