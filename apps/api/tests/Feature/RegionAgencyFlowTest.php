<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegionAgencyFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_assign_independent_province_city_and_district_scopes(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->createAdmin('region-root', 'super_admin');
        $agent = $this->createAdmin('region-agent-one', 'region_agent');
        Campus::query()->create(['code' => 'nc-one', 'name' => '南昌一校', 'province' => '江西省', 'city' => '南昌市', 'district' => '红谷滩区', 'status' => 'active']);
        Campus::query()->create(['code' => 'nc-two', 'name' => '南昌二校', 'province' => '江西省', 'city' => '南昌市', 'district' => '青山湖区', 'status' => 'active']);
        $token = $this->login($root);

        $this->withToken($token)->getJson('/api/v1/admin/region-agent-regions')
            ->assertOk()
            ->assertJsonCount(2, 'data.items');

        $this->withToken($token)->putJson("/api/v1/admin/region-agents/{$agent->public_id}/assignments", [
            'assignments' => [
                ['level' => 'province', 'province' => '江西省'],
                ['level' => 'city', 'province' => '江西省', 'city' => '南昌市'],
                ['level' => 'district', 'province' => '江西省', 'city' => '南昌市', 'district' => '红谷滩区'],
            ],
            'reason' => '测试省市区三级区域分配',
        ])->assertOk()
            ->assertJsonCount(3, 'data.assignments')
            ->assertJsonPath('data.campuses_count', 2);

        $this->assertDatabaseHas('admin_user_region', [
            'admin_user_id' => $agent->id,
            'level' => 'district',
            'province' => '江西省',
            'city' => '南昌市',
            'district' => '红谷滩区',
        ]);
        $this->assertDatabaseCount('admin_user_campus', 0);
        $this->assertDatabaseHas('operation_logs', ['action' => 'region_agent.assignments_update']);

        $this->withToken($token)->getJson('/api/v1/admin/region-agents?level=district')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.summary.province_agents', 1)
            ->assertJsonPath('data.summary.city_agents', 1)
            ->assertJsonPath('data.summary.district_agents', 1);
    }

    public function test_region_assignment_validates_role_and_hierarchy(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->createAdmin('region-validation-root', 'super_admin');
        $regionAgent = $this->createAdmin('region-validation-agent', 'region_agent');
        $campusAgent = $this->createAdmin('region-validation-campus-agent', 'campus_agent');
        Campus::query()->create(['code' => 'region-validation-campus', 'name' => '区域校验学校', 'province' => '江西省', 'city' => '南昌市', 'district' => '红谷滩区', 'status' => 'active']);
        $token = $this->login($root);

        $response = $this->withToken($token)->putJson("/api/v1/admin/region-agents/{$regionAgent->public_id}/assignments", [
            'assignments' => [['level' => 'district', 'province' => '江西省', 'city' => '南昌市']],
            'reason' => '校验区县必填',
        ])->assertUnprocessable();
        $this->assertSame('区县级经销商必须选择区县。', $response->json('details.errors')['assignments.0.district'][0] ?? null);

        $this->withToken($token)->putJson("/api/v1/admin/region-agents/{$regionAgent->public_id}/assignments", [
            'assignments' => [['level' => 'province', 'province' => '不存在省']],
            'reason' => '校验区域必须存在',
        ])->assertUnprocessable();

        $this->withToken($token)->putJson("/api/v1/admin/region-agents/{$campusAgent->public_id}/assignments", [
            'assignments' => [['level' => 'province', 'province' => '江西省']],
            'reason' => '校验角色独立',
        ])->assertUnprocessable()
            ->assertJsonPath('details.errors.assignments.0', '只能为状态正常且具有“省市区经销商”角色的账号分配区域。');
    }

    public function test_province_agent_can_switch_between_covered_schools_but_not_outside_schools(): void
    {
        $this->seed(RbacSeeder::class);
        $agent = $this->createAdmin('province-scoped-agent', 'region_agent');
        $first = Campus::query()->create(['code' => 'jiangxi-nc', 'name' => '江西南昌学校', 'province' => '江西省', 'city' => '南昌市', 'district' => '红谷滩区', 'status' => 'active']);
        $second = Campus::query()->create(['code' => 'jiangxi-gz', 'name' => '江西赣州学校', 'province' => '江西省', 'city' => '赣州市', 'district' => '章贡区', 'status' => 'active']);
        $outside = Campus::query()->create(['code' => 'zhejiang-hz', 'name' => '浙江杭州学校', 'province' => '浙江省', 'city' => '杭州市', 'district' => '滨江区', 'status' => 'active']);
        $agent->regionAssignments()->create(['level' => 'province', 'province' => '江西省']);
        $firstUser = User::factory()->create(['campus_id' => $first->id, 'nickname' => '南昌用户']);
        $secondUser = User::factory()->create(['campus_id' => $second->id, 'nickname' => '赣州用户']);
        User::factory()->create(['campus_id' => $outside->id, 'nickname' => '杭州用户']);
        $token = $this->login($agent);

        $this->withToken($token)->getJson('/api/v1/admin/me')
            ->assertOk()
            ->assertJsonCount(2, 'data.campuses');

        $this->withToken($token)->getJson('/api/v1/admin/campuses')
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.summary.total', 2);

        $this->withToken($token)->withHeader('X-Campus-Id', $second->public_id)
            ->getJson('/api/v1/admin/user-center/users')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $secondUser->public_id);

        $this->withToken($token)->withHeader('X-Campus-Id', $first->public_id)
            ->getJson('/api/v1/admin/user-center/users')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $firstUser->public_id);

        $this->withToken($token)->withHeader('X-Campus-Id', $outside->public_id)
            ->getJson('/api/v1/admin/me')
            ->assertForbidden()
            ->assertJsonPath('code', 'CAMPUS_SCOPE_DENIED');

        $this->withToken($token)->withHeader('X-Campus-Id', $first->public_id)
            ->getJson('/api/v1/admin/campuses/'.$outside->public_id)
            ->assertForbidden()
            ->assertJsonPath('code', 'CAMPUS_SCOPE_DENIED');
    }

    public function test_city_and_district_agents_have_distinct_narrower_scopes(): void
    {
        $this->seed(RbacSeeder::class);
        $cityAgent = $this->createAdmin('city-scoped-agent', 'region_agent');
        $districtAgent = $this->createAdmin('district-scoped-agent', 'region_agent');
        Campus::query()->create(['code' => 'city-honggutan', 'name' => '红谷滩学校', 'province' => '江西省', 'city' => '南昌市', 'district' => '红谷滩区', 'status' => 'active']);
        Campus::query()->create(['code' => 'city-qingshanhu', 'name' => '青山湖学校', 'province' => '江西省', 'city' => '南昌市', 'district' => '青山湖区', 'status' => 'active']);
        Campus::query()->create(['code' => 'city-ganzhou', 'name' => '赣州学校', 'province' => '江西省', 'city' => '赣州市', 'district' => '章贡区', 'status' => 'active']);
        $cityAgent->regionAssignments()->create(['level' => 'city', 'province' => '江西省', 'city' => '南昌市']);
        $districtAgent->regionAssignments()->create(['level' => 'district', 'province' => '江西省', 'city' => '南昌市', 'district' => '红谷滩区']);

        $this->withToken($this->login($cityAgent))->getJson('/api/v1/admin/campuses')
            ->assertOk()
            ->assertJsonCount(2, 'data.items');

        $this->withToken($this->login($districtAgent))->getJson('/api/v1/admin/campuses')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.code', 'city-honggutan');
    }

    public function test_unassigned_region_agent_can_read_identity_but_cannot_open_business_data(): void
    {
        $this->seed(RbacSeeder::class);
        $agent = $this->createAdmin('unassigned-region-agent', 'region_agent');
        $token = $this->login($agent);

        $this->withToken($token)->getJson('/api/v1/admin/me')
            ->assertOk()
            ->assertJsonCount(0, 'data.campuses');
        $this->withToken($token)->getJson('/api/v1/admin/campuses')
            ->assertForbidden()
            ->assertJsonPath('code', 'CAMPUS_NOT_ASSIGNED');
    }

    private function createAdmin(string $account, string $role): AdminUser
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
