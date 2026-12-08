<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Account\Models\UserAssetAccount;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Assets\Models\CouponTemplate;
use App\Modules\Assets\Models\UserCoupon;
use App\Modules\Assets\Services\AssetLedgerService;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Order\Models\Order;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreProduct;
use App\Modules\Store\Services\StoreSettlementService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StorePricingFeeFlowTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->campus = Campus::query()->firstOrFail();
    }

    public function test_member_price_replaces_store_sku_price_and_falls_back_when_not_lower(): void
    {
        ['store_id' => $storeId, 'sku_id' => $skuId, 'product_id' => $productId] = $this->publishStore([
            'cash_amount' => 1000,
            'member_price' => 800,
            'original_price' => 1200,
            'product_package_fee' => 100,
            'store_package_fee' => 200,
        ]);
        [$buyer, $buyerToken] = $this->loginAndConsent('13800138701');
        UserAssetAccount::query()->firstOrCreate(['user_id' => $buyer->id])->update(['wallet_available_cents' => 100000]);

        $this->userRequest($buyerToken)->postJson('/api/v1/cart/items', [
            'sku_id' => $skuId, 'purchase_mode' => 'cash', 'quantity' => 1,
        ])->assertCreated()
            ->assertJsonPath('data.items.0.unit_cash_amount', 800)
            ->assertJsonPath('data.items.0.base_cash_amount', 800)
            ->assertJsonPath('data.items.0.original_cash_amount', 1200)
            ->assertJsonPath('data.items.0.packing_fee_amount', 100);

        $this->userRequest($buyerToken)->getJson("/api/v1/store-products/{$productId}")
            ->assertOk()->assertJsonPath('data.skus.0.cash_amount', 1000)
            ->assertJsonPath('data.skus.0.sale_cash_amount', 800);
        $this->userRequest($buyerToken)->getJson("/api/v1/stores/{$storeId}")
            ->assertOk()->assertJsonPath('data.products.0.price_from', 800)
            ->assertJsonPath('data.products.0.original_price_from', 1200)
            ->assertJsonPath('data.package_fee_amount', 200)
            ->assertJsonPath('data.packaging_fee_amount', 200);

        $request = $this->checkoutRequest($skuId, 1);
        $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $request)->assertOk()
            ->assertJsonPath('data.items_cash_amount', 800)
            ->assertJsonPath('data.packing_fee_amount', 100)
            ->assertJsonPath('data.package_fee_amount', 200)
            ->assertJsonPath('data.payable_cash_amount', 1100);

        // 会员价高于或等于 SKU 价时回退到 SKU 价成交
        StoreProduct::query()->where('public_id', $productId)->firstOrFail()->update(['member_price_amount' => 1200]);
        $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $request)->assertOk()
            ->assertJsonPath('data.items_cash_amount', 1000)
            ->assertJsonPath('data.payable_cash_amount', 1300);
        $this->assertNotNull($buyer->id);
    }

    public function test_both_fees_count_toward_free_shipping_threshold_and_coupon_base(): void
    {
        ['store_id' => $storeId, 'sku_id' => $skuId, 'admin' => $admin] = $this->publishStore([
            'cash_amount' => 1000,
            'product_package_fee' => 100,
            'store_package_fee' => 200,
            'free_shipping_threshold' => 1100,
            'shipping_fee' => 500,
        ]);
        [$buyer, $buyerToken] = $this->loginAndConsent('13800138702');
        UserAssetAccount::query()->firstOrCreate(['user_id' => $buyer->id])->update(['wallet_available_cents' => 100000]);
        $addressId = $this->address($buyerToken);
        $coupon = $this->coupon($buyer, $admin, 1200, 1200);

        $request = [
            'capability_version' => 1,
            'items' => [['sku_id' => $skuId, 'quantity' => 1, 'purchase_mode' => 'cash']],
            'group_options' => [[
                'fulfillment_type' => 'logistics', 'store_mode' => 'delivery', 'address_id' => $addressId,
                'coupon_id' => $coupon->public_id, 'cash_payment_method' => 'wallet',
            ]],
        ];

        $preview = $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $request)->assertOk()
            ->assertJsonPath('data.items_cash_amount', 1000)
            ->assertJsonPath('data.packing_fee_amount', 100)
            ->assertJsonPath('data.package_fee_amount', 200)
            ->assertJsonPath('data.shipping_amount', 0)
            ->assertJsonPath('data.cash_discount_amount', 1000)
            ->assertJsonPath('data.fee_discount_amount', 200)
            ->assertJsonPath('data.payable_cash_amount', 100);
        $this->assertTrue($preview->json('data.groups.0.coupon_options.0.eligible'));

        $request['preview_token'] = $preview->json('data.preview_token');
        $order = $this->userRequest($buyerToken, ['Idempotency-Key' => 'pricing-fee-coupon-order'])
            ->postJson('/api/v1/orders', $request)->assertCreated()
            ->assertJsonPath('data.orders.0.items_cash_amount', 1000)
            ->assertJsonPath('data.orders.0.packing_fee_amount', 100)
            ->assertJsonPath('data.orders.0.package_fee_amount', 200)
            ->assertJsonPath('data.orders.0.fee_discount_amount', 200)
            ->assertJsonPath('data.orders.0.payable_cash_amount', 100)
            ->json('data.orders.0');

        $this->assertSame(1000, (int) $order['items'][0]['unit_cash_amount']);
        $this->assertSame(100, (int) $order['items'][0]['packing_fee_amount']);
        $this->assertNotNull($storeId);
    }

    public function test_fees_are_only_refunded_after_every_item_is_finally_refunded(): void
    {
        ['sku_id' => $skuId, 'admin' => $admin, 'admin_token' => $adminToken] = $this->publishStore([
            'cash_amount' => 1000,
            'product_package_fee' => 100,
            'store_package_fee' => 200,
        ]);
        [$buyer, $buyerToken] = $this->loginAndConsent('13800138703');
        UserAssetAccount::query()->firstOrCreate(['user_id' => $buyer->id])->update(['wallet_available_cents' => 100000]);

        $request = $this->checkoutRequest($skuId, 2);
        $preview = $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $request)->assertOk()
            ->assertJsonPath('data.payable_cash_amount', 2400);
        $request['preview_token'] = $preview->json('data.preview_token');
        $order = $this->userRequest($buyerToken, ['Idempotency-Key' => 'pricing-fee-refund-order'])
            ->postJson('/api/v1/orders', $request)->assertCreated()->json('data.orders.0');
        $this->userRequest($buyerToken, ['Idempotency-Key' => 'pricing-fee-refund-payment'])
            ->postJson('/api/v1/orders/'.$order['id'].'/payments')->assertCreated();

        $partial = $this->userRequest($buyerToken, ['Idempotency-Key' => 'pricing-fee-refund-partial'])
            ->postJson('/api/v1/refunds', [
                'order_id' => $order['id'], 'reason_code' => 'buyer_request',
                'items' => [['order_item_id' => $order['items'][0]['id'], 'quantity' => 1]],
            ])->assertCreated()->assertJsonPath('data.refund_cash_amount', 1000);
        $this->withToken($adminToken)->postJson('/api/v1/admin/refunds/'.$partial->json('data.id').'/review', [
            'decision' => 'approve', 'note' => '部分退款不退费用。',
        ])->assertOk();

        $final = $this->userRequest($buyerToken, ['Idempotency-Key' => 'pricing-fee-refund-final'])
            ->postJson('/api/v1/refunds', [
                'order_id' => $order['id'], 'reason_code' => 'buyer_request',
                'items' => [['order_item_id' => $order['items'][0]['id'], 'quantity' => 1]],
            ])->assertCreated();
        // 剩余商品 1000 + 打包费 200 + 餐盒费 200
        $this->assertSame(1400, $final->json('data.refund_cash_amount'));
        $this->withToken($adminToken)->postJson('/api/v1/admin/refunds/'.$final->json('data.id').'/review', [
            'decision' => 'approve', 'note' => '整单退完退还两项费用。',
        ])->assertOk();
        $this->assertDatabaseHas('orders', ['public_id' => $order['id'], 'status' => 'refunded']);
    }

    public function test_settlement_includes_package_and_packing_fees(): void
    {
        ['store_id' => $storeId, 'sku_id' => $skuId, 'admin' => $admin] = $this->publishStore([
            'cash_amount' => 1000,
            'product_package_fee' => 100,
            'store_package_fee' => 200,
        ]);
        [$buyer, $buyerToken] = $this->loginAndConsent('13800138704');
        UserAssetAccount::query()->firstOrCreate(['user_id' => $buyer->id])->update(['wallet_available_cents' => 100000]);

        $request = $this->checkoutRequest($skuId, 1);
        $preview = $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $request)->assertOk()
            ->assertJsonPath('data.payable_cash_amount', 1300);
        $request['preview_token'] = $preview->json('data.preview_token');
        $order = $this->userRequest($buyerToken, ['Idempotency-Key' => 'pricing-fee-settlement-order'])
            ->postJson('/api/v1/orders', $request)->assertCreated()->json('data.orders.0');
        $this->userRequest($buyerToken, ['Idempotency-Key' => 'pricing-fee-settlement-payment'])
            ->postJson('/api/v1/orders/'.$order['id'].'/payments')->assertCreated();

        Order::query()->where('public_id', $order['id'])->update(['status' => 'completed', 'completed_at' => now()]);

        $store = Store::query()->where('public_id', $storeId)->firstOrFail();
        $service = app(StoreSettlementService::class);
        $start = now()->subDay()->toDateString();
        $end = now()->addDay()->toDateString();
        $summary = $service->preview($store, $start, $end, $store->campus_id === null ? null : (int) $store->campus_id);

        $this->assertSame(1000, $summary['goods_amount']);
        $this->assertSame(200, $summary['package_fee_amount']);
        $this->assertSame(100, $summary['packing_fee_amount']);
        $this->assertSame(1300, $summary['gross_amount']);
        $this->assertSame(80, $summary['commission_amount']);
        $this->assertSame(1220, $summary['net_amount']);

        $settlement = $service->create($store, $start, $end, (int) $admin->id, '费用结算测试', $store->campus_id === null ? null : (int) $store->campus_id);
        $this->assertSame(1300, (int) $settlement->gross_amount);
        $this->assertSame(200, (int) $settlement->package_fee_amount);
        $this->assertSame(100, (int) $settlement->packing_fee_amount);
        $this->assertSame(1220, (int) $settlement->net_amount);
        $this->assertSame(1300, (int) $settlement->items()->sum('gross_amount'));
    }

    /** @return array{store_id:string,sku_id:string,product_id:string,admin:AdminUser,admin_token:string,owner_token:string} */
    private function publishStore(array $overrides = []): array
    {
        $phone = (string) ($overrides['owner_phone'] ?? '13800138700');
        [, $ownerToken] = $this->loginAndConsent($phone);
        $storeId = $this->withToken($ownerToken)->postJson('/api/v1/me/stores', [
            'name' => '费用会员测试店'.$phone, 'contact_phone' => $phone, 'address' => '东区测试街 1 号',
        ])->assertCreated()->json('data.id');
        [$admin, $adminToken] = $this->admin('super_admin', 'pricing-fee-admin-'.$phone);
        $this->withToken($adminToken)->postJson("/api/v1/admin/stores/{$storeId}/review", [
            'action' => 'approve', 'commission_rate_bps' => 800,
        ])->assertOk();
        $this->withToken($adminToken)->putJson("/api/v1/admin/stores/{$storeId}", [
            'support_pickup' => true,
            'business_status' => 'open',
            'min_order_amount' => 0,
            'package_fee_amount' => (int) ($overrides['store_package_fee'] ?? 0),
            'free_shipping_threshold' => $overrides['free_shipping_threshold'] ?? null,
            'shipping_fee_amount' => (int) ($overrides['shipping_fee'] ?? 0),
        ])->assertOk();

        $managerToken = $this->withToken($ownerToken)->postJson("/api/v1/me/stores/{$storeId}/manager-session")
            ->assertCreated()->json('data.access_token');
        $product = $this->withToken($managerToken)->postJson('/api/v1/store-manager/products', [
            'name' => '费用会员测试商品', 'status' => 'on_sale',
            'skus' => [[
                'name' => '标准份', 'cash_amount' => (int) ($overrides['cash_amount'] ?? 1000),
                'fulfillment_type' => 'logistics', 'stock_quantity' => 10,
            ]],
        ])->assertCreated();
        $productId = $product->json('data.id');
        $skuId = $product->json('data.skus.0.id');
        StoreProduct::query()->where('public_id', $productId)->firstOrFail()->update([
            'package_fee_amount' => (int) ($overrides['product_package_fee'] ?? 0),
            'member_price_amount' => $overrides['member_price'] ?? null,
            'original_price_amount' => $overrides['original_price'] ?? null,
        ]);

        return ['store_id' => $storeId, 'sku_id' => $skuId, 'product_id' => $productId, 'admin' => $admin, 'admin_token' => $adminToken, 'owner_token' => $ownerToken];
    }

    public function test_closed_store_rejects_normal_order_but_accepts_preorder_with_ready_time(): void
    {
        ['store_id' => $storeId, 'sku_id' => $skuId] = $this->publishStore(['cash_amount' => 1]);
        [$buyer, $buyerToken] = $this->loginAndConsent('13800138709');
        UserAssetAccount::query()->firstOrCreate(['user_id' => $buyer->id])->update(['wallet_available_cents' => 100000]);

        $start = now()->addHours(3)->startOfMinute();
        Store::query()->where('public_id', $storeId)->update([
            'business_status' => 'open',
            'business_hours' => $start->format('H:i').'-'.$start->copy()->addHour()->format('H:i'),
        ]);

        $request = $this->checkoutRequest($skuId, 1);
        $rejected = $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $request)->assertStatus(422);
        $this->assertStringContainsString('不在营业时间', (string) $rejected->json('message'));

        $request['preorder'] = true;
        $preview = $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $request)->assertOk();
        $request['preview_token'] = $preview->json('data.preview_token');

        $order = $this->userRequest($buyerToken, ['Idempotency-Key' => 'store-preorder-order'])
            ->postJson('/api/v1/orders', $request)->assertCreated()
            ->assertJsonPath('data.orders.0.is_preorder', true)
            ->json('data.orders.0');

        $saved = Order::query()->where('public_id', $order['id'])->firstOrFail();
        $this->assertTrue((bool) $saved->is_preorder);
        $this->assertNotNull($saved->preorder_ready_at);
        $this->assertTrue($saved->preorder_ready_at->greaterThanOrEqualTo($start));
    }

    public function test_manager_order_list_can_filter_preorders(): void
    {
        ['store_id' => $storeId, 'sku_id' => $skuId, 'owner_token' => $ownerToken] = $this->publishStore(['cash_amount' => 1]);
        [$buyer, $buyerToken] = $this->loginAndConsent('13800138711');
        UserAssetAccount::query()->firstOrCreate(['user_id' => $buyer->id])->update(['wallet_available_cents' => 100000]);

        $normal = $this->checkoutRequest($skuId, 1);
        $normal['preview_token'] = $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $normal)
            ->assertOk()->json('data.preview_token');
        $this->userRequest($buyerToken, ['Idempotency-Key' => 'manager-order-filter-normal'])
            ->postJson('/api/v1/orders', $normal)->assertCreated()
            ->assertJsonPath('data.orders.0.is_preorder', false);

        $start = now()->addHours(3)->startOfMinute();
        Store::query()->where('public_id', $storeId)->update([
            'business_hours' => $start->format('H:i').'-'.$start->copy()->addHour()->format('H:i'),
        ]);
        $preorder = $this->checkoutRequest($skuId, 1);
        $preorder['preorder'] = true;
        $preorder['preview_token'] = $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $preorder)
            ->assertOk()->json('data.preview_token');
        $this->userRequest($buyerToken, ['Idempotency-Key' => 'manager-order-filter-preorder'])
            ->postJson('/api/v1/orders', $preorder)->assertCreated()
            ->assertJsonPath('data.orders.0.is_preorder', true);

        $managerToken = $this->withToken($ownerToken)->postJson("/api/v1/me/stores/{$storeId}/manager-session")
            ->assertCreated()->json('data.access_token');

        $this->withToken($managerToken)->getJson('/api/v1/store-manager/orders')
            ->assertOk()->assertJsonPath('data.pagination.total', 2);
        $filtered = $this->withToken($managerToken)->getJson('/api/v1/store-manager/orders?preorder=1')
            ->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->assertTrue((bool) $filtered->json('data.items.0.is_preorder'));
    }

    /** @return array<string, mixed> */
    private function checkoutRequest(string $skuId, int $quantity): array
    {
        return [
            'capability_version' => 1,
            'items' => [['sku_id' => $skuId, 'quantity' => $quantity, 'purchase_mode' => 'cash']],
            'group_options' => [[
                'fulfillment_type' => 'logistics', 'store_mode' => 'pickup', 'cash_payment_method' => 'wallet',
            ]],
        ];
    }

    private function address(string $token): string
    {
        return $this->userRequest($token, ['Idempotency-Key' => 'pricing-fee-address'])
            ->postJson('/api/v1/addresses', [
                'recipient_name' => '张三', 'phone' => '13800138000',
                'province' => '广东省', 'city' => '深圳市', 'district' => '南山区',
                'detail' => '科技园 1 号', 'is_default' => true,
            ])->assertCreated()->json('data.id');
    }

    private function coupon(User $user, AdminUser $admin, int $minimumCash, int $discount): UserCoupon
    {
        $template = CouponTemplate::query()->create([
            'name' => '费用抵扣券', 'cash_discount_cents' => $discount, 'points_discount' => 0,
            'minimum_cash_cents' => $minimumCash, 'minimum_points' => 0, 'valid_days' => 30,
            'total_quantity' => 10, 'created_by_admin_id' => $admin->id,
            'idempotency_key_hash' => hash('sha256', 'pricing-fee-coupon-'.$user->id),
        ]);

        return app(AssetLedgerService::class)->issueCoupons($user, $template, 1, '费用抵扣测试发券。', 'pricing-fee-coupon-issue', $admin)[0];
    }

    private function userRequest(string $token, array $headers = []): static
    {
        return $this->withToken($token)->withHeaders([...$headers, 'X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'pricing-fee-device']);
    }

    private function loginAndConsent(string $phone): array
    {
        $user = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'nickname' => '费用用户'.$phone,
            'phone' => $phone,
            'phone_hash' => hash('sha256', $phone),
            'phone_verified_at' => now(),
            'campus_id' => $this->campus->id,
            'status' => 'active',
        ]);
        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_fingerprint_hash' => hash('sha256', 'pricing-fee-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'pricing-fee-refresh-'.$phone),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);
        $token = app(AccessTokenService::class)->issue($user, $session)['token'];
        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=account')->json('data') as $index => $document) {
            $this->withToken($token)->withHeaders(['Idempotency-Key' => 'pricing-fee-consent-'.$phone.'-'.$index, 'X-Client-Platform' => 'h5-browser'])->postJson('/api/v1/me/legal-consents', ['legal_document_version_id' => $document['id'], 'action' => 'accept', 'acknowledge_service_restriction' => false])->assertCreated();
        }

        return [$user, $token];
    }

    private function admin(string $roleCode, string $account): array
    {
        $admin = AdminUser::query()->create([
            'account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!', 'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', $roleCode)->value('id'));
        $token = $this->postJson('/api/v1/admin/auth/login', ['account' => $account, 'password' => 'AdminPassword12345!'])
            ->assertOk()->json('data.access_token');

        return [$admin, $token];
    }
}
