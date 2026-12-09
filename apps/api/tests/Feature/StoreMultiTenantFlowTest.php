<?php

namespace Tests\Feature;

use App\Common\Support\XlsxSpreadsheet;
use App\Models\User;
use App\Modules\Account\Models\UserAddress;
use App\Modules\Account\Models\UserAssetAccount;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Audit\Models\OperationLog;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreCampus;
use App\Modules\Store\Models\StoreInventory;
use App\Modules\Store\Models\StoreMember;
use App\Modules\Store\Models\StoreProduct;
use App\Modules\Store\Services\StoreBulkImportService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class StoreMultiTenantFlowTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->campus = Campus::query()->firstOrFail();
    }

    public function test_application_review_and_mobile_workbench_manage_products_in_isolation(): void
    {
        [$owner, $ownerToken] = $this->loginAndConsent('13800138401');
        $applied = $this->withToken($ownerToken)->postJson('/api/v1/me/stores', [
            'name' => '青禾文创店',
            'contact_phone' => '13800138401',
            'description' => '校园原创文创与生活好物。',
            'address' => '东区生活广场 1 号',
            'business_hours' => '09:00-21:00',
        ])->assertCreated()->assertJsonPath('data.status', 'pending');
        $storeId = $applied->json('data.id');

        $this->withToken($ownerToken)->getJson('/api/v1/me/stores')
            ->assertOk()->assertJsonPath('data.items.0.id', $storeId)->assertJsonPath('data.items.0.status', 'pending');
        $this->withToken($ownerToken)->postJson("/api/v1/me/stores/{$storeId}/manager-session")
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

        [$auditor, $auditorToken] = $this->admin('auditor', 'store-auditor');
        $this->withToken($auditorToken)->postJson("/api/v1/admin/stores/{$storeId}/review", ['action' => 'approve'])->assertForbidden();

        [, $operationsToken] = $this->admin('operations_admin', 'store-operations');
        $navigation = $this->withToken($operationsToken)->getJson('/api/v1/admin/navigation')->assertOk()->json('data');
        $this->assertSame('/stores', collect($navigation)->firstWhere('code', 'stores')['path']);
        $this->withToken($operationsToken)->postJson("/api/v1/admin/stores/{$storeId}/review", [
            'action' => 'reject', 'reason' => '门店照片与经营地址不清晰',
        ])->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.reject_reason', '门店照片与经营地址不清晰');
        $this->withToken($ownerToken)->putJson("/api/v1/me/stores/{$storeId}", ['description' => '校园原创文创与生活好物，支持校内自提。'])
            ->assertOk()->assertJsonPath('data.description', '校园原创文创与生活好物，支持校内自提。');
        $this->withToken($ownerToken)->postJson("/api/v1/me/stores/{$storeId}/resubmit")
            ->assertOk()->assertJsonPath('data.status', 'pending');
        $this->withToken($operationsToken)->postJson("/api/v1/admin/stores/{$storeId}/review", [
            'action' => 'approve', 'commission_rate_bps' => 800,
        ])->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.commission_rate_bps', 800);

        $session = $this->withToken($ownerToken)->postJson("/api/v1/me/stores/{$storeId}/manager-session")->assertCreated();
        $managerToken = $session->json('data.access_token');
        $this->withToken($managerToken)->getJson('/api/v1/store-manager/profile')
            ->assertOk()->assertJsonPath('data.member.role', 'owner')->assertJsonPath('data.store.status', 'active');

        $categoryId = $this->withToken($managerToken)->postJson('/api/v1/store-manager/categories', ['name' => '文创周边'])
            ->assertCreated()->json('data.id');
        $product = $this->withToken($managerToken)->postJson('/api/v1/store-manager/products', [
            'name' => '校园文创帆布袋',
            'subtitle' => '限量发售',
            'description' => '加厚帆布，校内自提。',
            'cover_url' => 'https://cdn.example.com/store/cover.png',
            'gallery_images' => ['https://cdn.example.com/store/cover.png'],
            'category_id' => $categoryId,
            'status' => 'on_sale',
            'skus' => [[
                'name' => '米白标准款', 'specs' => ['颜色' => '米白'], 'cash_amount' => 2990,
                'fulfillment_type' => 'no_logistics', 'stock_quantity' => 12,
            ]],
        ])->assertCreated()->assertJsonPath('data.status', 'on_sale')->assertJsonPath('data.skus.0.available_quantity', 12);
        $productId = $product->json('data.id');
        $skuId = $product->json('data.skus.0.id');
        $inventoryVersion = $product->json('data.skus.0.inventory_version');

        $this->withHeaders(['Authorization' => ''])->getJson('/api/v1/stores')->assertOk()
            ->assertJsonPath('data.items.0.id', $storeId)->assertJsonPath('data.items.0.product_count', 1);
        $this->withHeaders(['Authorization' => ''])->getJson('/api/v1/store-products/'.$productId)->assertOk()->assertJsonPath('data.name', '校园文创帆布袋');
        $this->withHeaders(['Authorization' => ''])->getJson("/api/v1/stores/{$storeId}/products")->assertOk()->assertJsonCount(1, 'data.items');

        $this->withToken($managerToken)->postJson("/api/v1/store-manager/inventory/{$skuId}/adjust", [
            'action' => 'increase', 'quantity' => 5, 'version' => $inventoryVersion, 'reason' => '门店补货。',
        ])->assertOk()->assertJsonPath('data.on_hand_quantity', 17);

        $this->withToken($managerToken)->postJson("/api/v1/store-manager/products/{$productId}/status", ['action' => 'off_shelf'])
            ->assertOk()->assertJsonPath('data.status', 'off_shelf');
        $this->withHeaders(['Authorization' => ''])->getJson('/api/v1/store-products/'.$productId)->assertNotFound();

        $this->withToken($operationsToken)->getJson('/api/v1/admin/store-products')
            ->assertOk()->assertJsonPath('data.items.0.store.id', $storeId)->assertJsonPath('data.items.0.sku_count', 1);
        $this->withToken($operationsToken)->postJson("/api/v1/admin/store-products/{$productId}/status", [
            'action' => 'off_shelf', 'reason' => '商品图片与描述不符',
        ])->assertOk()->assertJsonPath('data.admin_off_shelf_reason', '商品图片与描述不符');
        $this->withToken($managerToken)->postJson("/api/v1/store-manager/products/{$productId}/status", ['action' => 'publish'])
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
        $this->withToken($operationsToken)->postJson("/api/v1/admin/store-products/{$productId}/status", ['action' => 'clear_block'])
            ->assertOk()->assertJsonPath('data.admin_off_shelf_reason', null);
        $this->withToken($managerToken)->postJson("/api/v1/store-manager/products/{$productId}/status", ['action' => 'publish'])
            ->assertOk()->assertJsonPath('data.status', 'on_sale');

        $this->withToken($operationsToken)->postJson("/api/v1/admin/stores/{$storeId}/status", ['action' => 'suspend', 'reason' => '资质复核'])
            ->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->withToken($managerToken)->getJson('/api/v1/store-manager/profile')
            ->assertForbidden()->assertJsonPath('code', 'STORE_NOT_ACTIVE');
        $this->withToken($operationsToken)->postJson("/api/v1/admin/stores/{$storeId}/status", ['action' => 'activate'])
            ->assertOk()->assertJsonPath('data.status', 'active');
        $this->withToken($managerToken)->getJson('/api/v1/store-manager/profile')->assertOk();

        [$other, $otherToken] = $this->loginAndConsent('13800138402');
        $this->withToken($otherToken)->postJson("/api/v1/me/stores/{$storeId}/manager-session")->assertUnprocessable();
        $this->withToken($otherToken)->getJson('/api/v1/store-manager/profile')->assertUnauthorized();
        $this->assertNotSame($owner->id, $other->id);
    }

    public function test_admin_can_batch_off_shelf_store_products_and_list_shows_campus(): void
    {
        [$owner, $ownerToken] = $this->loginAndConsent('13800138410');
        $storeId = $this->withToken($ownerToken)->postJson('/api/v1/me/stores', [
            'name' => '批量下架测试店', 'contact_phone' => '13800138410', 'address' => '东区生活广场 2 号',
        ])->assertCreated()->json('data.id');
        [, $operationsToken] = $this->admin('operations_admin', 'store-ops-batch');
        $this->withToken($operationsToken)->postJson("/api/v1/admin/stores/{$storeId}/review", [
            'action' => 'approve', 'commission_rate_bps' => 800,
        ])->assertOk();
        $managerToken = $this->withToken($ownerToken)->postJson("/api/v1/me/stores/{$storeId}/manager-session")->assertCreated()->json('data.access_token');

        $categoryId = $this->withToken($managerToken)->postJson('/api/v1/store-manager/categories', ['name' => '批量分类'])->assertCreated()->json('data.id');
        $productIds = [];
        foreach (['批量商品一', '批量商品二'] as $name) {
            $productIds[] = $this->withToken($managerToken)->postJson('/api/v1/store-manager/products', [
                'name' => $name, 'category_id' => $categoryId, 'status' => 'on_sale',
                'skus' => [['name' => '标准款', 'cash_amount' => 1990, 'fulfillment_type' => 'no_logistics', 'stock_quantity' => 5]],
            ])->assertCreated()->json('data.id');
        }

        $campusName = Store::query()->where('public_id', $storeId)->firstOrFail()->campus?->name;
        $this->withToken($operationsToken)->getJson('/api/v1/admin/store-products')
            ->assertOk()
            ->assertJsonPath('data.items.0.store.id', $storeId)
            ->assertJsonPath('data.items.0.campus.name', $campusName)
            ->assertJsonPath('data.items.1.campus.name', $campusName);

        $this->withToken($operationsToken)->postJson('/api/v1/admin/store-products/batch-status', [
            'product_ids' => $productIds, 'action' => 'off_shelf', 'reason' => '批量违规下架',
        ])->assertOk()->assertJsonPath('data.succeeded', 2)->assertJsonPath('data.skipped', 0);

        $listed = $this->withToken($operationsToken)->getJson('/api/v1/admin/store-products')->assertOk()->json('data.items');
        $this->assertCount(2, $listed);
        foreach ($listed as $item) {
            $this->assertSame('批量违规下架', $item['admin_off_shelf_reason']);
        }

        // 已被平台下架的商品再次批量下架会被跳过
        $this->withToken($operationsToken)->postJson('/api/v1/admin/store-products/batch-status', [
            'product_ids' => $productIds, 'action' => 'off_shelf', 'reason' => '重复下架',
        ])->assertOk()->assertJsonPath('data.succeeded', 0)->assertJsonPath('data.skipped', 2);

        // 批量解除下架限制
        $this->withToken($operationsToken)->postJson('/api/v1/admin/store-products/batch-status', [
            'product_ids' => $productIds, 'action' => 'clear_block',
        ])->assertOk()->assertJsonPath('data.succeeded', 2);

        // 无效动作被拒绝
        $this->withToken($operationsToken)->postJson('/api/v1/admin/store-products/batch-status', [
            'product_ids' => $productIds, 'action' => 'delete',
        ])->assertUnprocessable();
    }

    public function test_store_skus_flow_through_cart_checkout_and_admin_settlement(): void
    {
        [$owner, $ownerToken] = $this->loginAndConsent('13800138403');
        $storeId = $this->withToken($ownerToken)->postJson('/api/v1/me/stores', [
            'name' => '拾光零食铺', 'contact_phone' => '13800138403', 'address' => '西区二食堂旁',
        ])->assertCreated()->json('data.id');
        [, $operationsToken] = $this->admin('operations_admin', 'store-ops-2');
        $this->withToken($operationsToken)->postJson("/api/v1/admin/stores/{$storeId}/review", [
            'action' => 'approve', 'commission_rate_bps' => 800,
        ])->assertOk();
        $managerToken = $this->withToken($ownerToken)->postJson("/api/v1/me/stores/{$storeId}/manager-session")->assertCreated()->json('data.access_token');
        $this->withToken($managerToken)->putJson('/api/v1/store-manager/store', ['shipping_fee_amount' => 500])->assertOk();
        // 配送范围 0 表示不限，营业时间支持逗号分隔多时段
        $this->withToken($managerToken)->putJson('/api/v1/store-manager/store', [
            'delivery_radius_meters' => 0,
            'business_hours' => '09:00-12:00,14:00-21:00',
        ])->assertOk()
            ->assertJsonPath('data.delivery_radius_meters', 0)
            ->assertJsonPath('data.business_hours', '09:00-12:00,14:00-21:00');
        $this->withToken($managerToken)->getJson('/api/v1/store-manager/profile')->assertOk()
            ->assertJsonPath('data.store.delivery_radius_meters', 0)
            ->assertJsonPath('data.store.business_hours', '09:00-12:00,14:00-21:00');
        // 后续结账需要在任意运行时刻都处于营业时间，避免测试运行时段落在营业时间之外
        $this->withToken($managerToken)->putJson('/api/v1/store-manager/store', ['business_hours' => null])->assertOk();
        $product = $this->withToken($managerToken)->postJson('/api/v1/store-manager/products', [
            'name' => '手作曲奇礼盒', 'status' => 'on_sale',
            'skus' => [['name' => '单盒', 'cash_amount' => 2990, 'fulfillment_type' => 'logistics', 'stock_quantity' => 10]],
        ])->assertCreated();
        $skuId = $product->json('data.skus.0.id');
        $productId = $product->json('data.id');
        $this->assertSame($skuId, $product->json('data.skus.0.id'));

        [$buyer, $buyerToken] = $this->loginAndConsent('13800138404');
        UserAssetAccount::query()->firstOrCreate(['user_id' => $buyer->id])->update(['wallet_available_cents' => 10000]);
        $address = UserAddress::query()->create([
            'user_id' => $buyer->id, 'recipient_name' => '测试同学', 'phone' => '13800138404',
            'province' => '江西省', 'city' => '赣州市', 'district' => '章贡区', 'detail' => '校园东区 1 栋',
            'is_default' => true,
        ]);
        $this->withToken($buyerToken)->postJson('/api/v1/cart/items', ['sku_id' => $skuId, 'purchase_mode' => 'cash', 'quantity' => 2])
            ->assertCreated()->assertJsonPath('data.items.0.source', 'store')
            ->assertJsonPath('data.items.0.unit_cash_amount', 2990)
            ->assertJsonPath('data.items.0.store.id', $storeId);
        $this->withToken($buyerToken)->postJson('/api/v1/shipping/quote', ['address_id' => $address->public_id])
            ->assertOk()->assertJsonPath('data.shipping_cash_amount', 500);

        $request = [
            'capability_version' => 1,
            'items' => [['sku_id' => $skuId, 'quantity' => 2, 'purchase_mode' => 'cash']],
            'group_options' => [[
                'fulfillment_type' => 'logistics', 'address_id' => $address->public_id, 'coupon_id' => null, 'cash_payment_method' => 'wallet',
            ]],
        ];
        $preview = $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $request)
            ->assertOk()->assertJsonPath('data.payable_cash_amount', 6480)->assertJsonPath('data.shipping_amount', 500);
        $request['preview_token'] = $preview->json('data.preview_token');
        $created = $this->userRequest($buyerToken, ['Idempotency-Key' => 'store-checkout-order-0001'])
            ->postJson('/api/v1/orders', $request)->assertCreated();
        $orderId = $created->json('data.orders.0.id');
        $this->assertDatabaseHas('order_items', ['store_name' => '拾光零食铺', 'product_sku_id' => null, 'quantity' => 2]);
        $this->assertDatabaseHas('store_inventory_reservations', ['status' => 'reserved', 'quantity' => 2]);
        $this->assertDatabaseHas('store_inventories', ['on_hand_quantity' => 10, 'reserved_quantity' => 2]);

        $order = Order::query()->where('public_id', $orderId)->firstOrFail();
        $order->update(['status' => 'completed', 'paid_at' => now(), 'completed_at' => now()]);
        // 支付成功后本次购买的购物车商品应被扣减/移除
        $this->withToken($buyerToken)->getJson('/api/v1/cart')
            ->assertOk()->assertJsonCount(0, 'data.items');
        $item = OrderItem::query()->where('order_id', $order->id)->firstOrFail();
        $item->update(['paid_cash_amount' => 5980]);
        StoreInventory::query()->firstOrFail()->update(['on_hand_quantity' => 8, 'reserved_quantity' => 0]);

        [, $financeToken] = $this->admin('finance', 'store-finance');
        $period = ['period_start' => now()->subDay()->toDateString(), 'period_end' => now()->addDay()->toDateString()];
        $this->withToken($financeToken)->getJson("/api/v1/admin/stores/{$storeId}/settlement-preview?".http_build_query($period))
            ->assertOk()->assertJsonPath('data.gross_amount', 5980)->assertJsonPath('data.commission_amount', 478)->assertJsonPath('data.net_amount', 5502);
        $settlement = $this->withToken($financeToken)->postJson("/api/v1/admin/stores/{$storeId}/settlements", [...$period, 'remark' => '首期结算'])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.net_amount', 5502);
        $settlementId = $settlement->json('data.id');
        $this->withToken($financeToken)->postJson("/api/v1/admin/stores/{$storeId}/settlements", $period)
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
        $this->withToken($financeToken)->postJson("/api/v1/admin/store-settlements/{$settlementId}/confirm")->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->withToken($financeToken)->postJson("/api/v1/admin/store-settlements/{$settlementId}/pay")->assertOk()->assertJsonPath('data.status', 'paid');

        $this->withToken($managerToken)->getJson('/api/v1/store-manager/settlements')
            ->assertOk()->assertJsonPath('data.unbilled.item_count', 0)
            ->assertJsonPath('data.items.0.status', 'paid')->assertJsonPath('data.items.0.net_amount', 5502);
        $this->withToken($managerToken)->getJson('/api/v1/store-manager/orders?page=1')
            ->assertOk()->assertJsonPath('data.items.0.store_gross_amount', 5980);
        $this->withToken($managerToken)->getJson("/api/v1/store-manager/orders/{$orderId}")
            ->assertOk()->assertJsonPath('data.items.0.product_name', '手作曲奇礼盒');
        $this->withToken($managerToken)->getJson('/api/v1/store-manager/overview')
            ->assertOk()->assertJsonPath('data.product_counts.on_sale', 1);

        $this->assertDatabaseHas('store_settlement_items', ['gross_amount' => 5980, 'net_amount' => 5502]);
        $this->assertNotNull($productId);
        $this->assertNotSame($owner->id, $buyer->id);
    }

    public function test_store_reviews_activities_members_and_pickup_checkout(): void
    {
        [$owner, $ownerToken] = $this->loginAndConsent('13800138405');
        $storeId = $this->withToken($ownerToken)->postJson('/api/v1/me/stores', [
            'name' => '青禾轻食', 'contact_phone' => '13800138405', 'address' => '北区美食街 8 号',
        ])->assertCreated()->json('data.id');
        [, $operationsToken] = $this->admin('operations_admin', 'store-ops-reviews');
        $this->withToken($operationsToken)->postJson("/api/v1/admin/stores/{$storeId}/review", [
            'action' => 'approve', 'commission_rate_bps' => 800,
        ])->assertOk();
        $this->withToken($operationsToken)->putJson("/api/v1/admin/stores/{$storeId}", [
            'announcement' => '自提立减，欢迎光临', 'support_pickup' => true, 'package_fee_amount' => 200,
            'min_order_amount' => 1000, 'business_status' => 'open', 'tags' => ['校园推荐', '轻食'],
        ])->assertOk()->assertJsonPath('data.support_pickup', true)->assertJsonPath('data.package_fee_amount', 200);

        $managerToken = $this->withToken($ownerToken)->postJson("/api/v1/me/stores/{$storeId}/manager-session")->assertCreated()->json('data.access_token');
        $product = $this->withToken($managerToken)->postJson('/api/v1/store-manager/products', [
            'name' => '鸡胸沙拉', 'status' => 'on_sale',
            'skus' => [['name' => '标准份', 'cash_amount' => 2990, 'fulfillment_type' => 'logistics', 'stock_quantity' => 10]],
        ])->assertCreated();
        $skuId = $product->json('data.skus.0.id');

        [$buyer, $buyerToken] = $this->loginAndConsent('13800138406');
        UserAssetAccount::query()->firstOrCreate(['user_id' => $buyer->id])->update(['wallet_available_cents' => 10000]);
        $request = [
            'capability_version' => 1,
            'items' => [['sku_id' => $skuId, 'quantity' => 1, 'purchase_mode' => 'cash']],
            'group_options' => [[
                'fulfillment_type' => 'logistics', 'store_mode' => 'pickup', 'cash_payment_method' => 'wallet',
            ]],
            'remark' => '多加餐具',
        ];
        $preview = $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $request)
            ->assertOk()->assertJsonPath('data.shipping_amount', 0)->assertJsonPath('data.package_fee_amount', 200)->assertJsonPath('data.payable_cash_amount', 3190);
        $request['preview_token'] = $preview->json('data.preview_token');
        $created = $this->userRequest($buyerToken, ['Idempotency-Key' => 'store-pickup-review-01'])
            ->postJson('/api/v1/orders', $request)->assertCreated()
            ->assertJsonPath('data.orders.0.store_fulfillment_mode', 'pickup')
            ->assertJsonPath('data.orders.0.remark', '多加餐具');
        $orderId = $created->json('data.orders.0.id');
        $orderItemId = $created->json('data.orders.0.items.0.id');
        $this->assertDatabaseHas('orders', ['public_id' => $orderId, 'remark' => '多加餐具']);

        $order = Order::query()->where('public_id', $orderId)->firstOrFail();
        $order->update(['status' => 'completed', 'paid_at' => now(), 'completed_at' => now()]);
        OrderItem::query()->where('order_id', $order->id)->firstOrFail()
            ->update(['paid_cash_amount' => 2990]);

        $this->withToken($buyerToken)->getJson("/api/v1/stores/{$storeId}")
            ->assertOk()->assertJsonPath('data.business_status', 'open')
            ->assertJsonPath('data.announcement', '自提立减，欢迎光临')
            ->assertJsonPath('data.support_pickup', true)
            ->assertJsonPath('data.monthly_sales', 1)
            ->assertJsonPath('data.tags.0', '校园推荐');

        $review = $this->withToken($buyerToken)->postJson('/api/v1/store-reviews', [
            'store_id' => $storeId, 'order_item_id' => $orderItemId, 'rating' => 5,
            'content' => '分量足，沙拉很新鲜。', 'is_anonymous' => false,
        ])->assertCreated()->assertJsonPath('data.rating', 5);
        $reviewId = $review->json('data.id');
        $this->withToken($buyerToken)->postJson('/api/v1/store-reviews', [
            'store_id' => $storeId, 'order_item_id' => $orderItemId, 'rating' => 4,
        ])->assertUnprocessable();
        $this->getJson("/api/v1/stores/{$storeId}/reviews")
            ->assertOk()->assertJsonPath('data.summary.rating_avg', 5)->assertJsonPath('data.summary.rating_count', 1)
            ->assertJsonPath('data.items.0.content', '分量足，沙拉很新鲜。');

        $this->withToken($operationsToken)->getJson("/api/v1/admin/stores/{$storeId}/reviews")
            ->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.order_no', $order->order_no);
        $this->withToken($operationsToken)->postJson("/api/v1/admin/store-reviews/{$reviewId}/reply", ['content' => '感谢支持，欢迎再来。'])
            ->assertOk()->assertJsonPath('data.reply_content', '感谢支持，欢迎再来。');
        $this->withToken($operationsToken)->postJson("/api/v1/admin/store-reviews/{$reviewId}/status", ['status' => 'hidden'])
            ->assertOk()->assertJsonPath('data.status', 'hidden');
        $this->userRequest($buyerToken)->getJson("/api/v1/stores/{$storeId}/reviews")->assertOk()->assertJsonCount(0, 'data.items');

        $this->withToken($operationsToken)->postJson("/api/v1/admin/stores/{$storeId}/activities", [
            'type' => 'full_reduction', 'title' => '满 30 减 5', 'threshold_amount' => 3000, 'discount_amount' => 500, 'enabled' => true,
        ])->assertCreated()->assertJsonPath('data.title', '满 30 减 5');
        $this->userRequest($buyerToken)->getJson("/api/v1/stores/{$storeId}/activities")
            ->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.type', 'full_reduction');

        $this->withToken($operationsToken)->getJson("/api/v1/admin/stores/{$storeId}/stats?range=7")
            ->assertOk()->assertJsonPath('data.summary.valid_order_count', 1)
            ->assertJsonPath('data.summary.gross_amount', 3190)
            ->assertJsonPath('data.summary.fee_amount', 200)
            ->assertJsonPath('data.summary.net_amount', 3190);
        $this->withToken($operationsToken)->getJson("/api/v1/admin/stores/{$storeId}/customers")
            ->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.order_count', 1)
            ->assertJsonPath('data.items.0.level', 'normal');
    }

    public function test_admin_bulk_import_creates_stores_and_binds_owner_and_managers(): void
    {
        [$owner] = $this->loginAndConsent('13800138501');
        [$manager] = $this->loginAndConsent('13800138502');
        [$admin, $adminToken] = $this->admin('operations_admin', 'store-bulk-ops');

        $template = $this->withToken($adminToken)->get('/api/v1/admin/stores/import-template')->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $template->headers->get('content-type'));

        $content = XlsxSpreadsheet::write([[
            'name' => '批量建店',
            'rows' => [
                StoreBulkImportService::HEADERS,
                ['批量测试门店 A', '13800138501', '13800138502', '13800138501', $this->campus->name, '测试地址 1 号', '09:00-21:00', '测试简介', '3000', '10', '2', '0.5', '5'],
                ['批量测试门店 B', '13800138599', '', '', '', '', '', '', '', '', '', '', ''],
            ],
        ]]);
        $file = UploadedFile::fake()->createWithContent('stores.xlsx', $content);

        $result = $this->withToken($adminToken)->post('/api/v1/admin/stores/import', ['file' => $file])
            ->assertOk()
            ->assertJsonPath('data.created_count', 1)
            ->assertJsonPath('data.failed_count', 1)
            ->json('data');

        $store = Store::query()->where('public_id', $result['items'][0]['id'])->firstOrFail();
        $this->assertSame('active', $store->status);
        $this->assertSame($owner->id, (int) $store->owner_user_id);
        $this->assertSame($this->campus->id, (int) $store->campus_id);
        $this->assertSame(500, (int) $store->commission_rate_bps);
        $this->assertSame(3000, (int) $store->delivery_radius_meters);
        $this->assertSame(1, $result['items'][0]['manager_count']);
        $this->assertDatabaseHas('store_members', ['store_id' => $store->id, 'user_id' => $owner->id, 'role' => 'owner']);
        $this->assertDatabaseHas('store_members', ['store_id' => $store->id, 'user_id' => $manager->id, 'role' => 'manager', 'status' => 'active']);
        $this->assertDatabaseMissing('stores', ['name' => '批量测试门店 B']);
        $importLog = OperationLog::query()->where('action', 'store.bulk_import')->where('subject_id', $result['batch_id'])->firstOrFail();
        $this->assertSame($admin->id, (int) $importLog->admin_user_id);
        $this->assertSame('stores.xlsx', $importLog->after_value['file_name']);
        $this->assertSame(1, $importLog->after_value['created_count']);
        $this->assertSame(1, $importLog->after_value['failed_count']);
        $this->assertSame('店主手机号 13800138599 未找到可用账号，请先让对方注册。', $importLog->after_value['errors'][0]['message']);
    }

    public function test_admin_bulk_imports_stores_from_csv_and_downloads_csv_template(): void
    {
        [$owner] = $this->loginAndConsent('13800138503');
        [, $adminToken] = $this->admin('operations_admin', 'store-bulk-csv-ops');

        $template = $this->withToken($adminToken)->get('/api/v1/admin/stores/import-template?format=csv')->assertOk();
        $this->assertStringContainsString('text/csv', (string) $template->headers->get('content-type'));
        $this->assertStringContainsString('门店名称', $template->getContent());

        $content = "\xEF\xBB\xBF".implode(',', StoreBulkImportService::HEADERS)."\r\n"
            .'CSV批量门店,13800138503,,13800138503,'.$this->campus->name.',东区 3 号,09:00-21:00,CSV 导入,3000,10,2,0.5,5'."\r\n";
        $file = UploadedFile::fake()->createWithContent('stores.csv', $content);

        $this->withToken($adminToken)->post('/api/v1/admin/stores/import', ['file' => $file])
            ->assertOk()
            ->assertJsonPath('data.created_count', 1)
            ->assertJsonPath('data.failed_count', 0);

        $store = Store::query()->where('name', 'CSV批量门店')->firstOrFail();
        $this->assertSame($owner->id, (int) $store->owner_user_id);
        $this->assertSame($this->campus->id, (int) $store->campus_id);
    }

    public function test_owner_store_limit_defaults_to_50_and_hot_updates_for_new_applications(): void
    {
        [$owner, $ownerToken] = $this->loginAndConsent('13800138511');
        $this->withToken($ownerToken)->getJson('/api/v1/me/stores')
            ->assertOk()->assertJsonPath('data.owner_store_limit', 50);

        for ($index = 1; $index <= 4; $index++) {
            Store::query()->create([
                'owner_user_id' => $owner->id,
                'campus_id' => $this->campus->id,
                'name' => "上限测试门店 {$index}",
                'contact_phone' => '13800138511',
                'status' => Store::STATUS_PENDING,
                'applied_at' => now(),
            ]);
        }
        $this->withToken($ownerToken)->postJson('/api/v1/me/stores', [
            'name' => '上限测试门店 5', 'contact_phone' => '13800138511',
        ])->assertCreated();

        [, $adminToken] = $this->admin('operations_admin', 'store-limit-ops');
        $this->withToken($adminToken)->putJson('/api/v1/admin/stores/settings', ['owner_store_limit' => 5])
            ->assertOk()->assertJsonPath('data.owner_store_limit', 5);
        $this->withToken($ownerToken)->postJson('/api/v1/me/stores', [
            'name' => '上限测试门店 6', 'contact_phone' => '13800138511',
        ])->assertUnprocessable()->assertJsonPath(
            'details.errors.store.0',
            '同一账号最多同时运营 5 家门店，请先关停不再使用的门店。',
        );

        $this->withToken($adminToken)->putJson('/api/v1/admin/stores/settings', ['owner_store_limit' => 6])
            ->assertOk()->assertJsonPath('data.owner_store_limit', 6);
        $this->withToken($ownerToken)->postJson('/api/v1/me/stores', [
            'name' => '上限测试门店 6', 'contact_phone' => '13800138511',
        ])->assertCreated();
        $this->withToken($ownerToken)->getJson('/api/v1/me/stores')
            ->assertOk()->assertJsonPath('data.owner_store_limit', 6);
    }

    public function test_bulk_import_uses_login_phone_hash_and_enforces_hot_updated_limit(): void
    {
        [$owner] = $this->loginAndConsent('13800138512');
        [, $adminToken] = $this->admin('operations_admin', 'store-bulk-limit-ops');
        $this->withToken($adminToken)->putJson('/api/v1/admin/stores/settings', ['owner_store_limit' => 1])
            ->assertOk();

        $content = XlsxSpreadsheet::write([[
            'name' => '批量建店',
            'rows' => [
                StoreBulkImportService::HEADERS,
                ['批量上限门店 A', '13800138512', '', '13800138512', $this->campus->name, '', '', '', '', '', '', '', ''],
                ['批量上限门店 B', '13800138512', '', '13800138512', $this->campus->name, '', '', '', '', '', '', '', ''],
            ],
        ]]);
        $file = UploadedFile::fake()->createWithContent('store-owner-limit.xlsx', $content);
        $result = $this->withToken($adminToken)->post('/api/v1/admin/stores/import', ['file' => $file])
            ->assertOk()
            ->assertJsonPath('data.created_count', 1)
            ->assertJsonPath('data.failed_count', 1)
            ->json('data');

        $this->assertStringContainsString('同一账号最多同时运营 1 家门店', $result['errors'][0]['message']);
        $this->assertSame(1, Store::query()->withoutGlobalScope('campus_context')->where('owner_user_id', $owner->id)->count());
    }

    public function test_admin_manages_staff_store_bindings_and_sessions_with_audit_logs(): void
    {
        [$owner] = $this->loginAndConsent('13800138521');
        [$staff, $staffToken] = $this->loginAndConsent('13800138522');
        [$admin, $adminToken] = $this->admin('operations_admin', 'store-staff-ops');
        $stores = collect(['店员管理门店 A', '店员管理门店 B'])->map(fn (string $name): Store => Store::query()->create([
            'owner_user_id' => $owner->id,
            'campus_id' => $this->campus->id,
            'name' => $name,
            'contact_phone' => '13800138521',
            'status' => Store::STATUS_ACTIVE,
            'applied_at' => now(),
            'reviewed_at' => now(),
        ]));

        $created = $this->withToken($adminToken)->postJson('/api/v1/admin/store-members', [
            'phone' => '13800138522', 'store_id' => $stores[0]->public_id, 'role' => StoreMember::ROLE_STAFF,
        ])->assertCreated()->assertJsonPath('data.role', StoreMember::ROLE_STAFF)->json('data');
        $this->assertSame($staff->public_id, $created['user_id']);
        $this->withToken($adminToken)->postJson('/api/v1/admin/store-members', [
            'phone' => '13800138522', 'store_id' => $stores[0]->public_id, 'role' => StoreMember::ROLE_STAFF,
        ])->assertUnprocessable();
        $this->withToken($adminToken)->postJson('/api/v1/admin/store-members', [
            'phone' => '13800138521', 'store_id' => $stores[0]->public_id, 'role' => StoreMember::ROLE_STAFF,
        ])->assertUnprocessable();

        $this->withToken($adminToken)->postJson('/api/v1/admin/store-members/bind', [
            'user_id' => $staff->public_id, 'store_id' => $stores[1]->public_id, 'role' => StoreMember::ROLE_CASHIER,
        ])->assertOk()->assertJsonPath('data.role', StoreMember::ROLE_CASHIER);
        $managerToken = $this->withToken($staffToken)->postJson("/api/v1/me/stores/{$stores[1]->public_id}/manager-session")
            ->assertCreated()->json('data.access_token');
        $list = $this->withToken($adminToken)->getJson('/api/v1/admin/store-members?keyword=13800138522')
            ->assertOk()->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.store_count', 2)
            ->assertJsonPath('data.items.0.phone_masked', '138****8522')
            ->json('data.items.0.stores');
        $secondBinding = collect($list)->firstWhere('store_id', $stores[1]->public_id);

        $this->withToken($adminToken)->deleteJson("/api/v1/admin/store-members/bindings/{$secondBinding['member_id']}")
            ->assertOk()->assertJsonPath('data.status', 'disabled');
        $this->withToken($managerToken)->getJson('/api/v1/store-manager/profile')
            ->assertUnauthorized()->assertJsonPath('code', 'STORE_AUTH_REQUIRED');

        $this->withToken($adminToken)->postJson('/api/v1/admin/store-members/bind', [
            'user_id' => $staff->public_id, 'store_id' => $stores[1]->public_id, 'role' => StoreMember::ROLE_FINANCE,
        ])->assertOk()->assertJsonPath('data.role', StoreMember::ROLE_FINANCE);
        $this->withToken($adminToken)->deleteJson("/api/v1/admin/store-members/{$staff->public_id}")
            ->assertOk()->assertJsonPath('data.unbound_count', 2);
        $this->withToken($adminToken)->getJson('/api/v1/admin/store-members?keyword=13800138522')
            ->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->assertSame('active', $staff->fresh()->status);
        $this->assertSame(0, StoreMember::query()->where('user_id', $staff->id)->where('status', 'active')->count());
        foreach (['store.member.create', 'store.member.bind', 'store.member.unbind', 'store.member.delete'] as $action) {
            $this->assertDatabaseHas('operation_logs', ['action' => $action, 'admin_user_id' => $admin->id]);
        }
    }

    public function test_admin_store_products_list_can_be_filtered_by_campus(): void
    {
        $campusB = Campus::query()->create(['code' => 'filter-b', 'name' => '过滤学校 B', 'status' => 'active']);
        [$owner] = $this->loginAndConsent('13800138601');
        [, $operationsToken] = $this->admin('operations_admin', 'store-ops-filter');

        $storeA = Store::query()->create([
            'owner_user_id' => $owner->id, 'campus_id' => $this->campus->id,
            'name' => '过滤门店 A', 'contact_phone' => '13800138601',
            'status' => Store::STATUS_ACTIVE, 'applied_at' => now(), 'reviewed_at' => now(),
        ]);
        $storeB = Store::query()->create([
            'owner_user_id' => $owner->id, 'campus_id' => $campusB->id,
            'name' => '过滤门店 B', 'contact_phone' => '13800138601',
            'status' => Store::STATUS_ACTIVE, 'applied_at' => now(), 'reviewed_at' => now(),
        ]);
        StoreProduct::query()->create(['store_id' => $storeA->id, 'name' => 'A 校商品', 'status' => StoreProduct::STATUS_ON_SALE, 'created_by_user_id' => $owner->id]);
        StoreProduct::query()->create(['store_id' => $storeB->id, 'name' => 'B 校商品', 'status' => StoreProduct::STATUS_ON_SALE, 'created_by_user_id' => $owner->id]);

        $this->withToken($operationsToken)->getJson('/api/v1/admin/store-products?campus_id='.$this->campus->public_id)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.campus.name', $this->campus->name)
            ->assertJsonPath('data.items.0.name', 'A 校商品');

        $this->withToken($operationsToken)->getJson('/api/v1/admin/store-products?campus_id='.$campusB->public_id)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.name', 'B 校商品');

        // 不存在的校区返回空结果
        $this->withToken($operationsToken)->getJson('/api/v1/admin/store-products?campus_id=01INVALIDCAMPUS0000000000')
            ->assertOk()->assertJsonPath('data.pagination.total', 0);
    }

    public function test_admin_store_members_list_can_be_filtered_by_campus_and_store_options_carry_campus(): void
    {
        $campusB = Campus::query()->create(['code' => 'member-b', 'name' => '店员学校 B', 'status' => 'active']);
        [$owner] = $this->loginAndConsent('13800138611');
        [$staff] = $this->loginAndConsent('13800138612');
        [, $adminToken] = $this->admin('operations_admin', 'store-staff-filter');

        $storeA = Store::query()->create([
            'owner_user_id' => $owner->id, 'campus_id' => $this->campus->id,
            'name' => '店员门店 A', 'contact_phone' => '13800138611',
            'status' => Store::STATUS_ACTIVE, 'applied_at' => now(), 'reviewed_at' => now(),
        ]);
        $storeB = Store::query()->create([
            'owner_user_id' => $owner->id, 'campus_id' => $campusB->id,
            'name' => '店员门店 B', 'contact_phone' => '13800138611',
            'status' => Store::STATUS_ACTIVE, 'applied_at' => now(), 'reviewed_at' => now(),
        ]);

        $this->withToken($adminToken)->postJson('/api/v1/admin/store-members', [
            'phone' => '13800138612', 'store_id' => $storeA->public_id, 'role' => StoreMember::ROLE_STAFF,
        ])->assertCreated();

        $this->withToken($adminToken)->getJson('/api/v1/admin/store-members?campus_id='.$this->campus->public_id)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.user_id', $staff->public_id);

        $this->withToken($adminToken)->getJson('/api/v1/admin/store-members?campus_id='.$campusB->public_id)
            ->assertOk()->assertJsonPath('data.pagination.total', 0);

        $options = $this->withToken($adminToken)->getJson('/api/v1/admin/store-members')
            ->assertOk()->json('data.store_options');
        $optionA = collect($options)->firstWhere('id', $storeA->public_id);
        $optionB = collect($options)->firstWhere('id', $storeB->public_id);
        $this->assertSame($this->campus->public_id, $optionA['campus_id']);
        $this->assertSame($this->campus->name, $optionA['campus_name']);
        $this->assertSame($campusB->public_id, $optionB['campus_id']);
    }

    public function test_store_options_and_campus_filters_share_active_campus_semantics(): void
    {
        $campusB = Campus::query()->create(['code' => 'multi-b', 'name' => '多校区学校 B', 'status' => 'active']);
        [$owner] = $this->loginAndConsent('13800138621');
        [, $adminToken] = $this->admin('operations_admin', 'store-multi-filter');

        // 活跃门店超过 50 家时，下拉接口不截断
        $stores = [];
        for ($index = 1; $index <= 55; $index++) {
            $stores[] = Store::query()->create([
                'owner_user_id' => $owner->id, 'campus_id' => $this->campus->id,
                'name' => sprintf('下拉门店 %02d', $index), 'contact_phone' => '13800138621',
                'status' => Store::STATUS_ACTIVE, 'applied_at' => now(), 'reviewed_at' => now(),
            ]);
        }
        $options = $this->withToken($adminToken)->getJson('/api/v1/admin/store-options')
            ->assertOk()->json('data.items');
        $this->assertCount(55, $options);

        // 多校区门店：主校区 A、同时开通 B；按 B 过滤命中，campus_ids 同时含 A/B
        $multi = $stores[0];
        StoreCampus::query()->create(['store_id' => $multi->id, 'campus_id' => $campusB->id, 'status' => StoreCampus::STATUS_ACTIVE]);
        StoreProduct::query()->create(['store_id' => $multi->id, 'name' => '多校区商品', 'status' => StoreProduct::STATUS_ON_SALE, 'created_by_user_id' => $owner->id]);
        [$staff] = $this->loginAndConsent('13800138622');
        $this->withToken($adminToken)->postJson('/api/v1/admin/store-members', [
            'phone' => '13800138622', 'store_id' => $multi->public_id, 'role' => StoreMember::ROLE_STAFF,
        ])->assertCreated();

        $byB = collect($this->withToken($adminToken)->getJson('/api/v1/admin/store-options?campus_id='.$campusB->public_id)
            ->assertOk()->json('data.items'));
        $this->assertCount(1, $byB);
        $multiOption = $byB->first();
        $this->assertSame($multi->public_id, $multiOption['id']);
        $this->assertSame($this->campus->public_id, $multiOption['campus_id']);
        $this->assertEqualsCanonicalizing([$this->campus->public_id, $campusB->public_id], $multiOption['campus_ids']);

        // 商品按 B 过滤命中，展示的学校仍为主校区 A（与筛选语义一致、列含义明确）
        $this->withToken($adminToken)->getJson('/api/v1/admin/store-products?campus_id='.$campusB->public_id)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.campus.name', $this->campus->name);

        // 店员按 B 过滤命中；store_options 的 campus_ids 含 A/B，前端门店下拉联动可匹配
        $members = $this->withToken($adminToken)->getJson('/api/v1/admin/store-members?campus_id='.$campusB->public_id)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->json('data');
        $this->assertSame($staff->public_id, $members['items'][0]['user_id']);
        $memberOptions = $this->withToken($adminToken)->getJson('/api/v1/admin/store-members')->assertOk()->json('data.store_options');
        $multiStoreOption = collect($memberOptions)->firstWhere('id', $multi->public_id);
        $this->assertContains($campusB->public_id, $multiStoreOption['campus_ids']);
        $this->assertContains($this->campus->public_id, $multiStoreOption['campus_ids']);

        // 不存在的校区返回空
        $this->withToken($adminToken)->getJson('/api/v1/admin/store-options?campus_id=01INVALIDCAMPUS0000000000')
            ->assertOk()->assertJsonCount(0, 'data.items');
    }

    private function userRequest(string $token, array $headers = []): static
    {
        return $this->withToken($token)->withHeaders([...$headers, 'X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'store-test-device']);
    }

    private function loginAndConsent(string $phone): array
    {
        $user = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'nickname' => '门店用户'.$phone,
            'phone' => $phone,
            'phone_hash' => app(PhoneVerificationService::class)->phoneHash($phone),
            'phone_verified_at' => now(),
            'campus_id' => $this->campus->id,
            'status' => 'active',
        ]);
        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_fingerprint_hash' => hash('sha256', 'store-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'store-refresh-'.$phone),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);
        $token = app(AccessTokenService::class)->issue($user, $session)['token'];
        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=account')->json('data') as $index => $document) {
            $this->withToken($token)->withHeaders(['Idempotency-Key' => 'store-consent-'.$phone.'-'.$index, 'X-Client-Platform' => 'h5-browser'])->postJson('/api/v1/me/legal-consents', ['legal_document_version_id' => $document['id'], 'action' => 'accept', 'acknowledge_service_restriction' => false])->assertCreated();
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

    public function test_store_manager_saves_logo_and_accepts_mobile_and_landline_phone(): void
    {
        [$owner, $ownerToken] = $this->loginAndConsent('13800138409');
        $storeId = $this->withToken($ownerToken)->postJson('/api/v1/me/stores', [
            'name' => '蓝狐便利店',
            'contact_phone' => '13800138409',
        ])->assertCreated()->json('data.id');

        [, $operationsToken] = $this->admin('operations_admin', 'store-operations');
        $this->withToken($operationsToken)->postJson("/api/v1/admin/stores/{$storeId}/review", ['action' => 'approve'])->assertOk();

        $managerToken = $this->withToken($ownerToken)->postJson("/api/v1/me/stores/{$storeId}/manager-session")
            ->assertCreated()->json('data.access_token');

        $logo = 'https://rwsc.jxgxnxs.cn/api/v1/media/assets/01M9AQXF5JJP0M8KT7R71A3CME';
        $this->withToken($managerToken)->putJson('/api/v1/store-manager/store', [
            'logo_url' => $logo,
            'contact_phone' => '13800138409',
        ])->assertOk();
        $store = Store::query()->where('public_id', $storeId)->firstOrFail();
        $this->assertSame($logo, $store->logo_url);

        $this->withToken($managerToken)->putJson('/api/v1/store-manager/store', [
            'contact_phone' => '0791-88886666',
        ])->assertOk();
        $this->assertSame('0791-88886666', $store->fresh()->contact_phone);
    }
}
