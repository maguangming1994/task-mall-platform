<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Audit\Models\OperationLog;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Campus\Models\Campus;
use App\Modules\Push\Models\PushTeam;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class RbacAndAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_platform_admin_has_frontend_publish_permission(): void
    {
        $this->seed(RbacSeeder::class);
        $admin = AdminUser::query()->create([
            'account' => 'publisher-test',
            'display_name' => '平台发布测试员',
            'password' => 'local-password-only',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'platform_admin')->value('id'));

        $this->assertTrue($admin->hasPermission('task.frontend_publish'));
        $this->assertFalse($admin->hasPermission('finance.manage'));
        $this->assertDatabaseCount('roles', 15);
    }

    public function test_operations_admin_cannot_send_robot_messages(): void
    {
        $this->seed(RbacSeeder::class);
        $admin = AdminUser::query()->create([
            'account' => 'operations-robot-test',
            'display_name' => '运营机器人测试员',
            'password' => 'local-password-only',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'operations_admin')->value('id'));

        $this->assertTrue($admin->hasPermission('robot.view'));
        $this->assertTrue($admin->hasPermission('robot.settings_manage'));
        $this->assertFalse($admin->hasPermission('robot.message_send'));

        $superAdmin = AdminUser::query()->create([
            'account' => 'super-robot-test',
            'display_name' => '超级管理员机器人测试',
            'password' => 'local-password-only',
        ]);
        $superAdmin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));
        $this->assertTrue($superAdmin->hasPermission('robot.message_send'));
    }

    public function test_push_permissions_follow_school_and_region_scope(): void
    {
        $this->seed(RbacSeeder::class);
        $fullPush = ['push.view', 'push.team_manage', 'push.member_manage', 'push.rule_manage', 'push.task_manage', 'push.review', 'push.settle', 'push.admin_manage'];
        $scopedPush = ['push.view', 'push.team_manage', 'push.member_manage', 'push.review', 'push.admin_manage', 'user.view_masked', 'audit.view_own'];

        $pushRole = Role::query()->where('code', 'push_operator')->with('permissions')->firstOrFail();
        $this->assertSame('地推运营', $pushRole->name);
        $this->assertSame('global', $pushRole->scope);
        $this->assertEqualsCanonicalizing(
            [...$fullPush, 'user.view_masked', 'audit.view_own'],
            $pushRole->permissions->pluck('code')->all(),
        );

        foreach ([['region_push_operator', 'region', '区域地推运营'], ['campus_push_operator', 'campus', '本校地推运营']] as [$code, $scope, $name]) {
            $role = Role::query()->where('code', $code)->with('permissions')->firstOrFail();
            $this->assertSame($name, $role->name);
            $this->assertSame($scope, $role->scope);
            $this->assertEqualsCanonicalizing($scopedPush, $role->permissions->pluck('code')->all());
        }

        foreach (['campus_agent', 'region_agent'] as $code) {
            $permissions = Role::query()->where('code', $code)->with('permissions')->firstOrFail()->permissions->pluck('code')->all();
            $this->assertEmpty(array_diff($scopedPush, $permissions), $code.' 应能查看并管理本区域地推。');
            $this->assertEmpty(array_intersect(['push.rule_manage', 'push.task_manage', 'push.settle'], $permissions), $code.' 不应拥有全局地推配置权。');
        }

        foreach (['operations_admin', 'task_reviewer', 'customer_service', 'finance'] as $code) {
            $permissions = Role::query()->where('code', $code)->with('permissions')->firstOrFail()->permissions->pluck('code')->all();
            $this->assertEmpty(array_intersect($fullPush, $permissions), $code.' 不应持有地推权限。');
        }

        $platformPermissions = Role::query()->where('code', 'platform_admin')->with('permissions')->firstOrFail()->permissions->pluck('code')->all();
        $this->assertEmpty(array_diff($fullPush, $platformPermissions));

        $superAdminPermissions = Role::query()->where('code', 'super_admin')->with('permissions')->firstOrFail()->permissions->pluck('code')->all();
        $this->assertEmpty(array_diff($fullPush, $superAdminPermissions));

        $admin = AdminUser::query()->create([
            'account' => 'push-operator-test',
            'display_name' => '地推运营测试员',
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $admin->roles()->attach($pushRole->id);
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'push-operator-test',
            'password' => 'StrongPassword123!',
        ])->assertOk()->json('data.access_token');

        $this->withToken($token)->getJson('/api/v1/admin/push/teams')->assertOk();
        $this->withToken($token)->getJson('/api/v1/admin/task-submissions')->assertForbidden();
    }

    public function test_campus_agent_can_only_create_push_operator_for_own_campus(): void
    {
        $this->seed(RbacSeeder::class);
        $campus = Campus::query()->create(['code' => 'push-scope-a', 'name' => '地推A校', 'province' => '广东省', 'city' => '广州市', 'status' => 'active']);
        $outside = Campus::query()->create(['code' => 'push-scope-b', 'name' => '地推B校', 'province' => '广东省', 'city' => '深圳市', 'status' => 'active']);
        $agent = AdminUser::query()->create([
            'account' => 'push-campus-agent',
            'display_name' => 'A校代理',
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $agent->roles()->attach(Role::query()->where('code', 'campus_agent')->value('id'));
        $agent->campuses()->attach($campus->id, ['is_primary' => true]);
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'push-campus-agent',
            'password' => 'StrongPassword123!',
        ])->assertOk()->json('data.access_token');

        $created = $this->withToken($token)->postJson('/api/v1/admin/push/admins', [
            'account' => 'push-a-operator',
            'display_name' => 'A校地推运营',
            'password' => 'PushPassword123',
            'scope' => 'campus',
            'campus_id' => $campus->public_id,
        ])->assertCreated()->assertJsonPath('data.role_code', 'campus_push_operator');

        $operatorId = $created->json('data.id');
        $this->assertDatabaseHas('admin_user_campus', ['admin_user_id' => AdminUser::query()->where('public_id', $operatorId)->value('id'), 'campus_id' => $campus->id]);

        $this->withToken($token)->postJson('/api/v1/admin/push/admins', [
            'account' => 'push-b-operator',
            'display_name' => 'B校地推运营',
            'password' => 'PushPassword123',
            'scope' => 'campus',
            'campus_id' => $outside->public_id,
        ])->assertUnprocessable();

        $this->withToken($token)->getJson('/api/v1/admin/push/admins')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.account', 'push-a-operator');

        PushTeam::query()->create(['campus_id' => $campus->id, 'name' => 'A校地推团队']);
        PushTeam::query()->create(['campus_id' => $outside->id, 'name' => 'B校地推团队']);

        $teams = $this->withToken($token)->getJson('/api/v1/admin/push/teams')->assertOk()->json('data.items');
        $this->assertSame(['A校地推团队'], array_column($teams, 'name'));

        $this->withToken($token)->postJson('/api/v1/admin/push/teams', [
            'campus_id' => $outside->id,
            'name' => '越权团队',
        ])->assertUnprocessable();
    }

    public function test_region_agent_sees_push_data_across_assigned_campuses(): void
    {
        $this->seed(RbacSeeder::class);
        $first = Campus::query()->create(['code' => 'push-region-a', 'name' => '区域A校', 'province' => '广东省', 'city' => '广州市', 'status' => 'active']);
        $second = Campus::query()->create(['code' => 'push-region-b', 'name' => '区域B校', 'province' => '广东省', 'city' => '深圳市', 'status' => 'active']);
        $outside = Campus::query()->create(['code' => 'push-region-c', 'name' => '外省C校', 'province' => '湖南省', 'city' => '长沙市', 'status' => 'active']);
        $agent = AdminUser::query()->create([
            'account' => 'push-region-agent',
            'display_name' => '广东区域代理',
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $agent->roles()->attach(Role::query()->where('code', 'region_agent')->value('id'));
        $agent->regionAssignments()->create(['level' => 'province', 'province' => '广东省']);
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'push-region-agent',
            'password' => 'StrongPassword123!',
        ])->assertOk()->json('data.access_token');

        PushTeam::query()->create(['campus_id' => $first->id, 'name' => '区域A团队']);
        PushTeam::query()->create(['campus_id' => $second->id, 'name' => '区域B团队']);
        PushTeam::query()->create(['campus_id' => $outside->id, 'name' => '外省团队']);

        $teams = $this->withToken($token)->getJson('/api/v1/admin/push/teams')->assertOk()->json('data.items');
        $names = array_column($teams, 'name');
        sort($names);
        $this->assertSame(['区域A团队', '区域B团队'], $names);
    }

    public function test_operation_logs_are_append_only(): void
    {
        $log = app(AuditLogger::class)->record(
            null,
            'auth.test',
            'user',
            '01TESTSUBJECT0000000000000',
            null,
            ['status' => 'active'],
            'I1 audit test',
        );

        $this->assertDatabaseHas('operation_logs', ['action' => 'auth.test']);

        $this->expectException(LogicException::class);
        OperationLog::query()->findOrFail($log->id)->update(['reason' => 'changed']);
    }
}
