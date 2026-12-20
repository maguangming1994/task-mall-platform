<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Models\UserIdentity;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Campus\Models\Campus;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserCenterFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_operations_center_uses_masked_identity_and_safe_growth_rules(): void
    {
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
        $admin = AdminUser::query()->create([
            'account' => 'user-operations-admin',
            'display_name' => '用户运营管理员',
            'password' => 'AdminPassword12345!',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'platform_admin')->value('id'));
        $user = User::factory()->create([
            'nickname' => '运营中心样例用户',
            'phone' => '13800138088',
            'phone_verified_at' => now(),
            'profile_completed_at' => now(),
            'status' => 'active',
        ]);
        UserIdentity::query()->create([
            'user_id' => $user->id,
            'provider' => 'wechat_mini',
            'provider_user_id' => hash('sha256', 'admin-user-center-openid'),
            'provider_user_value' => 'admin-user-center-openid',
            'metadata' => ['source' => 'test'],
            'last_login_at' => now(),
        ]);
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'user-operations-admin',
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');

        $this->withToken($token)->getJson('/api/v1/admin/user-center/overview')
            ->assertOk()
            ->assertJsonPath('data.policies.real_name_collection_enabled', false)
            ->assertJsonPath('data.policies.self_registration_enabled', true)
            ->assertJsonCount(4, 'data.level_rules');

        $this->withToken($token)->getJson('/api/v1/admin/user-center/users')
            ->assertOk()
            ->assertJsonPath('data.privacy.phone_masked_by_default', true)
            ->assertJsonPath('data.privacy.bulk_export_enabled', false)
            ->assertJsonPath('data.items.0.phone_masked', '138****8088')
            ->assertJsonPath('data.items.0.real_name_status', 'not_collected')
            ->assertJsonPath('data.items.0.verification.wechat', true);

        $this->withToken($token)->getJson('/api/v1/admin/user-center/verifications')
            ->assertOk()
            ->assertJsonPath('data.identity_policy.collect_id_number', false)
            ->assertJsonPath('data.identity_policy.collect_id_images', false)
            ->assertJsonPath('data.items.0.real_name_status', 'not_collected')
            ->assertJsonPath('data.items.0.wechat_bound', true);
    }

    public function test_user_list_paginates_beyond_first_page_and_search_accepts_wechat_name_and_uid(): void
    {
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
        $token = $this->platformAdminToken('user-list-paging-admin');

        User::factory()->count(25)->create(['status' => 'active']);
        $this->withToken($token)->getJson('/api/v1/admin/user-center/users?page=2&page_size=20')
            ->assertOk()
            ->assertJsonPath('data.pagination.page', 2)
            ->assertJsonPath('data.pagination.total', 25)
            ->assertJsonCount(5, 'data.items');

        $phone = '13800138099';
        $user = User::factory()->create([
            'nickname' => '已是微信头像用户',
            'phone' => $phone,
            'phone_hash' => app(PhoneVerificationService::class)->phoneHash($phone),
            'status' => 'active',
        ]);
        UserIdentity::query()->create([
            'user_id' => $user->id,
            'provider' => 'wechat_oa',
            'provider_user_id' => hash('sha256', 'user-list-search-openid'),
            'provider_user_value' => 'user-list-search-openid',
            'metadata' => ['wechat_profile' => ['nickname' => '微信昵称小赵']],
            'last_login_at' => now(),
        ]);

        foreach (['微信昵称小赵', '+86 138-0013-8099', 'UID '.$user->public_id] as $keyword) {
            $this->withToken($token)
                ->getJson('/api/v1/admin/user-center/users?keyword='.urlencode($keyword))
                ->assertOk()
                ->assertJsonPath('data.pagination.total', 1)
                ->assertJsonPath('data.items.0.id', $user->public_id);
        }
    }

    public function test_platform_admin_user_list_ignores_leftover_campus_scope(): void
    {
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
        $token = $this->platformAdminToken('user-list-campus-admin');
        $campusA = Campus::query()->create(['code' => 'paging-a', 'name' => '分页学校 A', 'status' => 'active']);
        $campusB = Campus::query()->create(['code' => 'paging-b', 'name' => '分页学校 B', 'status' => 'active']);
        $user = User::factory()->create(['campus_id' => $campusB->id, 'nickname' => '外校可见用户', 'status' => 'active']);

        $this->withToken($token)
            ->withHeader('X-Campus-Id', $campusA->public_id)
            ->getJson('/api/v1/admin/user-center/users?keyword='.urlencode('外校可见用户'))
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $user->public_id);
    }

    private function platformAdminToken(string $account): string
    {
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => '用户列表测试管理员',
            'password' => 'AdminPassword12345!',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'platform_admin')->value('id'));

        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account,
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
    }
}
