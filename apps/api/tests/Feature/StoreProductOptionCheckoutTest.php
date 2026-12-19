<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Account\Models\UserAssetAccount;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Order\Models\Order;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreProduct;
use App\Modules\Store\Models\StoreProductSku;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StoreProductOptionCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->campus = Campus::query()->firstOrFail();
    }

    public function test_cart_saves_option_snapshot_and_merges_only_the_same_selection(): void
    {
        [$skuId] = $this->publishProduct();
        [$buyer, $buyerToken] = $this->loginAndConsent('13800138601');

        $storeId = StoreProductSku::where('public_id', $skuId)->firstOrFail()->product->store->public_id;
        $this->userRequest($buyerToken)->getJson("/api/v1/stores/$storeId/products")
            ->assertOk()->assertJsonPath('data.items.0.cover_url', 'https://cdn.example.test/rice.png');

        $first = $this->userRequest($buyerToken)->postJson('/api/v1/cart/items', [
            'sku_id' => $skuId, 'purchase_mode' => 'cash', 'quantity' => 1,
            'attributes' => [['name' => '辣度', 'options' => ['微辣']]],
            'toppings' => [['name' => '加料', 'options' => ['加蛋']]],
        ])->assertCreated()
            ->assertJsonPath('data.items.0.image_url', 'https://cdn.example.test/rice.png')
            ->assertJsonPath('data.items.0.unit_cash_amount', 1300)
            ->assertJsonPath('data.items.0.options_amount', 300)
            ->assertJsonPath('data.items.0.unit_points', 0);
        $this->assertStringContainsString('辣度：微辣', $first->json('data.items.0.options_text'));

        $merged = $this->userRequest($buyerToken)->postJson('/api/v1/cart/items', [
            'sku_id' => $skuId, 'purchase_mode' => 'cash', 'quantity' => 1,
            'attributes' => [['name' => '辣度', 'options' => ['微辣']]],
            'toppings' => [['name' => '加料', 'options' => ['加蛋']]],
        ])->assertCreated();
        $this->assertCount(1, $merged->json('data.items'));
        $this->assertSame(2, $merged->json('data.items.0.quantity'));

        $separate = $this->userRequest($buyerToken)->postJson('/api/v1/cart/items', [
            'sku_id' => $skuId, 'purchase_mode' => 'cash', 'quantity' => 1,
            'attributes' => [['name' => '辣度', 'options' => ['不辣']]],
            'toppings' => [['name' => '加料', 'options' => ['加饭']]],
        ])->assertCreated();
        $this->assertCount(2, $separate->json('data.items'));
        $this->assertSame(
            [1100, 1300],
            collect($separate->json('data.items'))->pluck('unit_cash_amount')->sort()->values()->all(),
        );
        $this->assertNotNull($buyer->id);

        $this->userRequest($buyerToken)->postJson('/api/v1/cart/items', [
            'sku_id' => $skuId, 'purchase_mode' => 'cash', 'quantity' => 1,
            'toppings' => [['name' => '加料', 'options' => ['加蛋']]],
        ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_checkout_recalculates_option_price_on_the_server_and_keeps_order_snapshot(): void
    {
        [$skuId] = $this->publishProduct();
        [$buyer, $buyerToken] = $this->loginAndConsent('13800138602');
        UserAssetAccount::query()->firstOrCreate(['user_id' => $buyer->id])->update(['wallet_available_cents' => 100000]);

        $request = [
            'capability_version' => 1,
            'items' => [
                [
                    'sku_id' => $skuId, 'quantity' => 2, 'purchase_mode' => 'cash',
                    'attributes' => [['name' => '辣度', 'options' => ['微辣']]],
                    'toppings' => [['name' => '加料', 'options' => ['加蛋']]],
                ],
                [
                    'sku_id' => $skuId, 'quantity' => 1, 'purchase_mode' => 'cash',
                    'attributes' => [['name' => '辣度', 'options' => ['不辣']]],
                    'toppings' => [['name' => '加料', 'options' => ['加饭']]],
                ],
            ],
            'group_options' => [[
                'fulfillment_type' => 'logistics', 'store_mode' => 'pickup', 'cash_payment_method' => 'wallet',
            ]],
        ];

        $preview = $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $request)
            ->assertOk()
            ->assertJsonPath('data.items_cash_amount', 3700)
            ->assertJsonPath('data.shipping_amount', 0)
            ->assertJsonPath('data.payable_cash_amount', 3700);
        $request['preview_token'] = $preview->json('data.preview_token');

        $created = $this->userRequest($buyerToken, ['Idempotency-Key' => 'store-option-checkout-0001'])
            ->postJson('/api/v1/orders', $request)->assertCreated();
        $orderId = $created->json('data.orders.0.id');
        $items = $created->json('data.orders.0.items');
        $this->assertCount(2, $items);
        $this->assertSame(1300, collect($items)->firstWhere('option_amount', 300)['unit_cash_amount']);
        $this->assertSame(1100, collect($items)->firstWhere('option_amount', 100)['unit_cash_amount']);

        $order = Order::query()->where('public_id', $orderId)->firstOrFail();
        $this->assertSame(3700, (int) $order->items_cash_amount);
        $this->assertSame(2, (int) $order->items()->where('option_amount', 300)->value('quantity'));
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id, 'option_amount' => 300, 'unit_cash_amount' => 1300,
        ]);
        $snapshot = $order->items()->where('option_amount', 300)->firstOrFail()->options_snapshot;
        $this->assertSame('微辣', collect($snapshot)->firstWhere('group_name', '辣度')['option']);
        $this->assertSame('加蛋', collect($snapshot)->firstWhere('group_name', '加料')['option']);

        StoreProductSku::where('public_id', $skuId)->firstOrFail()->product->update(['gallery_images' => [], 'status' => 'off_shelf']);
        $this->userRequest($buyerToken)->getJson('/api/v1/orders/'.$orderId)->assertOk()
            ->assertJsonPath('data.items.0.image_url', 'https://cdn.example.test/rice.png');

        $invalid = $request;
        unset($invalid['preview_token']);
        $invalid['items'] = [[
            'sku_id' => $skuId, 'quantity' => 1, 'purchase_mode' => 'cash',
            'attributes' => [['name' => '辣度', 'options' => ['超辣']]],
        ]];
        $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $invalid)
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

        $tooMany = $request;
        unset($tooMany['preview_token']);
        $tooMany['items'] = [[
            'sku_id' => $skuId, 'quantity' => 1, 'purchase_mode' => 'cash',
            'attributes' => [['name' => '辣度', 'options' => ['微辣']]],
            'toppings' => [['name' => '加料', 'options' => ['加蛋', '加饭', '加肠']]],
        ]];
        $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $tooMany)
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_cart_item_options_can_be_changed_and_merged(): void
    {
        [$skuId] = $this->publishProduct();
        [, $buyerToken] = $this->loginAndConsent('13800138603');

        $this->userRequest($buyerToken)->postJson('/api/v1/cart/items', [
            'sku_id' => $skuId, 'purchase_mode' => 'cash', 'quantity' => 1,
            'attributes' => [['name' => '辣度', 'options' => ['微辣']]],
            'toppings' => [['name' => '加料', 'options' => ['加蛋']]],
        ])->assertCreated();

        $withRice = $this->userRequest($buyerToken)->postJson('/api/v1/cart/items', [
            'sku_id' => $skuId, 'purchase_mode' => 'cash', 'quantity' => 2,
            'attributes' => [['name' => '辣度', 'options' => ['不辣']]],
            'toppings' => [['name' => '加料', 'options' => ['加饭']]],
        ])->assertCreated();
        $spicyItemId = collect($withRice->json('data.items'))->firstWhere('unit_cash_amount', 1300)['id'];
        $riceItemId = collect($withRice->json('data.items'))->firstWhere('unit_cash_amount', 1100)['id'];

        $merged = $this->userRequest($buyerToken)->putJson("/api/v1/cart/items/{$spicyItemId}", [
            'attributes' => [['name' => '辣度', 'options' => ['不辣']]],
            'toppings' => [['name' => '加料', 'options' => ['加饭']]],
        ])->assertOk();
        $this->assertCount(1, $merged->json('data.items'));
        $this->assertSame($riceItemId, $merged->json('data.items.0.id'));
        $this->assertSame(3, $merged->json('data.items.0.quantity'));
        $this->assertSame(1100, $merged->json('data.items.0.unit_cash_amount'));

        $updated = $this->userRequest($buyerToken)->putJson("/api/v1/cart/items/{$riceItemId}", [
            'attributes' => [['name' => '辣度', 'options' => ['微辣']]],
            'toppings' => [['name' => '加料', 'options' => ['加蛋']]],
        ])->assertOk();
        $this->assertCount(1, $updated->json('data.items'));
        $this->assertSame(3, $updated->json('data.items.0.quantity'));
        $this->assertSame(1300, $updated->json('data.items.0.unit_cash_amount'));

        $this->userRequest($buyerToken)->putJson("/api/v1/cart/items/{$riceItemId}", [
            'attributes' => [['name' => '辣度', 'options' => ['超辣']]],
        ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_option_lines_share_the_same_per_order_limit(): void
    {
        [$skuId] = $this->publishProduct();
        [, $buyerToken] = $this->loginAndConsent('13800138606');
        StoreProductSku::query()->where('public_id', $skuId)->update(['limit_per_order' => 2]);

        $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', [
            'capability_version' => 1,
            'items' => [
                [
                    'sku_id' => $skuId, 'quantity' => 1, 'purchase_mode' => 'cash',
                    'attributes' => [['name' => '辣度', 'options' => ['微辣']]],
                ],
                [
                    'sku_id' => $skuId, 'quantity' => 2, 'purchase_mode' => 'cash',
                    'attributes' => [['name' => '辣度', 'options' => ['不辣']]],
                ],
            ],
            'group_options' => [[
                'fulfillment_type' => 'logistics', 'store_mode' => 'pickup', 'cash_payment_method' => 'wallet',
            ]],
        ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_cart_revalidates_options_and_shows_current_price(): void
    {
        [$skuId, $productId] = $this->publishProduct();
        [, $buyerToken] = $this->loginAndConsent('13800138607');
        $this->userRequest($buyerToken)->postJson('/api/v1/cart/items', [
            'sku_id' => $skuId, 'purchase_mode' => 'cash', 'quantity' => 1,
            'attributes' => [['name' => '辣度', 'options' => ['微辣']]],
            'toppings' => [['name' => '加料', 'options' => ['加蛋']]],
        ])->assertCreated();

        $product = StoreProduct::query()->where('public_id', $productId)->firstOrFail();
        $attributes = $product->attributes;
        $attributes[0]['options'][1]['cash_amount'] = 500;
        $product->update(['attributes' => $attributes]);
        $this->userRequest($buyerToken)->getJson('/api/v1/cart')
            ->assertOk()
            ->assertJsonPath('data.items.0.unit_cash_amount', 1700)
            ->assertJsonPath('data.items.0.valid', true);

        $attributes[0]['options'] = [['name' => '不辣', 'cash_amount' => 0]];
        $product->update(['attributes' => $attributes]);
        $this->userRequest($buyerToken)->getJson('/api/v1/cart')
            ->assertOk()
            ->assertJsonPath('data.items.0.valid', false)
            ->assertJsonPath('data.items.0.invalid_reason', 'option_changed');
    }

    public function test_pickup_requires_store_support(): void
    {
        [$skuId, $productId] = $this->publishProduct();
        [, $buyerToken] = $this->loginAndConsent('13800138604');
        StoreProduct::query()->where('public_id', $productId)->firstOrFail()
            ->store()->firstOrFail()->update(['support_pickup' => false]);

        $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', [
            'capability_version' => 1,
            'items' => [[
                'sku_id' => $skuId, 'quantity' => 1, 'purchase_mode' => 'cash',
                'attributes' => [['name' => '辣度', 'options' => ['不辣']]],
            ]],
            'group_options' => [[
                'fulfillment_type' => 'logistics', 'store_mode' => 'pickup', 'cash_payment_method' => 'wechat',
            ]],
        ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_paid_order_only_removes_matching_option_cart_item(): void
    {
        [$skuId] = $this->publishProduct();
        [$buyer, $buyerToken] = $this->loginAndConsent('13800138605');
        UserAssetAccount::query()->firstOrCreate(['user_id' => $buyer->id])->update(['wallet_available_cents' => 100000]);

        foreach ([
            [[['name' => '辣度', 'options' => ['微辣']]], [['name' => '加料', 'options' => ['加蛋']]]],
            [[['name' => '辣度', 'options' => ['不辣']]], [['name' => '加料', 'options' => ['加饭']]]],
        ] as [$attributes, $toppings]) {
            $this->userRequest($buyerToken)->postJson('/api/v1/cart/items', [
                'sku_id' => $skuId, 'purchase_mode' => 'cash', 'quantity' => 1,
                'attributes' => $attributes, 'toppings' => $toppings,
            ])->assertCreated();
        }

        $request = [
            'capability_version' => 1,
            'items' => [[
                'sku_id' => $skuId, 'quantity' => 1, 'purchase_mode' => 'cash',
                'attributes' => [['name' => '辣度', 'options' => ['微辣']]],
                'toppings' => [['name' => '加料', 'options' => ['加蛋']]],
            ]],
            'group_options' => [[
                'fulfillment_type' => 'logistics', 'store_mode' => 'pickup', 'cash_payment_method' => 'wallet',
            ]],
        ];
        $preview = $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $request)->assertOk();
        $request['preview_token'] = $preview->json('data.preview_token');
        $orderId = $this->userRequest($buyerToken, ['Idempotency-Key' => 'store-option-clean-0001'])
            ->postJson('/api/v1/orders', $request)->assertCreated()->json('data.orders.0.id');

        Order::query()->where('public_id', $orderId)->firstOrFail()->update(['paid_at' => now()]);

        $cart = $this->userRequest($buyerToken)->getJson('/api/v1/cart')->assertOk();
        $this->assertCount(1, $cart->json('data.items'));
        $this->assertSame(1100, $cart->json('data.items.0.unit_cash_amount'));
        $this->assertStringContainsString('不辣', (string) $cart->json('data.items.0.options_text'));
    }

    /** @return array{0:string,1:string} */
    private function publishProduct(): array
    {
        [$owner, $ownerToken] = $this->loginAndConsent('13800138600');
        $storeId = $this->withToken($ownerToken)->postJson('/api/v1/me/stores', [
            'name' => '属性加料测试店', 'contact_phone' => '13800138600', 'address' => '东区测试街 1 号',
        ])->assertCreated()->json('data.id');
        [, $operationsToken] = $this->admin('operations_admin', 'store-option-operations');
        $this->withToken($operationsToken)->postJson("/api/v1/admin/stores/{$storeId}/review", [
            'action' => 'approve', 'commission_rate_bps' => 800,
        ])->assertOk();
        Store::query()->where('public_id', $storeId)->firstOrFail()->update(['support_pickup' => true]);
        $managerToken = $this->withToken($ownerToken)->postJson("/api/v1/me/stores/{$storeId}/manager-session")
            ->assertCreated()->json('data.access_token');

        $product = $this->withToken($managerToken)->postJson('/api/v1/store-manager/products', [
            'name' => '招牌拌饭', 'gallery_images' => ['https://cdn.example.test/rice.png'], 'status' => 'on_sale',
            'skus' => [['name' => '标准份', 'cash_amount' => 1000, 'fulfillment_type' => 'logistics', 'stock_quantity' => 10]],
        ])->assertCreated();
        $productId = $product->json('data.id');
        $skuId = $product->json('data.skus.0.id');

        StoreProduct::query()->where('public_id', $productId)->firstOrFail()->update([
            'attributes' => [[
                'name' => '辣度', 'selection' => 'single', 'min' => 1, 'max' => 1,
                'options' => [['name' => '不辣', 'cash_amount' => 0], ['name' => '微辣', 'cash_amount' => 100]],
            ]],
            'toppings' => [[
                'name' => '加料', 'selection' => 'multi', 'min' => 0, 'max' => 2,
                'options' => [
                    ['name' => '加蛋', 'cash_amount' => 200],
                    ['name' => '加饭', 'cash_amount' => 100],
                    ['name' => '加肠', 'cash_amount' => 300],
                ],
            ]],
        ]);

        return [$skuId, $productId];
    }

    private function userRequest(string $token, array $headers = []): static
    {
        return $this->withToken($token)->withHeaders([...$headers, 'X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'store-option-device']);
    }

    private function loginAndConsent(string $phone): array
    {
        $user = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'nickname' => '选项目用户'.$phone,
            'phone' => $phone,
            'phone_hash' => hash('sha256', $phone),
            'phone_verified_at' => now(),
            'campus_id' => $this->campus->id,
            'status' => 'active',
        ]);
        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_fingerprint_hash' => hash('sha256', 'store-option-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'store-option-refresh-'.$phone),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);
        $token = app(AccessTokenService::class)->issue($user, $session)['token'];
        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=account')->json('data') as $index => $document) {
            $this->withToken($token)->withHeaders(['Idempotency-Key' => 'store-option-consent-'.$phone.'-'.$index, 'X-Client-Platform' => 'h5-browser'])->postJson('/api/v1/me/legal-consents', ['legal_document_version_id' => $document['id'], 'action' => 'accept', 'acknowledge_service_restriction' => false])->assertCreated();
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
