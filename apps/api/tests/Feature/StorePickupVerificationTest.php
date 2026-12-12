<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Account\Models\UserAssetAccount;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreInventory;
use App\Modules\Store\Models\StoreReview;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class StorePickupVerificationTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->campus = Campus::query()->firstOrFail();
    }

    public function test_store_manager_verifies_pickup_code_and_buyer_sees_it(): void
    {
        [, $ownerToken] = $this->loginAndConsent('13800138901');
        $storeId = $this->withToken($ownerToken)->postJson('/api/v1/me/stores', [
            'name' => '自提核销测试店', 'contact_phone' => '13800138900', 'address' => '东区自提点 1 号',
        ])->assertCreated()->json('data.id');
        [, $adminToken] = $this->admin('super_admin', 'pickup-admin');
        $this->withToken($adminToken)->postJson("/api/v1/admin/stores/{$storeId}/review", [
            'action' => 'approve', 'commission_rate_bps' => 800,
        ])->assertOk();
        $this->withToken($adminToken)->putJson("/api/v1/admin/stores/{$storeId}", [
            'support_pickup' => true, 'business_status' => 'open', 'min_order_amount' => 0,
        ])->assertOk();

        $managerToken = $this->withToken($ownerToken)->postJson("/api/v1/me/stores/{$storeId}/manager-session")
            ->assertCreated()->json('data.access_token');
        $skuId = $this->withToken($managerToken)->postJson('/api/v1/store-manager/products', [
            'name' => '自提测试商品', 'status' => 'on_sale',
            'skus' => [['name' => '标准份', 'cash_amount' => 1000, 'fulfillment_type' => 'logistics', 'stock_quantity' => 10]],
        ])->assertCreated()->json('data.skus.0.id');

        [$buyer, $buyerToken] = $this->loginAndConsent('13800138902');
        UserAssetAccount::query()->firstOrCreate(['user_id' => $buyer->id])->update(['wallet_available_cents' => 100000]);
        $request = [
            'capability_version' => 1,
            'items' => [['sku_id' => $skuId, 'quantity' => 1, 'purchase_mode' => 'cash']],
            'group_options' => [[
                'fulfillment_type' => 'logistics', 'store_mode' => 'pickup', 'cash_payment_method' => 'wallet',
            ]],
        ];
        $preview = $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $request)->assertOk()
            ->assertJsonPath('data.payable_cash_amount', 1000);
        $request['preview_token'] = $preview->json('data.preview_token');
        $orderId = $this->userRequest($buyerToken, ['Idempotency-Key' => 'pickup-create-order'])
            ->postJson('/api/v1/orders', $request)->assertCreated()->json('data.orders.0.id');
        $this->userRequest($buyerToken, ['Idempotency-Key' => 'pickup-pay-order'])
            ->postJson("/api/v1/orders/{$orderId}/payments")->assertCreated();

        $detail = $this->withToken($managerToken)->getJson("/api/v1/store-manager/orders/{$orderId}")->assertOk()
            ->assertJsonPath('data.store_fulfillment_mode', 'pickup')
            ->assertJsonPath('data.status', 'pending_fulfillment')
            ->assertJsonPath('data.status_label', '待取餐');
        $pickupCode = (string) $detail->json('data.pickup_code');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $pickupCode);

        $this->withToken($managerToken)->postJson("/api/v1/store-manager/orders/{$orderId}/verify-pickup", [
            'pickup_code' => $pickupCode === '000000' ? '000001' : '000000',
        ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

        $this->withToken($managerToken)->postJson("/api/v1/store-manager/orders/{$orderId}/verify-pickup", [
            'pickup_code' => $pickupCode,
        ])->assertOk()->assertJsonPath('data.status', 'fulfilled')->assertJsonPath('data.status_label', '已取餐')->assertJsonPath('data.pickup_verified_at', fn ($value) => $value !== null);

        // 重复核销保持幂等，不产生重复履约
        $this->withToken($managerToken)->postJson("/api/v1/store-manager/orders/{$orderId}/verify-pickup", [
            'pickup_code' => $pickupCode,
        ])->assertOk()->assertJsonPath('data.status', 'fulfilled');
        $this->assertSame(1, DB::table('fulfillments')
            ->join('orders', 'orders.id', '=', 'fulfillments.order_id')
            ->where('orders.public_id', $orderId)->count());

        $this->userRequest($buyerToken)->getJson("/api/v1/orders/{$orderId}")->assertOk()
            ->assertJsonPath('data.pickup_code', $pickupCode)
            ->assertJsonPath('data.pickup_verified_at', fn ($value) => $value !== null);

        // 店长侧可见本店售后/退款记录
        $order = DB::table('orders')->where('public_id', $orderId)->first();
        $item = DB::table('order_items')->where('order_id', $order->id)->first();
        $refundId = DB::table('refunds')->insertGetId([
            'public_id' => (string) Str::ulid(), 'refund_no' => 'R'.now()->format('YmdHis').'001',
            'order_id' => $order->id, 'user_id' => $order->user_id, 'service_type' => 'refund_only',
            'reason_code' => 'other', 'description' => '临时有事', 'status' => 'submitted',
            'refund_cash_amount' => 1000, 'refund_wallet_amount' => 1000, 'refund_external_amount' => 0,
            'refund_points' => 0, 'idempotency_key_hash' => hash('sha256', 'pickup-refund-'.$orderId),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('refund_items')->insert([
            'refund_id' => $refundId, 'order_item_id' => $item->id, 'quantity' => 1,
            'refund_cash_amount' => 1000, 'refund_points' => 0, 'remaining_refundable_snapshot' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->withToken($managerToken)->getJson('/api/v1/store-manager/refunds')->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.order_no', $order->order_no)
            ->assertJsonPath('data.items.0.store_refund_cash_amount', 1000)
            ->assertJsonPath('data.items.0.store_items.0.product_name', '自提测试商品');
    }

    public function test_store_manager_cancels_unpaid_order_and_releases_reservation(): void
    {
        [, $ownerToken] = $this->loginAndConsent('13800138903');
        $storeId = $this->withToken($ownerToken)->postJson('/api/v1/me/stores', [
            'name' => '取消订单测试店', 'contact_phone' => '13800138904', 'address' => '东区取消点 1 号',
        ])->assertCreated()->json('data.id');
        [, $adminToken] = $this->admin('super_admin', 'pickup-cancel-admin');
        $this->withToken($adminToken)->postJson("/api/v1/admin/stores/{$storeId}/review", [
            'action' => 'approve', 'commission_rate_bps' => 800,
        ])->assertOk();
        $this->withToken($adminToken)->putJson("/api/v1/admin/stores/{$storeId}", [
            'support_pickup' => true, 'business_status' => 'open', 'min_order_amount' => 0,
        ])->assertOk();
        $managerToken = $this->withToken($ownerToken)->postJson("/api/v1/me/stores/{$storeId}/manager-session")
            ->assertCreated()->json('data.access_token');
        $skuId = $this->withToken($managerToken)->postJson('/api/v1/store-manager/products', [
            'name' => '取消测试商品', 'status' => 'on_sale',
            'skus' => [['name' => '标准份', 'cash_amount' => 1000, 'fulfillment_type' => 'logistics', 'stock_quantity' => 10]],
        ])->assertCreated()->json('data.skus.0.id');

        [$buyer, $buyerToken] = $this->loginAndConsent('13800138905');
        UserAssetAccount::query()->firstOrCreate(['user_id' => $buyer->id])->update(['wallet_available_cents' => 100000]);
        $request = [
            'capability_version' => 1,
            'items' => [['sku_id' => $skuId, 'quantity' => 2, 'purchase_mode' => 'cash']],
            'group_options' => [[
                'fulfillment_type' => 'logistics', 'store_mode' => 'pickup', 'cash_payment_method' => 'wallet',
            ]],
        ];
        $preview = $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $request)->assertOk();
        $request['preview_token'] = $preview->json('data.preview_token');
        $orderId = $this->userRequest($buyerToken, ['Idempotency-Key' => 'pickup-cancel-order'])
            ->postJson('/api/v1/orders', $request)->assertCreated()->json('data.orders.0.id');
        $this->assertSame(2, (int) StoreInventory::query()->value('reserved_quantity'));

        $this->withToken($managerToken)->postJson("/api/v1/store-manager/orders/{$orderId}/cancel", [
            'reason' => '买家电话要求取消',
        ])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame(0, (int) StoreInventory::query()->value('reserved_quantity'));
        // 已取消订单不可重复取消
        $this->withToken($managerToken)->postJson("/api/v1/store-manager/orders/{$orderId}/cancel")
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_checkout_enforces_store_business_hours_delivery_scope_and_radius(): void
    {
        [, $ownerToken] = $this->loginAndConsent('13800138906');
        $storeId = $this->withToken($ownerToken)->postJson('/api/v1/me/stores', [
            'name' => '营业校验测试店', 'contact_phone' => '13800138907', 'address' => '东区营业点 1 号',
        ])->assertCreated()->json('data.id');
        [, $adminToken] = $this->admin('super_admin', 'pickup-hours-admin');
        $this->withToken($adminToken)->postJson("/api/v1/admin/stores/{$storeId}/review", [
            'action' => 'approve', 'commission_rate_bps' => 800,
        ])->assertOk();
        $this->withToken($adminToken)->putJson("/api/v1/admin/stores/{$storeId}", [
            'support_delivery' => true, 'support_pickup' => true, 'business_status' => 'open',
            'min_order_amount' => 0, 'shipping_fee_amount' => 0, 'business_hours' => '00:00-23:59',
        ])->assertOk();
        $managerToken = $this->withToken($ownerToken)->postJson("/api/v1/me/stores/{$storeId}/manager-session")
            ->assertCreated()->json('data.access_token');
        $skuId = $this->withToken($managerToken)->postJson('/api/v1/store-manager/products', [
            'name' => '营业校验商品', 'status' => 'on_sale',
            'skus' => [['name' => '标准份', 'cash_amount' => 1000, 'fulfillment_type' => 'logistics', 'stock_quantity' => 20]],
        ])->assertCreated()->json('data.skus.0.id');

        [$buyer, $buyerToken] = $this->loginAndConsent('13800138908');
        UserAssetAccount::query()->firstOrCreate(['user_id' => $buyer->id])->update(['wallet_available_cents' => 100000]);
        $base = [
            'capability_version' => 1,
            'items' => [['sku_id' => $skuId, 'quantity' => 1, 'purchase_mode' => 'cash']],
            'group_options' => [['fulfillment_type' => 'logistics', 'store_mode' => 'pickup', 'cash_payment_method' => 'wallet']],
        ];
        $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $base)->assertOk();

        $this->withToken($adminToken)->putJson("/api/v1/admin/stores/{$storeId}", ['business_status' => 'resting'])->assertOk();
        $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $base)
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

        $this->withToken($adminToken)->putJson("/api/v1/admin/stores/{$storeId}", [
            'business_status' => 'open',
            'business_hours' => now()->addHours(2)->format('H:i').'-'.now()->addHours(3)->format('H:i'),
        ])->assertOk();
        $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $base)
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

        $this->withToken($adminToken)->putJson("/api/v1/admin/stores/{$storeId}", ['business_hours' => '00:00-23:59'])->assertOk();

        // 门店不支持配送时，只能自提
        $this->withToken($adminToken)->putJson("/api/v1/admin/stores/{$storeId}", ['support_delivery' => false])->assertOk();
        $address = $this->userRequest($buyerToken, ['Idempotency-Key' => 'pickup-hours-address'])
            ->postJson('/api/v1/addresses', [
                'recipient_name' => '营业测试', 'phone' => '13800138908',
                'province' => '北京市', 'city' => '北京市', 'district' => '海淀区', 'detail' => '校区 1 栋',
                'latitude' => 39.9000000, 'longitude' => 116.4000000,
            ])->assertCreated()->json('data.id');
        $delivery = $base;
        $delivery['group_options'] = [[
            'fulfillment_type' => 'logistics', 'store_mode' => 'delivery', 'address_id' => $address,
            'cash_payment_method' => 'wallet',
        ]];
        $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $delivery)
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

        // 开启配送后，收货地址超出配送半径仍会被拦截
        $this->withToken($adminToken)->putJson("/api/v1/admin/stores/{$storeId}", [
            'support_delivery' => true, 'delivery_radius_meters' => 100,
            'latitude' => 39.9100000, 'longitude' => 116.4000000,
        ])->assertOk();
        $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $delivery)
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

        // 门店坐标与收货地址一致时通过半径校验
        $this->withToken($adminToken)->putJson("/api/v1/admin/stores/{$storeId}", [
            'latitude' => 39.9000000, 'longitude' => 116.4000000,
        ])->assertOk();
        $this->userRequest($buyerToken)->postJson('/api/v1/checkout/preview', $delivery)->assertOk();
    }

    public function test_store_manager_reviews_activities_printers_home_sections_and_member_roles(): void
    {
        [$owner, $ownerToken] = $this->loginAndConsent('13800138910');
        $storeId = $this->withToken($ownerToken)->postJson('/api/v1/me/stores', [
            'name' => '综合运营测试店', 'contact_phone' => '13800138911', 'address' => '东区运营点 1 号',
        ])->assertCreated()->json('data.id');
        [, $adminToken] = $this->admin('super_admin', 'pickup-ops-admin');
        $this->withToken($adminToken)->postJson("/api/v1/admin/stores/{$storeId}/review", [
            'action' => 'approve', 'commission_rate_bps' => 800,
        ])->assertOk();
        $managerToken = $this->withToken($ownerToken)->postJson("/api/v1/me/stores/{$storeId}/manager-session")
            ->assertCreated()->json('data.access_token');
        $storeDbId = (int) Store::query()->where('public_id', $storeId)->value('id');

        // 店长评价回复
        $buyer = User::query()->create([
            'public_id' => (string) Str::ulid(), 'nickname' => '评价用户', 'phone' => '13800138912',
            'phone_hash' => hash('sha256', '13800138912'), 'phone_verified_at' => now(),
            'campus_id' => $this->campus->id, 'status' => 'active',
        ]);
        $previewId = DB::table('checkout_previews')->insertGetId([
            'public_id' => (string) Str::ulid(), 'user_id' => $buyer->id,
            'token_hash' => hash('sha256', 'preview-'.Str::ulid()), 'request_hash' => hash('sha256', 'request-'.Str::ulid()),
            'request_snapshot' => json_encode([]), 'pricing_snapshot' => json_encode([]),
            'expires_at' => now()->addMinutes(5), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $batchId = DB::table('order_batches')->insertGetId([
            'public_id' => (string) Str::ulid(), 'batch_no' => 'B'.now()->format('YmdHis').'901',
            'user_id' => $buyer->id, 'client_platform' => 'h5-browser', 'capability_version' => 1,
            'status' => 'active', 'idempotency_key_hash' => hash('sha256', 'batch-'.Str::ulid()),
            'checkout_preview_id' => $previewId, 'items_cash_amount' => 1000, 'items_points' => 0,
            'cash_discount_amount' => 0, 'points_discount' => 0, 'shipping_amount' => 0,
            'payable_cash_amount' => 1000, 'payable_points' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $orderId = DB::table('orders')->insertGetId([
            'public_id' => (string) Str::ulid(), 'order_no' => 'O'.now()->format('YmdHis').'901',
            'order_batch_id' => $batchId,
            'user_id' => $buyer->id, 'fulfillment_type' => 'logistics', 'status' => 'completed',
            'cash_payment_method' => 'none', 'items_cash_amount' => 1000, 'items_points' => 0,
            'cash_discount_amount' => 0, 'points_discount' => 0, 'shipping_amount' => 0,
            'payable_cash_amount' => 1000, 'payable_points' => 0, 'paid_at' => now(), 'completed_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $reviewId = DB::table('store_reviews')->insertGetId([
            'public_id' => (string) Str::ulid(), 'store_id' => $storeDbId, 'order_id' => $orderId,
            'user_id' => $buyer->id, 'rating' => 5, 'content' => '味道不错', 'is_anonymous' => false,
            'status' => 'visible', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $review = StoreReview::query()->findOrFail($reviewId);
        $this->withToken($managerToken)->getJson('/api/v1/store-manager/reviews')->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.content', '味道不错');
        $this->withToken($managerToken)->postJson("/api/v1/store-manager/reviews/{$review->public_id}/reply", [
            'content' => '感谢支持，欢迎再来',
        ])->assertOk()->assertJsonPath('data.reply_content', '感谢支持，欢迎再来');

        // 门店营销活动
        $this->withToken($managerToken)->postJson('/api/v1/store-manager/activities', [
            'type' => 'full_reduction', 'title' => '满 30 减 5', 'threshold_amount' => 3000, 'discount_amount' => 500,
        ])->assertCreated()->assertJsonPath('data.title', '满 30 减 5');
        $this->withToken($managerToken)->getJson('/api/v1/store-manager/activities')->assertOk()
            ->assertJsonCount(1, 'data.items');

        // 小票机自助配置
        $this->withToken($managerToken)->postJson('/api/v1/store-manager/printers', [
            'name' => '前台小票机', 'vendor' => 'feie', 'sn' => 'FEIE-TEST-0001', 'is_default' => true,
        ])->assertCreated()->assertJsonPath('data.vendor_label', '飞鹅');
        $this->withToken($managerToken)->getJson('/api/v1/store-manager/printers')->assertOk()
            ->assertJsonCount(1, 'data.items');

        // 主页装修：店长保存后买家门店页可见
        $this->withToken($managerToken)->putJson('/api/v1/store-manager/home-sections', [
            'sections' => [
                ['type' => 'banner', 'title' => '开学季', 'image_url' => 'https://example.com/banner.png', 'enabled' => true],
                ['type' => 'notice', 'title' => '全场满 30 减 5', 'enabled' => true],
            ],
        ])->assertOk()->assertJsonCount(2, 'data.sections');
        $this->userRequest($ownerToken)->getJson("/api/v1/stores/{$storeId}")->assertOk()
            ->assertJsonPath('data.home_sections.0.type', 'banner')
            ->assertJsonPath('data.home_sections.1.title', '全场满 30 减 5');

        // 细粒度成员角色
        $this->loginAndConsent('13800138913');
        $this->withToken($managerToken)->postJson('/api/v1/store-manager/members', [
            'phone' => '13800138913', 'role' => 'finance',
        ])->assertCreated()->assertJsonPath('data.role_label', '财务');
    }

    public function test_store_manager_lists_failed_print_jobs_and_retries_them(): void
    {
        [, $ownerToken] = $this->loginAndConsent('13800138931');
        $storeId = $this->withToken($ownerToken)->postJson('/api/v1/me/stores', [
            'name' => '打印记录测试店', 'contact_phone' => '13800138930', 'address' => '东区打印点 1 号',
        ])->assertCreated()->json('data.id');
        [, $adminToken] = $this->admin('super_admin', 'print-job-admin');
        $this->withToken($adminToken)->postJson("/api/v1/admin/stores/{$storeId}/review", [
            'action' => 'approve', 'commission_rate_bps' => 800,
        ])->assertOk();
        $managerToken = $this->withToken($ownerToken)->postJson("/api/v1/me/stores/{$storeId}/manager-session")
            ->assertCreated()->json('data.access_token');
        $printerId = $this->withToken($managerToken)->postJson('/api/v1/store-manager/printers', [
            'name' => '打印记录小票机', 'vendor' => 'feie', 'sn' => 'FEIE-JOB-0001',
            'username' => 'print-job-user', 'secret' => 'print-job-ukey', 'is_default' => true,
        ])->assertCreated()->json('data.id');

        $store = DB::table('stores')->where('public_id', $storeId)->first();
        $printer = DB::table('store_printers')->where('public_id', $printerId)->first();
        $jobId = (string) Str::ulid();
        DB::table('store_printer_print_jobs')->insert([
            'public_id' => $jobId, 'store_id' => $store->id, 'printer_id' => $printer->id,
            'campus_id' => $store->campus_id, 'order_id' => null,
            'business_type' => 'store_order', 'business_id' => (string) Str::ulid(),
            'source' => 'auto', 'dedupe_key' => null, 'content' => '打印记录测试小票',
            'status' => 'failed', 'attempts' => 1, 'error_message' => '打印机离线',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // 移动端可查看失败记录与失败原因
        $this->withToken($managerToken)->getJson('/api/v1/store-manager/print-jobs?status=failed')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $jobId)
            ->assertJsonPath('data.items.0.status', 'failed')
            ->assertJsonPath('data.items.0.error_message', '打印机离线');

        // 重试复用原记录，成功后 attempts 递增
        Http::fake([
            'https://api.feieyun.cn/Api/Open/' => Http::response(['ret' => 0, 'msg' => 'ok', 'data' => 'ok']),
        ]);
        $this->withToken($managerToken)->postJson("/api/v1/store-manager/print-jobs/{$jobId}/retry")
            ->assertOk()
            ->assertJsonPath('data.id', $jobId)
            ->assertJsonPath('data.status', 'printed')
            ->assertJsonPath('data.attempts', 2);

        // 已打印记录再次操作是重打，生成一条新记录
        $reprintId = $this->withToken($managerToken)->postJson("/api/v1/store-manager/print-jobs/{$jobId}/retry")
            ->assertOk()
            ->assertJsonPath('data.status', 'printed')
            ->json('data.id');
        $this->assertNotSame($jobId, $reprintId);
        $this->assertSame(2, DB::table('store_printer_print_jobs')->where('store_id', $store->id)->count());

        // 其他门店的记录不可操作
        $this->withToken($managerToken)->postJson('/api/v1/store-manager/print-jobs/01J0000000000000000000000/retry')
            ->assertNotFound();
    }

    private function userRequest(string $token, array $headers = []): static
    {
        return $this->withToken($token)->withHeaders([...$headers, 'X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'pickup-device']);
    }

    private function loginAndConsent(string $phone): array
    {
        $user = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'nickname' => '自提用户'.$phone,
            'phone' => $phone,
            'phone_hash' => app(PhoneVerificationService::class)->phoneHash($phone),
            'phone_verified_at' => now(),
            'campus_id' => $this->campus->id,
            'status' => 'active',
        ]);
        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_fingerprint_hash' => hash('sha256', 'pickup-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'pickup-refresh-'.$phone),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);
        $token = app(AccessTokenService::class)->issue($user, $session)['token'];
        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=account')->json('data') as $index => $document) {
            $this->withToken($token)->withHeaders(['Idempotency-Key' => 'pickup-consent-'.$phone.'-'.$index, 'X-Client-Platform' => 'h5-browser'])->postJson('/api/v1/me/legal-consents', ['legal_document_version_id' => $document['id'], 'action' => 'accept', 'acknowledge_service_restriction' => false])->assertCreated();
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
