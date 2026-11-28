<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Account\Models\UserAssetAccount;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Assets\Services\AssetLedgerService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Distribution\Models\DistributionAttribution;
use App\Modules\Distribution\Models\DistributionCommission;
use App\Modules\Distribution\Models\DistributionCommissionReversal;
use App\Modules\Distribution\Services\DistributionAttributionService;
use App\Modules\Distribution\Services\DistributionCommissionService;
use App\Modules\Distribution\Services\DistributionTokenService;
use App\Modules\Growth\Models\Referral;
use App\Modules\Operations\Models\FeatureFlag;
use App\Modules\Operations\Services\ModuleGateService;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Product\Models\Product;
use App\Modules\Product\Models\ProductCategory;
use App\Modules\Product\Models\ProductSku;
use App\Modules\Refund\Models\Refund;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreProduct;
use App\Modules\Store\Models\StoreProductSku;
use App\Modules\Store\Models\StoreSettlementItem;
use App\Modules\Store\Services\StoreSettlementService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DistributionFlowTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    private Campus $campus;

    protected function setUp(): void
    {
        parent::setUp();
        // 让测试内 forgetCampus() 能清到归因服务注入的同一个 ModuleGateService 实例的请求级 memo。
        $this->app->singleton(ModuleGateService::class);
        $this->seed(DatabaseSeeder::class);
        $this->campus = Campus::query()->firstOrFail();
        $this->admin = AdminUser::query()->create([
            'account' => 'distribution-fixture-admin',
            'display_name' => '分销测试管理员',
            'password' => 'AdminPassword12345!',
        ]);
        FeatureFlag::query()->where('code', 'module_distribution')->update([
            'mode' => 'enabled', 'rollout_percentage' => 100,
        ]);
    }

    public function test_signed_share_tokens_reject_tampering_and_expiry(): void
    {
        $service = app(DistributionTokenService::class);
        $issued = $service->issue(123, 'store', 456, 789);
        $decoded = $service->decode($issued['token']);

        $this->assertSame(123, $decoded['sharer_user_id']);
        $this->assertSame('store', $decoded['product_type']);
        $this->assertSame(456, $decoded['product_id']);
        $this->assertSame(789, $decoded['campus_id']);
        $this->assertSame($issued['expires_at'], $decoded['expires_at']);
        $this->assertSame(hash('sha256', $issued['token']), $service->hash($issued['token']));

        $tampered = substr($issued['token'], 0, -1).(str_ends_with($issued['token'], 'A') ? 'B' : 'A');
        $this->assertInvalidToken($service, $tampered);
        $this->travel(8)->days();
        $this->assertInvalidToken($service, $issued['token']);
    }

    public function test_attribution_is_last_valid_share_and_snapshot_suppresses_self_purchase(): void
    {
        $buyer = $this->user('buyer');
        $firstSharer = $this->user('first-sharer');
        $lastSharer = $this->user('last-sharer');
        $level2 = $this->user('level-two');
        [$product] = $this->product(1000, 500);
        [$otherProduct] = $this->product(1000, 500);
        $this->referral($level2, $lastSharer);
        $service = app(DistributionAttributionService::class);

        $selfToken = $service->issue($buyer, 'platform', $product->public_id, $this->campus->id);
        $this->assertSame(['claimed' => false, 'reason' => 'self_purchase'], $service->claim(
            $buyer, $selfToken['share_token'], $product->public_id, $this->campus->id,
        ));
        $this->assertNull($service->snapshot($buyer, 'platform', $product, $this->campus->id));

        $first = $service->issue($firstSharer, 'platform', $product->public_id, $this->campus->id);
        $service->claim($buyer, $first['share_token'], $product->public_id, $this->campus->id);
        $last = $service->issue($lastSharer, 'platform', $product->public_id, $this->campus->id);
        $service->claim($buyer, $last['share_token'], $product->public_id, $this->campus->id);

        $this->assertSame(1, DistributionAttribution::query()->count());
        $snapshot = $service->snapshot($buyer, 'platform', $product, $this->campus->id);
        $this->assertSame($lastSharer->id, $snapshot['l1_user_id']);
        $this->assertSame(1000, $snapshot['l1_bps']);
        $this->assertSame($level2->id, $snapshot['l2_user_id']);
        $this->assertSame(500, $snapshot['l2_bps']);

        $other = $service->issue($firstSharer, 'platform', $otherProduct->public_id, $this->campus->id);
        try {
            $service->claim($buyer, $other['share_token'], $product->public_id, $this->campus->id);
            $this->fail('跨商品分享参数应被拒绝。');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('share_token', $exception->errors());
        }
        $this->assertSame($lastSharer->id, DistributionAttribution::query()->firstOrFail()->sharer_user_id);

        $otherCampus = Campus::query()->create(['code' => 'distribution-campus-b', 'name' => '分销第二校区', 'status' => 'active']);
        try {
            $service->claim($buyer, $last['share_token'], $product->public_id, $otherCampus->id);
            $this->fail('跨校区分享参数应被拒绝。');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('share_token', $exception->errors());
        }

        Referral::query()->where('referred_user_id', $lastSharer->id)->update(['referrer_user_id' => $buyer->id]);
        $buyerAsLevel2 = $service->snapshot($buyer, 'platform', $product, $this->campus->id);
        $this->assertNull($buyerAsLevel2['l2_user_id']);
        $this->assertSame(0, $buyerAsLevel2['l2_bps']);

        DistributionAttribution::query()->update(['expires_at' => now()->subSecond()]);
        $this->assertNull($service->snapshot($buyer, 'platform', $product, $this->campus->id));

        DistributionAttribution::query()->update(['expires_at' => now()->addDay()]);
        FeatureFlag::query()->where('code', 'module_distribution')->update(['mode' => 'disabled', 'rollout_percentage' => 0]);
        app(ModuleGateService::class)->forgetCampus($this->campus->id);
        $this->assertNull($service->snapshot($buyer, 'platform', $product, $this->campus->id));
    }

    public function test_two_level_commissions_use_cash_basis_and_are_idempotent(): void
    {
        $buyer = $this->user('commission-buyer');
        $level1 = $this->user('commission-level-one');
        $level2 = $this->user('commission-level-two');
        $this->referral($level2, $level1);
        [$product, $sku] = $this->product(1000, 500);
        $attributions = app(DistributionAttributionService::class);
        $token = $attributions->issue($level1, 'platform', $product->public_id, $this->campus->id);
        $attributions->claim($buyer, $token['share_token'], $product->public_id, $this->campus->id);
        $snapshot = $attributions->snapshot($buyer, 'platform', $product, $this->campus->id);
        [$order, $item] = $this->order($buyer, $sku, 10000, 2000, $snapshot, 600);

        $service = app(DistributionCommissionService::class);
        $service->settle($order);
        $service->settle($order->fresh());

        $commissions = DistributionCommission::query()->where('order_item_id', $item->id)->orderBy('level')->get();
        $this->assertCount(2, $commissions);
        $this->assertSame([10000, 10000], $commissions->pluck('basis_cash_amount')->all());
        $this->assertSame([1000, 500], $commissions->pluck('commission_amount')->all());
        $this->assertSame([1000, 500], $commissions->pluck('wallet_credited_amount')->all());
        $this->assertSame(1000, $this->wallet($level1));
        $this->assertSame(500, $this->wallet($level2));
        $this->assertSame(2, DB::table('wallet_transactions')->where('transaction_type', 'distribution_commission')->count());
    }

    public function test_refunds_reverse_proportionally_and_later_commissions_offset_debt(): void
    {
        $buyer = $this->user('refund-buyer');
        $level1 = $this->user('refund-level-one');
        $level2 = $this->user('refund-level-two');
        [, $sku] = $this->product(1000, 500);
        $snapshot = [
            'l1_user_id' => $level1->id, 'l1_bps' => 1000,
            'l2_user_id' => $level2->id, 'l2_bps' => 500,
        ];
        [$order, $item] = $this->order($buyer, $sku, 10000, 0, $snapshot, 0);
        $service = app(DistributionCommissionService::class);
        $service->settle($order);
        app(AssetLedgerService::class)->changeWallet($level1, -900, '模拟佣金已提现或消费。', 'distribution-test-spend-900');

        $partial = $this->refund($order, $item, 4000);
        $service->reverse($partial);
        $service->reverse($partial->fresh());
        $first = DistributionCommission::query()->where('order_item_id', $item->id)->where('level', 1)->firstOrFail();
        $second = DistributionCommission::query()->where('order_item_id', $item->id)->where('level', 2)->firstOrFail();
        $this->assertSame(400, $first->reversal_amount);
        $this->assertSame(100, $first->recovered_amount);
        $this->assertSame(300, $first->unrecovered_amount);
        $this->assertSame('partially_reversed', $first->status);
        $this->assertSame(200, $second->reversal_amount);
        $this->assertSame(200, $second->recovered_amount);
        $this->assertSame(0, $second->unrecovered_amount);
        $this->assertSame(0, $this->wallet($level1));
        $this->assertSame(300, $this->wallet($level2));
        $this->assertSame(2, DistributionCommissionReversal::query()->count());

        $remainder = $this->refund($order, $item, 6000);
        $service->reverse($remainder);
        $first->refresh();
        $second->refresh();
        $this->assertSame(1000, $first->reversal_amount);
        $this->assertSame(900, $first->unrecovered_amount);
        $this->assertSame('reversed', $first->status);
        $this->assertSame(500, $second->reversal_amount);
        $this->assertSame(500, $second->recovered_amount);
        $this->assertSame(0, $this->wallet($level2));

        [, $newItem] = $this->order($buyer, $sku, 10000, 0, [
            'l1_user_id' => $level1->id, 'l1_bps' => 1000,
            'l2_user_id' => null, 'l2_bps' => 0,
        ], 0);
        $service->settle($newItem->order);
        $newCommission = DistributionCommission::query()->where('order_item_id', $newItem->id)->firstOrFail();
        $first->refresh();
        $this->assertSame(900, $newCommission->debt_offset_amount);
        $this->assertSame(100, $newCommission->wallet_credited_amount);
        $this->assertSame(0, $first->unrecovered_amount);
        $this->assertSame(1000, $first->recovered_amount);
        $this->assertSame(100, $this->wallet($level1));
    }

    public function test_store_settlement_deducts_net_distribution_after_refund(): void
    {
        $owner = $this->user('store-owner');
        $buyer = $this->user('store-buyer');
        $level1 = $this->user('store-level-one');
        $store = Store::query()->create([
            'owner_user_id' => $owner->id, 'campus_id' => $this->campus->id,
            'name' => '分销测试门店', 'contact_phone' => '13800138000',
            'status' => Store::STATUS_ACTIVE, 'commission_rate_bps' => 800,
        ]);
        $product = StoreProduct::query()->create([
            'store_id' => $store->id, 'campus_id' => $this->campus->id,
            'name' => '门店分销商品', 'status' => StoreProduct::STATUS_ON_SALE,
            'created_by_user_id' => $owner->id, 'distribution_l1_bps' => 1000, 'distribution_l2_bps' => 0,
        ]);
        $sku = StoreProductSku::query()->create([
            'store_product_id' => $product->id, 'sku_code' => 'DIST-STORE-1',
            'name' => '标准款', 'specs' => [], 'fulfillment_type' => 'no_logistics', 'cash_amount' => 10000,
        ]);
        [, $item] = $this->order($buyer, $sku, 10000, 0, [
            'l1_user_id' => $level1->id, 'l1_bps' => 1000,
            'l2_user_id' => null, 'l2_bps' => 0,
        ], 0);
        $commissions = app(DistributionCommissionService::class);
        $commissions->settle($item->order);
        $refund = $this->refund($item->order, $item, 2000);
        $commissions->reverse($refund);
        $item->update(['refunded_cash_amount' => 2000]);

        $period = [now()->subDay()->toDateString(), now()->addDay()->toDateString()];
        $settlements = app(StoreSettlementService::class);
        $preview = $settlements->preview($store, $period[0], $period[1], $this->campus->id);
        $this->assertSame(10000, $preview['gross_amount']);
        $this->assertSame(2000, $preview['refunded_amount']);
        $this->assertSame(640, $preview['commission_amount']);
        $this->assertSame(800, $preview['distribution_amount']);
        $this->assertSame(6560, $preview['net_amount']);

        $settlement = $settlements->create($store, $period[0], $period[1], $this->admin->id, null, $this->campus->id);
        $this->assertSame(800, $settlement->distribution_amount);
        $this->assertSame(6560, $settlement->net_amount);
        $this->assertDatabaseHas('store_settlement_items', [
            'store_settlement_id' => $settlement->id, 'order_item_id' => $item->id,
            'commission_amount' => 640, 'distribution_amount' => 800, 'net_amount' => 6560,
        ]);
        $this->assertSame(0, $settlements->unbilled($store, $this->campus->id)['item_count']);
        $this->assertSame(1, StoreSettlementItem::query()->count());
    }

    public function test_admin_distribution_configuration_permissions_and_navigation(): void
    {
        [$product] = $this->product(0, 0);
        $operationsToken = $this->adminToken('operations_admin', 'distribution-operations');
        $this->withToken($operationsToken)->patchJson('/api/v1/admin/products/'.$product->public_id.'/distribution', [
            'distribution_l1_bps' => 1250, 'distribution_l2_bps' => 250, 'version' => 1,
        ])->assertOk()
            ->assertJsonPath('data.distribution_l1_bps', 1250)
            ->assertJsonPath('data.distribution_l2_bps', 250)
            ->assertJsonPath('data.version', 2);
        $this->withToken($operationsToken)->patchJson('/api/v1/admin/products/'.$product->public_id.'/distribution', [
            'distribution_l1_bps' => 9000, 'distribution_l2_bps' => 2000, 'version' => 2,
        ])->assertUnprocessable();
        $this->withToken($operationsToken)->patchJson('/api/v1/admin/products/'.$product->public_id.'/distribution', [
            'distribution_l1_bps' => 1000, 'distribution_l2_bps' => 500, 'version' => 1,
        ])->assertUnprocessable();

        $navigation = $this->withToken($operationsToken)->getJson('/api/v1/admin/navigation')->assertOk()->json('data');
        $this->assertSame('/mall/distribution', collect($navigation)->firstWhere('code', 'distribution')['path']);
        $this->withToken($operationsToken)->getJson('/api/v1/admin/distribution/commissions')
            ->assertOk()->assertJsonPath('data.summary.commission_amount', 0)->assertJsonPath('data.pagination.total', 0);

        $warehouseToken = $this->adminToken('warehouse', 'distribution-warehouse');
        $this->withToken($warehouseToken)->getJson('/api/v1/admin/distribution/commissions')->assertForbidden();
        $this->assertNull(collect($this->withToken($warehouseToken)->getJson('/api/v1/admin/navigation')->assertOk()->json('data'))->firstWhere('code', 'distribution'));
    }

    private function assertInvalidToken(DistributionTokenService $service, string $token): void
    {
        try {
            $service->decode($token);
            $this->fail('无效或过期分销令牌应被拒绝。');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('share_token', $exception->errors());
        }
    }

    private function user(string $nickname): User
    {
        return User::factory()->create(['campus_id' => $this->campus->id, 'nickname' => $nickname]);
    }

    private function referral(User $referrer, User $referred): Referral
    {
        return Referral::query()->create([
            'referrer_user_id' => $referrer->id, 'referred_user_id' => $referred->id,
            'referral_code' => strtoupper(Str::random(12)), 'bound_at' => now(), 'status' => 'tracking',
        ]);
    }

    /** @return array{0:Product,1:ProductSku} */
    private function product(int $level1Bps, int $level2Bps): array
    {
        $category = ProductCategory::query()->firstOrCreate(
            ['slug' => 'distribution-tests'],
            ['name' => '分销测试分类', 'status' => 'active', 'sort_order' => 1],
        );
        $product = Product::query()->create([
            'product_category_id' => $category->id, 'name' => '分销测试商品 '.Str::random(6),
            'description' => '用于验证二级分销。', 'status' => 'on_sale', 'published_at' => now(),
            'idempotency_key_hash' => hash('sha256', (string) Str::ulid()), 'created_by_admin_id' => $this->admin->id,
            'distribution_l1_bps' => $level1Bps, 'distribution_l2_bps' => $level2Bps,
        ]);
        $sku = ProductSku::query()->create([
            'product_id' => $product->id, 'sku_code' => 'DIST-'.strtoupper(Str::random(12)),
            'name' => '标准款', 'specs' => ['规格' => '标准'], 'fulfillment_type' => 'no_logistics',
        ]);

        return [$product, $sku];
    }

    /** @return array{0:Order,1:OrderItem} */
    private function order(User $buyer, ProductSku|StoreProductSku $sku, int $paidCash, int $paidPoints, ?array $snapshot, int $shipping): array
    {
        $key = (string) Str::ulid();
        $product = $sku->product;
        $isStore = $sku instanceof StoreProductSku;
        $previewId = DB::table('checkout_previews')->insertGetId([
            'public_id' => $key, 'user_id' => $buyer->id,
            'token_hash' => hash('sha256', 'token-'.$key), 'request_hash' => hash('sha256', 'request-'.$key),
            'request_snapshot' => '{}', 'pricing_snapshot' => '{}',
            'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $batchId = DB::table('order_batches')->insertGetId([
            'public_id' => (string) Str::ulid(), 'batch_no' => 'DB'.$key, 'user_id' => $buyer->id,
            'client_platform' => 'h5-browser', 'capability_version' => 1, 'status' => 'paid',
            'idempotency_key_hash' => hash('sha256', 'batch-'.$key), 'checkout_preview_id' => $previewId,
            'items_cash_amount' => $paidCash, 'items_points' => $paidPoints,
            'cash_discount_amount' => 0, 'points_discount' => 0, 'shipping_amount' => $shipping,
            'payable_cash_amount' => $paidCash + $shipping, 'payable_points' => $paidPoints,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $order = Order::query()->create([
            'campus_id' => $buyer->campus_id, 'order_no' => 'DO'.$key, 'order_batch_id' => $batchId,
            'user_id' => $buyer->id, 'fulfillment_type' => $sku->fulfillment_type,
            'status' => 'completed', 'cash_payment_method' => 'wallet',
            'items_cash_amount' => $paidCash, 'items_points' => $paidPoints,
            'cash_discount_amount' => 0, 'points_discount' => 0, 'shipping_amount' => $shipping,
            'payable_cash_amount' => $paidCash + $shipping, 'payable_points' => $paidPoints,
            'paid_wallet_amount' => $paidCash, 'paid_points' => $paidPoints,
            'paid_at' => now(), 'completed_at' => now(),
        ]);
        $item = OrderItem::query()->create([
            'order_id' => $order->id,
            'product_sku_id' => $isStore ? null : $sku->id,
            'store_id' => $isStore ? $product->store_id : null,
            'store_sku_id' => $isStore ? $sku->id : null,
            'store_name' => $isStore ? $product->store->name : null,
            'product_public_id' => $product->public_id, 'sku_public_id' => $sku->public_id,
            'product_name' => $product->name, 'sku_name' => $sku->name, 'specs_snapshot' => $sku->specs ?? [],
            'purchase_mode' => $paidPoints > 0 ? 'cash_points' : 'cash', 'fulfillment_type' => $sku->fulfillment_type,
            'quantity' => 1, 'unit_cash_amount' => $paidCash, 'unit_points' => $paidPoints,
            'cash_subtotal' => $paidCash, 'points_subtotal' => $paidPoints,
            'shipping_allocated' => $shipping, 'paid_cash_amount' => $paidCash, 'paid_points' => $paidPoints,
            'purchase_limit_snapshot' => [], 'distribution_snapshot' => $snapshot,
        ]);

        return [$order, $item];
    }

    private function refund(Order $order, OrderItem $item, int $cash): Refund
    {
        $key = (string) Str::ulid();
        $refund = Refund::query()->create([
            'refund_no' => 'DR'.$key, 'order_id' => $order->id, 'user_id' => $order->user_id,
            'service_type' => 'refund_only', 'reason_code' => 'buyer_request', 'status' => 'completed',
            'refund_cash_amount' => $cash, 'refund_wallet_amount' => $cash,
            'refund_external_amount' => 0, 'refund_points' => 0,
            'idempotency_key_hash' => hash('sha256', $key), 'completed_at' => now(),
        ]);
        DB::table('refund_items')->insert([
            'refund_id' => $refund->id, 'order_item_id' => $item->id, 'quantity' => 1,
            'refund_cash_amount' => $cash, 'refund_points' => 0,
            'remaining_refundable_snapshot' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $refund;
    }

    private function wallet(User $user): int
    {
        return (int) (UserAssetAccount::query()->where('user_id', $user->id)->value('wallet_available_cents') ?? 0);
    }

    private function adminToken(string $role, string $account): string
    {
        $admin = AdminUser::query()->create([
            'account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!',
        ]);
        $admin->roles()->attach(Role::query()->where('code', $role)->value('id'));

        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account, 'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
    }
}
