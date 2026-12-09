<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\Store\Models\Store;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminStoreAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campusA;

    private Campus $campusB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->campusA = Campus::query()->firstOrFail();
        $this->campusB = Campus::query()->create([
            'code' => 'analytics-campus-b',
            'name' => '统计测试学校 B',
            'status' => 'active',
        ]);
    }

    public function test_campus_agent_sees_only_own_campus_business_stats(): void
    {
        $storeA = $this->store($this->campusA, '本校统计门店', 'open');
        $storeB = $this->store($this->campusB, '外校统计门店', 'open');
        $this->paidOrder('ORDER-ANALYTICS-A', $this->campusA, $storeA, 5000, 1000);
        $this->paidOrder('ORDER-ANALYTICS-B', $this->campusB, $storeB, 7000, 0);

        [$agent, $token] = $this->admin('campus_agent', 'analytics-campus-agent');
        $agent->campuses()->attach($this->campusA->id, ['is_primary' => true]);

        $navigation = $this->withToken($token)->getJson('/api/v1/admin/navigation')->assertOk()->json('data');
        $this->assertSame('/stores/analytics', collect($navigation)->firstWhere('code', 'store_analytics')['path']);

        $response = $this->withToken($token)
            ->withHeader('X-Campus-Id', $this->campusA->public_id)
            ->getJson('/api/v1/admin/store-analytics/overview?range=today')
            ->assertOk();

        $response->assertJsonPath('data.campus.id', $this->campusA->public_id)
            ->assertJsonPath('data.summary.gross_amount', 5000)
            ->assertJsonPath('data.summary.refunded_amount', 1000)
            ->assertJsonPath('data.summary.net_amount', 4000)
            ->assertJsonPath('data.summary.valid_order_count', 1)
            ->assertJsonPath('data.store_rows.pagination.total', 1)
            ->assertJsonPath('data.store_rows.items.0.store_id', $storeA->public_id)
            ->assertJsonPath('data.store_rows.items.0.gross_amount', 5000);

        $this->assertCount(1, $response->json('data.ranking.revenue'));
        $this->assertSame('本校统计门店', $response->json('data.ranking.revenue.0.name'));
    }

    public function test_platform_admin_without_campus_header_sees_all_campuses(): void
    {
        $storeA = $this->store($this->campusA, '平台汇总门店 A', 'open');
        $storeB = $this->store($this->campusB, '平台汇总门店 B', 'open');
        $this->paidOrder('ORDER-ANALYTICS-ALL-A', $this->campusA, $storeA, 5000, 0);
        $this->paidOrder('ORDER-ANALYTICS-ALL-B', $this->campusB, $storeB, 7000, 0);

        [, $token] = $this->admin('super_admin', 'analytics-platform');

        $this->withToken($token)
            ->getJson('/api/v1/admin/store-analytics/overview?range=today')
            ->assertOk()
            ->assertJsonPath('data.campus', null)
            ->assertJsonPath('data.summary.gross_amount', 12000)
            ->assertJsonPath('data.summary.valid_order_count', 2)
            ->assertJsonPath('data.store_rows.pagination.total', 2);
    }

    public function test_campus_agent_cannot_query_other_campus(): void
    {
        [$agent, $token] = $this->admin('campus_agent', 'analytics-scope-agent');
        $agent->campuses()->attach($this->campusA->id, ['is_primary' => true]);

        $this->withToken($token)
            ->withHeader('X-Campus-Id', $this->campusB->public_id)
            ->getJson('/api/v1/admin/store-analytics/overview')
            ->assertForbidden()
            ->assertJsonPath('code', 'CAMPUS_SCOPE_DENIED');
    }

    private function store(Campus $campus, string $name, string $businessStatus): Store
    {
        $owner = User::factory()->create(['nickname' => $name.'店主', 'phone' => '1380000'.random_int(1000, 9999)]);

        return Store::query()->create([
            'owner_user_id' => $owner->id,
            'campus_id' => $campus->id,
            'name' => $name,
            'contact_phone' => '13800003333',
            'status' => Store::STATUS_ACTIVE,
            'business_status' => $businessStatus,
            'applied_at' => now(),
            'reviewed_at' => now(),
        ]);
    }

    private function paidOrder(string $orderNo, Campus $campus, Store $store, int $paid, int $refunded): void
    {
        $user = User::factory()->create(['nickname' => '统计下单用户', 'phone' => '139'.random_int(10000000, 99999999)]);
        $previewId = DB::table('checkout_previews')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $orderNo.'-token'),
            'request_hash' => hash('sha256', $orderNo.'-request'),
            'request_snapshot' => '{}',
            'pricing_snapshot' => '{}',
            'expires_at' => now()->addMinutes(5),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $batchId = DB::table('order_batches')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'batch_no' => 'B-'.$orderNo,
            'user_id' => $user->id,
            'client_platform' => 'h5',
            'capability_version' => 1,
            'status' => 'active',
            'idempotency_key_hash' => hash('sha256', $orderNo.'-batch'),
            'checkout_preview_id' => $previewId,
            'items_cash_amount' => $paid,
            'items_points' => 0,
            'cash_discount_amount' => 0,
            'points_discount' => 0,
            'shipping_amount' => 0,
            'payable_cash_amount' => $paid,
            'payable_points' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $orderId = DB::table('orders')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'campus_id' => $campus->id,
            'order_no' => $orderNo,
            'order_batch_id' => $batchId,
            'user_id' => $user->id,
            'fulfillment_type' => 'logistics',
            'status' => 'completed',
            'cash_payment_method' => 'wechat',
            'items_cash_amount' => $paid,
            'items_points' => 0,
            'cash_discount_amount' => 0,
            'points_discount' => 0,
            'shipping_amount' => 0,
            'payable_cash_amount' => $paid,
            'payable_points' => 0,
            'paid_wallet_amount' => 0,
            'paid_external_amount' => $paid,
            'paid_points' => 0,
            'paid_at' => now(),
            'completed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('order_items')->insert([
            'public_id' => (string) Str::ulid(),
            'order_id' => $orderId,
            'product_sku_id' => null,
            'store_id' => $store->id,
            'store_name' => $store->name,
            'product_public_id' => (string) Str::ulid(),
            'sku_public_id' => (string) Str::ulid(),
            'product_name' => '统计商品',
            'sku_name' => '默认规格',
            'specs_snapshot' => '{}',
            'purchase_mode' => 'cash',
            'fulfillment_type' => 'logistics',
            'quantity' => 1,
            'unit_cash_amount' => $paid,
            'unit_points' => 0,
            'cash_subtotal' => $paid,
            'points_subtotal' => 0,
            'paid_cash_amount' => $paid,
            'refunded_cash_amount' => $refunded,
            'purchase_limit_snapshot' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @return array{0: AdminUser, 1: string} */
    private function admin(string $roleCode, string $account): array
    {
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => $account,
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', $roleCode)->value('id'));

        return [$admin, $this->login($admin)];
    }

    private function login(AdminUser $admin): string
    {
        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $admin->account,
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
    }
}
