<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Jobs\PrintDealerReceiptJob;
use App\Modules\Inventory\Models\Inventory;
use App\Modules\Product\Models\Product;
use App\Modules\Product\Models\ProductCategory;
use App\Modules\Product\Models\ProductSku;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RegionDealerProcurementFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_discounts_quote_each_dealer_level_and_reject_non_dealers(): void
    {
        $this->seed(RbacSeeder::class);
        $sku = $this->dealerSku('default', 10000);
        $levels = [
            'province' => 9000,
            'city' => 9300,
            'district' => 9500,
        ];
        foreach ($levels as $level => $expected) {
            $dealer = $this->createAdmin('dealer-'.$level, 'region_agent');
            $dealer->regionAssignments()->create($this->assignment($level));
            $this->withToken($this->login($dealer))->getJson('/api/v1/admin/dealer-procurement/catalog')
                ->assertOk()
                ->assertJsonPath('data.dealer_level', $level)
                ->assertJsonPath('data.items.0.retail_amount', 10000)
                ->assertJsonPath('data.items.0.purchase_amount', $expected);

            $this->withToken($this->login($dealer))->postJson('/api/v1/admin/dealer-procurement/preview', [
                'items' => [['sku_id' => $sku->public_id, 'quantity' => 2]],
            ])->assertOk()
                ->assertJsonPath('data.discount_bps', $expected)
                ->assertJsonPath('data.purchase_amount', $expected * 2);
        }

        $ordinaryAdmin = $this->createAdmin('ordinary-admin', 'customer_service');
        $this->withToken($this->login($ordinaryAdmin))->getJson('/api/v1/admin/dealer-procurement/catalog')->assertForbidden();
        $root = $this->createAdmin('not-dealer-root', 'super_admin');
        $this->withToken($this->login($root))->getJson('/api/v1/admin/dealer-procurement/catalog')->assertForbidden();
    }

    public function test_platform_can_publish_editable_discounts_and_existing_orders_keep_snapshots(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->createAdmin('discount-root', 'super_admin');
        $dealer = $this->createAdmin('discount-dealer', 'region_agent');
        $dealer->regionAssignments()->create($this->assignment('province'));
        $sku = $this->dealerSku('editable', 10000);
        $rootToken = $this->login($root);
        $dealerToken = $this->login($dealer);

        $this->withToken($rootToken)->getJson('/api/v1/admin/region-dealer-discounts')
            ->assertOk()->assertJsonPath('data.value.province_bps', 9000)
            ->assertJsonPath('data.value.city_bps', 9300)
            ->assertJsonPath('data.value.district_bps', 9500);
        $this->withToken($rootToken)->putJson('/api/v1/admin/region-dealer-discounts', [
            'province_bps' => 8800, 'city_bps' => 9100, 'district_bps' => 9400,
            'reason' => '测试经销商折扣配置发布',
        ])->assertOk()->assertJsonPath('data.value.province_bps', 8800);
        $this->assertDatabaseHas('operation_logs', ['action' => 'region_dealer.discounts_update']);

        $response = $this->withToken($dealerToken)->withHeader('Idempotency-Key', 'editable-discount-order-0001')
            ->postJson('/api/v1/admin/dealer-procurement/orders', $this->orderPayload($sku, 1))
            ->assertCreated()
            ->assertJsonPath('data.discount_bps', 8800)
            ->assertJsonPath('data.purchase_amount', 8800);
        $orderId = $response->json('data.id');

        $this->withToken($rootToken)->putJson('/api/v1/admin/region-dealer-discounts', [
            'province_bps' => 8500, 'city_bps' => 9200, 'district_bps' => 9600,
            'reason' => '再次调整折扣验证历史快照',
        ])->assertOk();
        $this->withToken($dealerToken)->getJson('/api/v1/admin/dealer-procurement/orders/'.$orderId)
            ->assertOk()->assertJsonPath('data.discount_bps', 8800)
            ->assertJsonPath('data.purchase_amount', 8800);
        $this->withToken($dealerToken)->postJson('/api/v1/admin/dealer-procurement/preview', [
            'items' => [['sku_id' => $sku->public_id, 'quantity' => 1]],
        ])->assertOk()->assertJsonPath('data.purchase_amount', 8500);
    }

    public function test_purchase_reserves_inventory_cancellation_releases_and_payment_consumes(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->createAdmin('inventory-root', 'super_admin');
        $dealer = $this->createAdmin('inventory-dealer', 'region_agent');
        $dealer->regionAssignments()->create($this->assignment('province'));
        $sku = $this->dealerSku('inventory', 10000, 20);
        $dealerToken = $this->login($dealer);
        $rootToken = $this->login($root);

        $first = $this->withToken($dealerToken)->withHeader('Idempotency-Key', 'inventory-order-cancel-0001')
            ->postJson('/api/v1/admin/dealer-procurement/orders', $this->orderPayload($sku, 2))->assertCreated();
        $cancelledId = $first->json('data.id');
        $this->assertInventory($sku, 20, 2);

        $this->withToken($dealerToken)->withHeader('Idempotency-Key', 'inventory-order-cancel-0001')
            ->postJson('/api/v1/admin/dealer-procurement/orders', $this->orderPayload($sku, 2))
            ->assertOk()->assertJsonPath('data.id', $cancelledId);
        $this->assertDatabaseCount('dealer_purchase_orders', 1);
        $this->assertInventory($sku, 20, 2);

        $this->withToken($dealerToken)->postJson("/api/v1/admin/dealer-procurement/orders/{$cancelledId}/cancel", [
            'reason' => '经销商测试取消进货单',
        ])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertInventory($sku, 20, 0);
        $this->assertDatabaseHas('dealer_inventory_reservations', ['status' => 'released', 'quantity' => 2]);

        $paid = $this->withToken($dealerToken)->withHeader('Idempotency-Key', 'inventory-order-paid-00001')
            ->postJson('/api/v1/admin/dealer-procurement/orders', $this->orderPayload($sku, 3))->assertCreated();
        $paidId = $paid->json('data.id');
        $this->withToken($rootToken)->getJson('/api/v1/admin/dealer-orders?keyword='.$dealer->account)
            ->assertOk()->assertJsonCount(2, 'data.items');
        $this->withToken($rootToken)->postJson("/api/v1/admin/dealer-orders/{$paidId}/confirm-payment", [
            'payment_reference' => 'OFFLINE-20261128-001',
            'reason' => '已核实经销商线下转账',
        ])->assertOk()->assertJsonPath('data.status', 'paid');
        $this->assertInventory($sku, 17, 0);
        $this->assertDatabaseHas('dealer_inventory_reservations', ['status' => 'consumed', 'quantity' => 3]);
        $this->assertDatabaseHas('operation_logs', ['action' => 'region_dealer.payment_confirm']);
    }

    public function test_best_available_level_wins_and_orders_are_isolated_per_dealer(): void
    {
        $this->seed(RbacSeeder::class);
        $dealer = $this->createAdmin('best-level-dealer', 'region_agent');
        $dealer->regionAssignments()->createMany([
            $this->assignment('district'), $this->assignment('city'), $this->assignment('province'),
        ]);
        $other = $this->createAdmin('other-dealer', 'region_agent');
        $other->regionAssignments()->create($this->assignment('district'));
        $sku = $this->dealerSku('best', 9999);
        $token = $this->login($dealer);

        $this->withToken($token)->postJson('/api/v1/admin/dealer-procurement/preview', [
            'items' => [['sku_id' => $sku->public_id, 'quantity' => 1]],
        ])->assertOk()->assertJsonPath('data.dealer_level', 'province')
            ->assertJsonPath('data.purchase_amount', 8999);
        $order = $this->withToken($token)->withHeader('Idempotency-Key', 'best-level-order-000001')
            ->postJson('/api/v1/admin/dealer-procurement/orders', $this->orderPayload($sku, 1))->assertCreated();
        $this->withToken($this->login($other))->getJson('/api/v1/admin/dealer-procurement/orders/'.$order->json('data.id'))->assertNotFound();
        $this->withToken($this->login($other))->getJson('/api/v1/admin/dealer-procurement/orders')
            ->assertOk()->assertJsonCount(0, 'data.items');
    }

    public function test_procurement_rejects_retail_products_unassigned_dealers_and_insufficient_stock(): void
    {
        $this->seed(RbacSeeder::class);
        $dealer = $this->createAdmin('validation-dealer', 'region_agent');
        $dealer->regionAssignments()->create($this->assignment('city'));
        $retailSku = $this->dealerSku('retail-only', 10000, 10, 'retail');
        $dealerSku = $this->dealerSku('out-of-stock', 10000, 1);
        $token = $this->login($dealer);

        $this->withToken($token)->postJson('/api/v1/admin/dealer-procurement/preview', [
            'items' => [['sku_id' => $retailSku->public_id, 'quantity' => 1]],
        ])->assertUnprocessable();
        $this->withToken($token)->withHeader('Idempotency-Key', 'insufficient-stock-00001')
            ->postJson('/api/v1/admin/dealer-procurement/orders', $this->orderPayload($dealerSku, 2))->assertUnprocessable();
        $this->assertDatabaseCount('dealer_purchase_orders', 0);
        $this->assertInventory($dealerSku, 1, 0);

        $unassigned = $this->createAdmin('unassigned-dealer', 'region_agent');
        $this->withToken($this->login($unassigned))->getJson('/api/v1/admin/dealer-procurement/catalog')->assertUnprocessable();
    }

    public function test_dealer_product_requires_cash_price_and_public_mall_still_uses_retail_price(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->createAdmin('dealer-product-root', 'super_admin');
        $token = $this->login($root);
        $category = $this->withToken($token)->postJson('/api/v1/admin/product-categories', [
            'name' => '经销商商品分类', 'slug' => 'dealer-product-category',
        ])->assertCreated()->json('data.id');
        $payload = [
            'category_id' => $category, 'product_type' => 'dealer', 'name' => '经销商专供商品',
            'description' => '普通商城继续展示零售价。',
            'skus' => [[
                'sku_code' => 'DEALER-PUBLISH-1', 'name' => '默认规格', 'specs' => ['规格' => '默认'],
                'fulfillment_type' => 'no_logistics',
                'purchase_options' => [['purchase_mode' => 'points', 'cash_amount' => 0, 'points' => 1000, 'enabled' => true]],
            ]],
        ];
        $created = $this->withToken($token)->withHeader('Idempotency-Key', 'dealer-product-create-001')
            ->postJson('/api/v1/admin/products', $payload)->assertCreated()
            ->assertJsonPath('data.product_type', 'dealer')->json('data');
        $this->withToken($token)->withHeader('Idempotency-Key', 'dealer-product-invalid-01')
            ->postJson('/api/v1/admin/products/'.$created['id'].'/status', ['action' => 'publish', 'reason' => '验证经销商商品纯现金价格要求'])
            ->assertUnprocessable();

        $payload['skus'][0]['purchase_options'][] = ['purchase_mode' => 'cash', 'cash_amount' => 10000, 'points' => 0, 'enabled' => true];
        $payload['version'] = 1;
        $this->withToken($token)->putJson('/api/v1/admin/products/'.$created['id'], $payload)->assertOk();
        $this->withToken($token)->withHeader('Idempotency-Key', 'dealer-product-publish-01')
            ->postJson('/api/v1/admin/products/'.$created['id'].'/status', ['action' => 'publish', 'reason' => '经销商商品零售价配置完成'])
            ->assertOk()->assertJsonPath('data.status', 'on_sale');
        $this->flushHeaders();
        $this->getJson('/api/v1/products/'.$created['id'])->assertOk()
            ->assertJsonPath('data.product_type', 'dealer')
            ->assertJsonPath('data.skus.0.purchase_options.1.purchase_mode', 'cash')
            ->assertJsonPath('data.skus.0.purchase_options.1.cash_amount', 10000);
    }

    public function test_paid_order_ships_with_logistics_without_touching_inventory(): void
    {
        $this->seed(RbacSeeder::class);
        Queue::fake();
        $root = $this->createAdmin('ship-root', 'super_admin');
        $dealer = $this->createAdmin('ship-dealer', 'region_agent');
        $dealer->regionAssignments()->create($this->assignment('province'));
        $sku = $this->dealerSku('ship', 10000, 10);
        $dealerToken = $this->login($dealer);
        $rootToken = $this->login($root);

        $order = $this->withToken($dealerToken)->withHeader('Idempotency-Key', 'ship-order-key-0000001')
            ->postJson('/api/v1/admin/dealer-procurement/orders', $this->orderPayload($sku, 2))->assertCreated();
        $orderId = $order->json('data.id');

        $this->withToken($rootToken)->postJson("/api/v1/admin/dealer-orders/{$orderId}/ship", [
            'carrier_code' => 'SF',
            'carrier_name' => '顺丰速运',
            'tracking_no' => 'SF1234567890',
            'reason' => '仓库核对整单发货',
        ])->assertUnprocessable();

        $this->withToken($rootToken)->postJson("/api/v1/admin/dealer-orders/{$orderId}/confirm-payment", [
            'payment_reference' => 'OFFLINE-SHIP-0001',
            'reason' => '已核实经销商线下转账',
        ])->assertOk();
        $this->assertInventory($sku, 8, 0);

        $this->withToken($rootToken)->postJson("/api/v1/admin/dealer-orders/{$orderId}/ship", [
            'carrier_code' => 'SF',
            'carrier_name' => '顺丰速运',
            'tracking_no' => 'SF1234567890',
            'reason' => '仓库核对整单发货',
        ])->assertOk()
            ->assertJsonPath('data.status', 'shipped')
            ->assertJsonPath('data.carrier_name', '顺丰速运')
            ->assertJsonPath('data.tracking_no', 'SF1234567890');

        $this->assertInventory($sku, 8, 0);
        $this->assertDatabaseHas('operation_logs', ['action' => 'region_dealer.ship']);
        Queue::assertPushed(PrintDealerReceiptJob::class);

        $this->withToken($rootToken)->postJson("/api/v1/admin/dealer-orders/{$orderId}/ship", [
            'carrier_name' => '中通快递',
            'tracking_no' => 'ZTO0001',
            'reason' => '重复发货应被拒绝',
        ])->assertUnprocessable();

        $this->withToken($dealerToken)->getJson('/api/v1/admin/dealer-procurement/orders/'.$orderId)
            ->assertOk()
            ->assertJsonPath('data.status', 'shipped')
            ->assertJsonPath('data.carrier_name', '顺丰速运')
            ->assertJsonPath('data.tracking_no', 'SF1234567890');
        $this->withToken($dealerToken)->getJson('/api/v1/admin/dealer-procurement/orders?status=shipped')
            ->assertOk()->assertJsonCount(1, 'data.items');
    }

    /** @return array{level:string,province:string,city?:string,district?:string} */
    private function assignment(string $level): array
    {
        return match ($level) {
            'province' => ['level' => 'province', 'province' => '江西省'],
            'city' => ['level' => 'city', 'province' => '江西省', 'city' => '南昌市'],
            'district' => ['level' => 'district', 'province' => '江西省', 'city' => '南昌市', 'district' => '红谷滩区'],
        };
    }

    private function dealerSku(string $suffix, int $price, int $stock = 100, string $type = 'dealer'): ProductSku
    {
        $root = AdminUser::query()->firstOrCreate(['account' => 'product-root-'.$suffix], [
            'display_name' => '商品测试管理员', 'password' => 'StrongPassword123!', 'status' => 'active',
        ]);
        $category = ProductCategory::query()->create(['name' => '经销商分类'.$suffix, 'slug' => 'dealer-'.$suffix]);
        $product = Product::query()->create([
            'product_category_id' => $category->id,
            'product_type' => $type,
            'name' => '经销商测试商品'.$suffix,
            'description' => '<p>独立经销商采购测试商品</p>',
            'status' => 'on_sale',
            'idempotency_key_hash' => hash('sha256', 'product-'.$suffix),
            'created_by_admin_id' => $root->id,
        ]);
        $sku = ProductSku::query()->create([
            'product_id' => $product->id, 'sku_code' => 'DEALER-'.$suffix,
            'name' => '默认规格', 'specs' => ['规格' => '默认'], 'fulfillment_type' => 'no_logistics',
        ]);
        $sku->purchaseOptions()->create(['purchase_mode' => 'cash', 'cash_amount' => $price, 'points' => 0, 'enabled' => true, 'channels' => ['wechat_mini', 'wechat_h5', 'web_h5']]);
        Inventory::query()->create(['product_sku_id' => $sku->id, 'on_hand_quantity' => $stock]);

        return $sku;
    }

    /** @return array<string,mixed> */
    private function orderPayload(ProductSku $sku, int $quantity): array
    {
        return [
            'items' => [['sku_id' => $sku->public_id, 'quantity' => $quantity]],
            'recipient_name' => '经销商收货人', 'recipient_phone' => '13800138000',
            'shipping_address' => '江西省南昌市红谷滩区测试路 1 号', 'remark' => '自动化测试进货单',
        ];
    }

    private function assertInventory(ProductSku $sku, int $onHand, int $reserved): void
    {
        $this->assertDatabaseHas('inventories', [
            'product_sku_id' => $sku->id, 'on_hand_quantity' => $onHand, 'reserved_quantity' => $reserved,
        ]);
    }

    private function createAdmin(string $account, string $role): AdminUser
    {
        $admin = AdminUser::query()->create([
            'account' => $account, 'display_name' => $account,
            'password' => 'StrongPassword123!', 'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', $role)->value('id'));

        return $admin;
    }

    private function login(AdminUser $admin): string
    {
        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $admin->account, 'password' => 'StrongPassword123!',
        ])->assertOk()->json('data.access_token');
    }
}
