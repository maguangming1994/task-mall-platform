<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreMember;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class StoreManagerPortalTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->campus = Campus::query()->firstOrFail();
    }

    public function test_phone_login_creates_portal_account_and_forces_password_change(): void
    {
        [$user, $store] = $this->makeStoreManager('13800018001');

        $login = $this->postJson('/api/v1/admin/auth/login', [
            'account' => '13800018001',
            'password' => '123456',
        ])->assertOk()
            ->assertJsonPath('data.admin.must_change_password', true)
            ->assertJsonPath('data.admin.is_store_manager', true)
            ->assertJsonPath('data.admin.roles.0', 'store_manager');

        $navigation = $login->json('data.navigation');
        $this->assertCount(1, $navigation);
        $this->assertSame('manager', $navigation[0]['code']);
        $this->assertSame('/manager', $navigation[0]['path']);

        $token = $login->json('data.access_token');

        // 强制改密前，除账号自身状态接口外一律拦截。
        $this->withToken($token)->getJson('/api/v1/admin/manager/stores')
            ->assertForbidden()
            ->assertJsonPath('code', 'ADMIN_PASSWORD_CHANGE_REQUIRED');
        $this->withToken($token)->withHeader('X-Store-Id', $store->public_id)
            ->getJson('/api/v1/store-manager/profile')
            ->assertForbidden()
            ->assertJsonPath('code', 'ADMIN_PASSWORD_CHANGE_REQUIRED');

        $this->withToken($token)->putJson('/api/v1/admin/auth/password', [
            'current_password' => '123456',
            'new_password' => 'ManagerPass12345',
            'new_password_confirmation' => 'ManagerPass12345',
        ])->assertNoContent();

        $this->withToken($token)->getJson('/api/v1/admin/me')
            ->assertOk()
            ->assertJsonPath('data.must_change_password', false);

        $this->withToken($token)->getJson('/api/v1/admin/manager/stores')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $store->public_id)
            ->assertJsonPath('data.items.0.role', 'owner');

        // 缺少门店选择时明确提示先选店。
        $this->flushHeaders();
        $this->withToken($token)->getJson('/api/v1/store-manager/profile')
            ->assertBadRequest()
            ->assertJsonPath('code', 'STORE_REQUIRED');

        $this->withToken($token)->withHeader('X-Store-Id', $store->public_id)
            ->getJson('/api/v1/store-manager/profile')
            ->assertOk()
            ->assertJsonPath('data.store.id', $store->public_id)
            ->assertJsonPath('data.member.role', 'owner');

        // 跨店访问会被拒绝。

        [$otherUser] = $this->makeStoreManager('13800018002', '另一家门店');
        StoreMember::query()->where('user_id', $otherUser->id)->firstOrFail();
        $otherStore = Store::query()->where('owner_user_id', $otherUser->id)->firstOrFail();
        $this->withToken($token)->withHeader('X-Store-Id', $otherStore->public_id)
            ->getJson('/api/v1/store-manager/profile')
            ->assertForbidden()
            ->assertJsonPath('code', 'STORE_MEMBER_DISABLED');

        $this->assertDatabaseHas('admin_users', [
            'account' => '13800018001',
            'user_id' => $user->id,
            'must_change_password' => false,
        ]);
    }

    public function test_platform_admin_can_reset_manager_password_to_default(): void
    {
        $this->makeStoreManager('13800018003');
        $managerToken = $this->postJson('/api/v1/admin/auth/login', [
            'account' => '13800018003',
            'password' => '123456',
        ])->assertOk()->json('data.access_token');

        $this->withToken($managerToken)->putJson('/api/v1/admin/auth/password', [
            'current_password' => '123456',
            'new_password' => 'ManagerPass12345',
            'new_password_confirmation' => 'ManagerPass12345',
        ])->assertNoContent();

        $admin = $this->admin('operations_admin', 'manager-portal-ops');

        $this->withToken($admin)->postJson('/api/v1/admin/store-managers/reset-password', [
            'phone' => '13800018003',
        ])->assertOk()
            ->assertJsonPath('data.account', '13800018003')
            ->assertJsonPath('data.must_change_password', true);

        // 重置后旧会话失效，旧密码不可用，默认密码重新生效且仍需强制改密。
        $this->withToken($managerToken)->getJson('/api/v1/admin/me')->assertUnauthorized();
        $this->postJson('/api/v1/admin/auth/login', [
            'account' => '13800018003',
            'password' => 'ManagerPass12345',
        ])->assertUnauthorized();
        $this->postJson('/api/v1/admin/auth/login', [
            'account' => '13800018003',
            'password' => '123456',
        ])->assertOk()->assertJsonPath('data.admin.must_change_password', true);

        $record = AdminUser::query()->where('account', '13800018003')->firstOrFail();
        $this->assertTrue((bool) $record->must_change_password);
        $this->assertTrue(Hash::check('123456', $record->password));
    }

    public function test_platform_admin_can_open_store_console_and_write(): void
    {
        [$owner, $store] = $this->makeStoreManager('13800018006');
        $token = $this->admin('operations_admin', 'console-ops');

        $this->withToken($token)->getJson("/api/v1/admin/stores/{$store->public_id}/console-context")
            ->assertOk()
            ->assertJsonPath('data.store.id', $store->public_id)
            ->assertJsonPath('data.capabilities.manage', true);

        // 平台管理员通过后台令牌 + X-Store-Id 复用店长接口。
        $this->withToken($token)->withHeader('X-Store-Id', $store->public_id)
            ->getJson('/api/v1/store-manager/products')
            ->assertOk();

        $this->withToken($token)->withHeader('X-Store-Id', $store->public_id)
            ->putJson('/api/v1/store-manager/store', ['business_status' => 'resting'])
            ->assertOk();

        $this->assertDatabaseHas('stores', ['id' => $store->id, 'business_status' => 'resting']);
        // 平台代操作以门店店主为业务上下文，成员不缺失。
        $this->assertDatabaseHas('store_members', [
            'store_id' => $store->id,
            'user_id' => $owner->id,
            'role' => StoreMember::ROLE_OWNER,
            'status' => 'active',
        ]);
    }

    public function test_view_only_admin_cannot_open_store_console(): void
    {
        [, $store] = $this->makeStoreManager('13800018007');
        $token = $this->admin('auditor', 'console-auditor');

        $this->withToken($token)->getJson("/api/v1/admin/stores/{$store->public_id}/console-context")
            ->assertForbidden()
            ->assertJsonPath('code', 'ADMIN_PERMISSION_DENIED');

        $this->withToken($token)->withHeader('X-Store-Id', $store->public_id)
            ->getJson('/api/v1/store-manager/products')
            ->assertForbidden();
    }

    public function test_campus_agent_cannot_open_store_outside_campus(): void
    {
        [, $store] = $this->makeStoreManager('13800018008');
        $outside = Campus::query()->create(['code' => 'outside-console', 'name' => '外校', 'status' => 'active']);

        $admin = AdminUser::query()->create([
            'account' => 'console-campus-agent',
            'display_name' => '校区代理',
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'campus_agent')->value('id'));
        $admin->campuses()->attach($outside->id, ['is_primary' => true]);
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'console-campus-agent',
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');

        $this->withToken($token)->getJson("/api/v1/admin/stores/{$store->public_id}/console-context")
            ->assertForbidden()
            ->assertJsonPath('code', 'STORE_OUT_OF_SCOPE');

        // 门店工作台接口不经过 admin.campus，由控制台权限层明确拒绝。
        $this->withToken($token)->withHeader('X-Store-Id', $store->public_id)
            ->getJson('/api/v1/store-manager/products')
            ->assertForbidden()
            ->assertJsonPath('code', 'STORE_OUT_OF_SCOPE');
    }

    public function test_non_store_user_cannot_open_portal_account(): void
    {
        User::query()->create([
            'public_id' => (string) Str::ulid(),
            'nickname' => '普通用户',
            'phone' => '13800018004',
            'phone_hash' => app(PhoneVerificationService::class)->phoneHash('13800018004'),
            'phone_verified_at' => now(),
            'campus_id' => $this->campus->id,
            'status' => 'active',
        ]);

        $this->postJson('/api/v1/admin/auth/login', [
            'account' => '13800018004',
            'password' => '123456',
        ])->assertUnauthorized()
            ->assertJsonPath('code', 'ADMIN_AUTH_INVALID_CREDENTIALS');

        $this->assertDatabaseMissing('admin_users', ['account' => '13800018004']);
    }

    public function test_owner_without_member_row_can_login_and_see_owned_store(): void
    {
        [$user, $store] = $this->makeStoreManager('13800018005', '历史店主门店', false);
        $this->assertDatabaseMissing('store_members', ['store_id' => $store->id, 'user_id' => $user->id]);

        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => '13800018005',
            'password' => '123456',
        ])->assertOk()
            ->assertJsonPath('data.admin.must_change_password', true)
            ->json('data.access_token');

        $this->withToken($token)->putJson('/api/v1/admin/auth/password', [
            'current_password' => '123456',
            'new_password' => 'ManagerPass12345',
            'new_password_confirmation' => 'ManagerPass12345',
        ])->assertNoContent();

        // 仅有 stores.owner_user_id 的历史门店也应出现在列表里。
        $this->withToken($token)->getJson('/api/v1/admin/manager/stores')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $store->public_id)
            ->assertJsonPath('data.items.0.role', 'owner');

        // 进入工作台时自动补齐缺失的店主成员记录。
        $this->flushHeaders();
        $this->withToken($token)->withHeader('X-Store-Id', $store->public_id)
            ->getJson('/api/v1/store-manager/profile')
            ->assertOk()
            ->assertJsonPath('data.member.role', 'owner');

        $this->assertDatabaseHas('store_members', [
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => 'owner',
            'status' => 'active',
        ]);
    }

    /** @return array{0: User, 1: Store} */
    private function makeStoreManager(string $phone, string $storeName = '店长PC测试门店', bool $withMember = true): array
    {
        $user = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'nickname' => '店长'.$phone,
            'phone' => $phone,
            'phone_hash' => app(PhoneVerificationService::class)->phoneHash($phone),
            'phone_verified_at' => now(),
            'campus_id' => $this->campus->id,
            'status' => 'active',
        ]);
        $store = Store::query()->create([
            'owner_user_id' => $user->id,
            'campus_id' => $this->campus->id,
            'name' => $storeName,
            'contact_phone' => $phone,
            'status' => Store::STATUS_ACTIVE,
            'business_status' => 'open',
        ]);
        if ($withMember) {
            StoreMember::query()->create([
                'store_id' => $store->id,
                'user_id' => $user->id,
                'role' => StoreMember::ROLE_OWNER,
                'status' => 'active',
            ]);
        }

        return [$user, $store];
    }

    private function admin(string $roleCode, string $account): string
    {
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => $account,
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', $roleCode)->value('id'));

        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account,
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
    }
}
