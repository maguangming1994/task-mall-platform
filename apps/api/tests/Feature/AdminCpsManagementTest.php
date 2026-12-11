<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Cps\Services\CpsClient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCpsManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_settings_catalog_orders_settlements_and_callback_flow(): void
    {
        [, $operationsToken] = $this->admin('operations_admin', 'cps-operations');
        [, $financeToken] = $this->admin('finance', 'cps-finance');

        $this->withToken($operationsToken)->getJson('/api/v1/admin/cps/settings')
            ->assertOk()
            ->assertJsonPath('data.mode', 'mock');

        $this->withToken($operationsToken)->putJson('/api/v1/admin/cps/settings', [
            'enabled' => true,
            'mode' => 'mock',
            'app_key' => 'test-key',
            'app_secret' => 'test-secret',
            'promotion_id' => 'promo-1',
            'reason' => '功能测试配置',
        ])->assertOk()
            ->assertJsonPath('data.ready', true)
            ->assertJsonPath('data.app_secret.configured', true)
            ->assertJsonMissing(['app_secret' => 'test-secret']);

        $this->withToken($operationsToken)->postJson('/api/v1/admin/cps/settings/test')
            ->assertOk()
            ->assertJsonPath('data.business_count', 10);

        $this->withToken($operationsToken)->postJson('/api/v1/admin/cps/businesses/sync')
            ->assertOk()
            ->assertJsonPath('data.synced', 10);

        $this->withToken($operationsToken)->postJson('/api/v1/admin/cps/orders/sync')
            ->assertOk()
            ->assertJsonPath('data.synced', 12);

        $this->withToken($operationsToken)->getJson('/api/v1/admin/cps/orders')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 12);

        $this->withToken($financeToken)->postJson('/api/v1/admin/cps/settlements/sync')
            ->assertOk()
            ->assertJsonPath('data.synced', 4);

        $orderNo = (string) $this->withToken($operationsToken)->getJson('/api/v1/admin/cps/orders')
            ->json('data.items.0.platform_order_no');

        $callback = $this->signedCallback([
            'order_no' => $orderNo,
            'event_id' => 'evt-1',
            'event_type' => 'order_settled',
            'settle_status' => 'settled',
            'commission' => 12.5,
        ]);
        $this->postJson('/api/v1/cps/callback', $callback)->assertOk()->assertJsonPath('code', 0);

        $this->assertDatabaseHas('cps_orders', [
            'platform_order_no' => $orderNo,
            'settle_status' => 'settled',
            'commission_cents' => 1250,
        ]);

        $this->postJson('/api/v1/cps/callback', $callback)->assertOk()->assertJsonPath('code', 0);

        $this->assertDatabaseCount('cps_callback_logs', 1);
        $this->assertDatabaseHas('cps_callback_logs', ['retry_count' => 1]);
    }

    public function test_callback_rejects_missing_or_invalid_signature(): void
    {
        [, $token] = $this->admin('operations_admin', 'cps-callback-security');
        $this->withToken($token)->putJson('/api/v1/admin/cps/settings', [
            'enabled' => true,
            'mode' => 'mock',
            'app_key' => 'test-key',
            'app_secret' => 'test-secret',
            'reason' => '回调验签测试',
        ])->assertOk();

        $this->postJson('/api/v1/cps/callback', [
            'order_no' => 'ORDER-SECURITY',
            'event_id' => 'evt-security',
            'commission' => 12.5,
        ])->assertStatus(401);

        $this->postJson('/api/v1/cps/callback', [
            'order_no' => 'ORDER-SECURITY',
            'event_id' => 'evt-security',
            'commission' => 12.5,
            'timestamp' => time(),
            'sign' => 'invalid-signature',
        ])->assertStatus(401);

        $this->assertDatabaseCount('cps_callback_logs', 0);
    }

    public function test_promotion_link_and_proxy_goods_management(): void
    {
        [, $token] = $this->admin('operations_admin', 'cps-promotions');

        $this->withToken($token)->postJson('/api/v1/admin/cps/promotions', [
            'promotion_id' => 'promo-100',
            'name' => '校园推广位',
            'biz' => 'local_life',
            'status' => 'active',
        ])->assertCreated()->assertJsonPath('data.promotion_id', 'promo-100');

        $this->withToken($token)->postJson('/api/v1/admin/cps/links', [
            'biz' => 'local_life',
            'origin_url' => 'https://example.com/item/1',
            'title' => '测试商品',
        ])->assertCreated()->assertJsonPath('data.biz', 'local_life');

        $goods = $this->withToken($token)->postJson('/api/v1/admin/cps/proxy/goods', [
            'name' => '校园代购测试商品',
            'price_cents' => 1990,
            'service_fee_cents' => 300,
            'status' => 'active',
        ])->assertCreated()->json('data');

        $this->withToken($token)->getJson('/api/v1/admin/cps/proxy/goods')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);

        $this->withToken($token)->putJson('/api/v1/admin/cps/proxy/goods/'.$goods['id'], [
            'status' => 'inactive',
        ])->assertOk()->assertJsonPath('data.status', 'inactive');
    }

    /** @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function signedCallback(array $payload): array
    {
        $payload['timestamp'] = time();
        $payload['sign'] = CpsClient::sign($payload, 'test-secret');

        return $payload;
    }

    private function admin(string $roleCode, string $account): array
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
}
