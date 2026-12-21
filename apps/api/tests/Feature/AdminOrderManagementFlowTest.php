<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Account\Models\UserAssetAccount;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Permission;
use App\Modules\Admin\Models\Role;
use App\Modules\Audit\Models\OperationLog;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Fulfillment\Models\Fulfillment;
use App\Modules\Order\Http\Controllers\AdminOrderController;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Payment\Models\Payment;
use App\Modules\Product\Models\Product;
use App\Modules\Product\Models\ProductSku;
use App\Modules\Yunlaba\Models\YunlabaDelivery;
use Database\Seeders\AfterSaleReasonSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminOrderManagementFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['api', 'auth.admin', 'admin.permission:fulfillment.manage|after_sale.review|finance.manage'])
            ->get('/api/v1/test-admin/orders', [AdminOrderController::class, 'index']);
        Route::middleware(['api', 'auth.admin', 'admin.permission:fulfillment.manage|after_sale.review|finance.manage'])
            ->get('/api/v1/test-admin/orders/{order}', [AdminOrderController::class, 'show']);
        Route::middleware(['api', 'auth.admin', 'admin.permission:fulfillment.manage|after_sale.review'])
            ->post('/api/v1/test-admin/orders/{order}/cancel', [AdminOrderController::class, 'cancel']);
    }

    public function test_finance_only_requires_exact_order_number_and_cannot_read_private_fields_or_cancel(): void
    {
        $this->seed(RbacSeeder::class);
        $role = Role::query()->create(['code' => 'finance_only', 'name' => '纯财务', 'scope' => 'global']);
        $role->permissions()->attach(Permission::query()->where('code', 'finance.manage')->firstOrFail()->id);
        [$admin, $token] = $this->admin('exact-only', 'finance_only');
        [$order] = $this->order($admin, $this->customer('13800139009'), 'LOOKUP-001', 'pending_fulfillment', 1, 0);
        $base = '/api/v1/admin/orders';
        $this->withToken($token)->getJson($base)->assertUnprocessable();
        $this->withToken($token)->getJson($base.'?search=LOOKUP')->assertUnprocessable();
        $this->withToken($token)->getJson($base.'?order_no=LOOKUP%25')->assertNotFound();
        $this->withToken($token)->getJson($base.'?order_no=LOOKUP-001')->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.order_no', 'LOOKUP-001')
            ->assertJsonMissingPath('data.items.0.user')->assertJsonMissingPath('data.items.0.address_snapshot')
            ->assertJsonMissingPath('data.items.0.id')->assertJsonMissingPath('data.summary');
        $this->withToken($token)->getJson($base.'/'.$order->public_id)->assertForbidden();
        $this->withToken($token)->postJson($base.'/'.$order->public_id.'/cancel', ['reason' => '无权限测试'])->assertForbidden();
        $campus = Campus::query()->create(['name' => '隔离校区', 'code' => 'exact-other', 'status' => 'active']);
        $this->withToken($token)->withHeader('X-Campus-Id', $campus->public_id)
            ->getJson($base.'?order_no=LOOKUP-001')->assertNotFound();
    }

    public function test_authorized_admin_can_filter_search_and_paginate_orders(): void
    {
        $this->seed(RbacSeeder::class);
        [$warehouse, $warehouseToken] = $this->admin('warehouse-reader', 'warehouse');
        [, $platformToken] = $this->admin('platform-reader', 'platform_admin');
        $user = $this->customer('13800139001');

        foreach (range(1, 12) as $index) {
            $this->order(
                $warehouse,
                $user,
                'ADMIN-ORDER-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
                $index <= 7 ? 'pending_fulfillment' : 'completed',
            );
        }

        $this->withToken($platformToken)->getJson('/api/v1/test-admin/orders')
            ->assertForbidden()
            ->assertJsonPath('code', 'ADMIN_PERMISSION_DENIED');

        $page = $this->withToken($warehouseToken)->getJson('/api/v1/test-admin/orders?page=1&page_size=10')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 12)
            ->assertJsonPath('data.pagination.last_page', 2)
            ->assertJsonPath('data.summary.pending_fulfillment', 7)
            ->assertJsonCount(10, 'data.items');

        $page->assertJsonStructure(['data' => ['items' => [[
            'id', 'order_no', 'status', 'fulfillment_type', 'cash_payment_method',
            'payable_cash_amount', 'payable_points', 'paid_wallet_amount', 'paid_external_amount',
            'paid_points', 'refunded_wallet_amount', 'refunded_external_amount', 'refunded_points',
            'shipping_amount', 'user' => ['id', 'nickname', 'phone_masked'],
            'items', 'fulfillments', 'created_at', 'paid_at', 'fulfill_by',
        ]], 'pagination', 'summary']]);
        $this->assertSame('138****9001', $page->json('data.items.0.user.phone_masked'));

        $this->withToken($warehouseToken)
            ->getJson('/api/v1/test-admin/orders?status=completed&page_size=10')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 5)
            ->assertJsonPath('data.summary.status_counts.completed', 5);

        $this->withToken($warehouseToken)
            ->getJson('/api/v1/test-admin/orders?search=ADMIN-ORDER-03&page_size=10')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.order_no', 'ADMIN-ORDER-03');

        $this->withToken($warehouseToken)
            ->getJson('/api/v1/test-admin/orders?search=13800139001&page_size=10')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 12);
    }

    public function test_store_delivery_tabs_counts_and_latest_delivery_summary_are_consistent(): void
    {
        $this->seed(RbacSeeder::class);
        [$admin, $token] = $this->admin('warehouse-delivery-tabs', 'warehouse');
        $user = $this->customer('13800139003');
        [$withoutDelivery] = $this->order($admin, $user, 'DELIVERY-FILTER-01', 'pending_fulfillment');
        $withoutDelivery->forceFill(['store_fulfillment_mode' => 'delivery'])->save();
        [$deliveryOrder] = $this->order($admin, $user, 'STORE-DELIVERY-02', 'fulfilled');
        $deliveryOrder->forceFill(['store_fulfillment_mode' => 'delivery'])->save();
        [$afterSale] = $this->order($admin, $user, 'STORE-DELIVERY-03', 'partially_refunded');
        $afterSale->forceFill(['store_fulfillment_mode' => 'delivery'])->save();
        $this->order($admin, $user, 'NORMAL-COMPLETED-04', 'completed');
        YunlabaDelivery::query()->create([
            'order_id' => $deliveryOrder->id,
            'external_order_no' => $deliveryOrder->order_no,
            'status' => YunlabaDelivery::STATUS_ACCEPTED,
            'rider_name' => '旧骑手',
            'last_event_at' => now()->subMinutes(10),
        ]);
        $latest = YunlabaDelivery::query()->create([
            'order_id' => $deliveryOrder->id,
            'external_order_no' => $deliveryOrder->order_no,
            'status' => YunlabaDelivery::STATUS_DELIVERING,
            'rider_name' => '配送骑手',
            'rider_phone' => '13800138000',
            'last_event_at' => now(),
        ]);

        $response = $this->withToken($token)->getJson('/api/v1/test-admin/orders?tab=store_delivery&page_size=10')
            ->assertOk()
            ->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.summary.total', 4)
            ->assertJsonPath('data.summary.tab_counts.all', 4)
            ->assertJsonPath('data.summary.tab_counts.pending_fulfillment', 1)
            ->assertJsonPath('data.summary.tab_counts.shipped', 1)
            ->assertJsonPath('data.summary.tab_counts.after_sale', 1)
            ->assertJsonPath('data.summary.tab_counts.completed', 1)
            ->assertJsonPath('data.summary.tab_counts.store_delivery', 3);
        $row = collect($response->json('data.items'))->firstWhere('id', $deliveryOrder->public_id);
        $this->assertSame($latest->public_id, $row['delivery']['id']);
        $this->assertSame('delivering', $row['delivery']['status']);
        $this->assertSame('配送中', $row['delivery']['status_label']);
        $this->assertSame('配送骑手', $row['delivery']['rider_name']);
        $missing = collect($response->json('data.items'))->firstWhere('id', $withoutDelivery->public_id);
        $this->assertNull($missing['delivery']);

        $this->withToken($token)->getJson('/api/v1/test-admin/orders?tab=shipped&page_size=10')
            ->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.summary.tab_counts.store_delivery', 3);
        $this->withToken($token)->getJson('/api/v1/test-admin/orders?tab=store_delivery&search=DELIVERY-FILTER&page_size=10')
            ->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.summary.tab_counts.all', 1)
            ->assertJsonPath('data.summary.tab_counts.store_delivery', 1);
        $this->withToken($token)->getJson('/api/v1/test-admin/orders/'.$deliveryOrder->public_id)
            ->assertOk()->assertJsonPath('data.status', 'fulfilled')->assertJsonPath('data.delivery.id', $latest->public_id)
            ->assertJsonPath('data.delivery.status', 'delivering');
    }

    public function test_detail_includes_fulfillment_counts_timeline_and_permission_aware_address(): void
    {
        $this->seed(RbacSeeder::class);
        [$warehouse, $warehouseToken] = $this->admin('warehouse-detail', 'warehouse');
        [, $financeToken] = $this->admin('finance-detail', 'finance');
        $user = $this->customer('13800139002');
        [$order, $item] = $this->order($warehouse, $user, 'ADMIN-DETAIL-01', 'pending_fulfillment', 3, 1);

        $fulfillment = Fulfillment::query()->create([
            'fulfillment_no' => 'FULFILLMENT-DETAIL-01',
            'order_id' => $order->id,
            'method' => 'logistics',
            'status' => 'shipped',
            'carrier_code' => 'SF',
            'carrier_name' => '顺丰速运',
            'tracking_no' => 'SF123456789',
            'idempotency_key_hash' => hash('sha256', 'admin-detail-fulfillment'),
            'created_by_admin_id' => $warehouse->id,
            'fulfilled_at' => now(),
        ]);
        DB::table('fulfillment_items')->insert([
            'fulfillment_id' => $fulfillment->id,
            'order_item_id' => $item->id,
            'quantity' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouseDetail = $this->withToken($warehouseToken)
            ->getJson('/api/v1/test-admin/orders/'.$order->public_id)
            ->assertOk()
            ->assertJsonPath('data.items.0.fulfilled_quantity', 1)
            ->assertJsonPath('data.items.0.refunded_quantity', 1)
            ->assertJsonPath('data.items.0.remaining_fulfillment_quantity', 1)
            ->assertJsonPath('data.fulfillments.0.items.0.order_item_id', $item->public_id)
            ->assertJsonPath('data.address_snapshot.phone', '13800139002')
            ->assertJsonPath('data.status_changes.0.to_status', 'pending_fulfillment');
        $warehouseDetail->assertJsonStructure(['data' => ['address_snapshot', 'status_changes', 'after_sale_summary']]);

        $this->withToken($financeToken)
            ->getJson('/api/v1/test-admin/orders/'.$order->public_id)
            ->assertOk()
            ->assertJsonPath('data.address_snapshot.phone', '138****9002')
            ->assertJsonPath('data.address_snapshot.recipient_name', '张*');
    }

    public function test_admin_can_cancel_pending_payment_order(): void
    {
        $this->seed(RbacSeeder::class);
        [$warehouse, $warehouseToken] = $this->admin('warehouse-cancel-unpaid', 'warehouse');
        [, $platformToken] = $this->admin('platform-cancel-unpaid', 'platform_admin');
        $user = $this->customer('13800139011');
        [$order] = $this->order($warehouse, $user, 'ADMIN-CANCEL-UNPAID', 'pending_payment');
        // 取消前存在在途支付单时，取消后必须一并关闭，避免旧调起参数继续付款。
        $payment = Payment::query()->create([
            'payment_no' => 'P-CANCEL-UNPAID',
            'order_id' => $order->id,
            'user_id' => $user->id,
            'channel' => 'wechat',
            'scene' => 'wechat-mini',
            'cash_amount' => (int) $order->payable_cash_amount,
            'status' => 'pending',
            'idempotency_key_hash' => hash('sha256', 'admin-cancel-unpaid-payment'),
            'expires_at' => now()->addMinutes(15),
        ]);

        $this->withToken($platformToken)
            ->postJson('/api/v1/test-admin/orders/'.$order->public_id.'/cancel', ['reason' => '无权限取消'])
            ->assertForbidden()
            ->assertJsonPath('code', 'ADMIN_PERMISSION_DENIED');

        $this->withToken($warehouseToken)
            ->postJson('/api/v1/test-admin/orders/'.$order->public_id.'/cancel', ['reason' => '测试取消未支付订单'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'closed']);
        $this->assertDatabaseHas('order_status_changes', [
            'order_id' => $order->id,
            'to_status' => 'cancelled',
            'event' => 'admin_cancelled',
            'reason' => '测试取消未支付订单',
        ]);
        $log = OperationLog::query()
            ->where('action', 'order.cancel')
            ->where('subject_type', 'order')
            ->where('subject_id', $order->public_id)
            ->firstOrFail();
        $this->assertSame($warehouse->id, (int) $log->admin_user_id);
        $this->assertSame('测试取消未支付订单', $log->reason);
        $this->assertSame('pending_payment', $log->before_value['status']);
        $this->assertSame('cancelled', $log->after_value['status']);
    }

    public function test_admin_cancel_pending_fulfillment_order_refunds_in_full(): void
    {
        $this->seed(RbacSeeder::class);
        $this->seed(AfterSaleReasonSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
        [$warehouse, $warehouseToken] = $this->admin('warehouse-cancel-paid', 'warehouse');
        $user = $this->customer('13800139012');
        [$order] = $this->order($warehouse, $user, 'ADMIN-CANCEL-PAID', 'pending_fulfillment');
        $order->update([
            'cash_payment_method' => 'wallet',
            'paid_wallet_amount' => 1100,
            'paid_external_amount' => 0,
        ]);

        $this->withToken($warehouseToken)
            ->postJson('/api/v1/test-admin/orders/'.$order->public_id.'/cancel', ['reason' => '测试取消待发货订单'])
            ->assertOk()
            ->assertJsonPath('data.status', 'refunded');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'refunded']);
        $this->assertDatabaseHas('refunds', [
            'order_id' => $order->id,
            'status' => 'succeeded',
            'service_type' => 'refund_only',
            'refund_wallet_amount' => 1100,
            'refund_external_amount' => 0,
            'refund_points' => 100,
        ]);
        $account = UserAssetAccount::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame(1100, (int) $account->wallet_available_cents);
        $this->assertSame(100, (int) $account->points_available);

        $log = OperationLog::query()
            ->where('action', 'order.cancel')
            ->where('subject_type', 'order')
            ->where('subject_id', $order->public_id)
            ->firstOrFail();
        $this->assertSame('测试取消待发货订单', $log->reason);
        $this->assertSame('pending_fulfillment', $log->before_value['status']);
        $this->assertSame('refunded', $log->after_value['status']);
        $this->assertSame(1100, $log->after_value['refunded_wallet_amount']);
    }

    /** @return array{AdminUser, string} */
    private function admin(string $account, string $roleCode): array
    {
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => $account,
            'password' => 'AdminPassword12345!',
        ]);
        $admin->roles()->attach(Role::query()->where('code', $roleCode)->value('id'));
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account,
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');

        return [$admin, $token];
    }

    private function customer(string $phone): User
    {
        return User::factory()->create([
            'nickname' => '订单用户',
            'phone' => $phone,
            'phone_hash' => app(PhoneVerificationService::class)->phoneHash($phone),
        ]);
    }

    /** @return array{Order, OrderItem} */
    private function order(
        AdminUser $admin,
        User $user,
        string $orderNo,
        string $status,
        int $quantity = 1,
        int $refundedQuantity = 0,
    ): array {
        $checkoutPreviewId = DB::table('checkout_previews')->insertGetId([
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
            'checkout_preview_id' => $checkoutPreviewId,
            'items_cash_amount' => 1000,
            'items_points' => 100,
            'cash_discount_amount' => 0,
            'points_discount' => 0,
            'shipping_amount' => 100,
            'payable_cash_amount' => 1100,
            'payable_points' => 100,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $product = Product::query()->create([
            'name' => '后台订单测试商品',
            'description' => '订单详情只读展示测试。',
            'status' => 'published',
            'idempotency_key_hash' => hash('sha256', $orderNo.'-product'),
            'created_by_admin_id' => $admin->id,
        ]);
        $sku = ProductSku::query()->create([
            'product_id' => $product->id,
            'sku_code' => 'SKU-'.$orderNo,
            'name' => '白色 450ml',
            'specs' => ['颜色' => '白色', '容量' => '450ml'],
            'fulfillment_type' => 'logistics',
        ]);
        $order = Order::query()->create([
            'order_no' => $orderNo,
            'order_batch_id' => $batchId,
            'user_id' => $user->id,
            'fulfillment_type' => 'logistics',
            'status' => $status,
            'cash_payment_method' => 'wechat',
            'address_snapshot' => [
                'recipient_name' => '张三',
                'phone' => $user->phone,
                'province' => '湖北省',
                'city' => '武汉市',
                'district' => '洪山区',
                'detail' => '示例路 1 号',
                'postal_code' => '430000',
            ],
            'items_cash_amount' => 1000,
            'items_points' => 100,
            'cash_discount_amount' => 0,
            'points_discount' => 0,
            'shipping_amount' => 100,
            'payable_cash_amount' => 1100,
            'payable_points' => 100,
            'paid_wallet_amount' => 0,
            'paid_external_amount' => 1100,
            'paid_points' => 100,
            'paid_at' => now(),
            'fulfill_by' => now()->addDay(),
        ]);
        $item = OrderItem::query()->create([
            'order_id' => $order->id,
            'product_sku_id' => $sku->id,
            'product_public_id' => $product->public_id,
            'sku_public_id' => $sku->public_id,
            'product_name' => $product->name,
            'sku_name' => $sku->name,
            'specs_snapshot' => $sku->specs,
            'purchase_mode' => 'cash_points',
            'fulfillment_type' => 'logistics',
            'quantity' => $quantity,
            'unit_cash_amount' => 1000,
            'unit_points' => 100,
            'cash_subtotal' => 1000,
            'points_subtotal' => 100,
            'paid_cash_amount' => 1100,
            'paid_points' => 100,
            'refunded_quantity' => $refundedQuantity,
            'purchase_limit_snapshot' => [],
        ]);
        DB::table('order_status_changes')->insert([
            'order_id' => $order->id,
            'from_status' => null,
            'to_status' => $status,
            'event' => 'created',
            'reason' => '测试订单创建。',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$order, $item];
    }
}
