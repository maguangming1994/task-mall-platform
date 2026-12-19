<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Permission;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreMember;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 门店端卡密写接口的权限边界：店长沿用成员权限，平台控制台账号需额外具备 card_key.manage。
 */
class StoreManagerCardKeyPermissionTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->campus = Campus::query()->firstOrFail();
    }

    public function test_platform_console_admin_without_card_key_manage_cannot_write_store_card_keys(): void
    {
        [$owner, $store] = $this->makeStore('13800019001');
        $skuId = $this->cardKeySku($this->managerSession($owner, $store), $store);
        $token = $this->platformAdmin(['store.manage'], 'store-card-key-limited');

        // 读接口保持只读可用。
        $this->withToken($token)->withHeader('X-Store-Id', $store->public_id)
            ->getJson('/api/v1/store-manager/card-keys')
            ->assertOk()
            ->assertJsonCount(1, 'data.items');

        $this->withToken($token)->withHeader('X-Store-Id', $store->public_id)
            ->postJson('/api/v1/store-manager/card-keys/'.$skuId.'/import-text', [
                'text' => "账号,密码\nlimited@example.com,LimitedPass1",
            ])
            ->assertForbidden()
            ->assertJsonPath('code', 'STORE_PERMISSION_DENIED');

        $this->withToken($token)->withHeader('X-Store-Id', $store->public_id)
            ->putJson('/api/v1/store-manager/card-keys/'.$skuId.'/fields', [
                'fields' => [['field_key' => '账号', 'field_label' => '账号']],
            ])
            ->assertForbidden()
            ->assertJsonPath('code', 'STORE_PERMISSION_DENIED');

        $this->assertDatabaseCount('card_key_items', 0);
    }

    public function test_platform_console_admin_with_card_key_manage_can_write_store_card_keys(): void
    {
        [$owner, $store] = $this->makeStore('13800019002');
        $skuId = $this->cardKeySku($this->managerSession($owner, $store), $store);
        $token = $this->platformAdmin(['store.manage', 'card_key.manage'], 'store-card-key-ops');

        $this->withToken($token)->withHeader('X-Store-Id', $store->public_id)
            ->postJson('/api/v1/store-manager/card-keys/'.$skuId.'/import-text', [
                'text' => "账号,密码\nconsole@example.com,ConsolePass1",
            ])
            ->assertCreated()
            ->assertJsonPath('data.imported', 1);

        $this->assertDatabaseHas('card_key_stocks', [
            'owner_type' => 'store',
            'store_id' => $store->id,
            'available_count' => 1,
        ]);
    }

    public function test_store_manager_keeps_member_permission_on_store_card_key_writes(): void
    {
        [$owner, $store] = $this->makeStore('13800019003');
        $managerToken = $this->managerSession($owner, $store);
        $skuId = $this->cardKeySku($managerToken, $store);

        $batchId = $this->withToken($managerToken)
            ->postJson('/api/v1/store-manager/card-keys/'.$skuId.'/import-text', [
                'text' => "账号,密码\nmanager@example.com,ManagerPass1",
            ])
            ->assertCreated()
            ->assertJsonPath('data.imported', 1)
            ->json('data.batch_id');

        $this->withToken($managerToken)
            ->postJson('/api/v1/store-manager/card-key-batches/'.$batchId.'/revoke', ['note' => '门店自查撤回'])
            ->assertOk()
            ->assertJsonPath('data.voided_count', 1);

        $this->assertDatabaseHas('card_key_items', ['status' => 'voided']);
    }

    /** @return array{0: User, 1: Store} */
    private function makeStore(string $phone): array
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
            'name' => '卡密权限门店'.$phone,
            'contact_phone' => $phone,
            'status' => Store::STATUS_ACTIVE,
            'business_status' => 'open',
        ]);
        StoreMember::query()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => StoreMember::ROLE_OWNER,
            'status' => 'active',
        ]);

        return [$user, $store];
    }

    private function managerSession(User $user, Store $store): string
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'store-card-key-'.$user->phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $user->phone, 'purpose' => 'login'], $headers)
            ->assertAccepted();
        $token = $this->postJson('/api/v1/auth/phone/login', [
            'phone' => $user->phone,
            'verification_code' => '246810',
        ], $headers)->assertOk()->json('data.access_token');

        return $this->withToken($token)
            ->postJson('/api/v1/me/stores/'.$store->public_id.'/manager-session')
            ->assertCreated()
            ->json('data.access_token');
    }

    private function cardKeySku(string $managerToken, Store $store): string
    {
        return $this->withToken($managerToken)->postJson('/api/v1/store-manager/products', [
            'name' => '门店卡密商品'.$store->id,
            'status' => 'draft',
            'skus' => [[
                'name' => '标准卡密',
                'fulfillment_type' => 'virtual_delivery',
                'cash_amount' => 1000,
                'card_key_enabled' => true,
                'card_key_delivery_note' => '付款后自动发放。',
            ]],
        ])->assertCreated()->json('data.skus.0.id');
    }

    /** @param  array<int,string>  $permissionCodes */
    private function platformAdmin(array $permissionCodes, string $account): string
    {
        $role = Role::query()->create([
            'code' => $account.'-role',
            'name' => '测试角色 '.$account,
            'system_role' => false,
            'scope' => Role::SCOPE_GLOBAL,
        ]);
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissionCodes)->pluck('id'));

        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => $account,
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $admin->roles()->attach($role->id);

        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account,
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
    }
}
