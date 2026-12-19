<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Order\Models\CheckoutPreview;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderBatch;
use App\Modules\Product\Models\ProductCategory;
use App\Modules\Product\Models\ProductSku;
use App\Modules\Refund\Models\Refund;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 卡密缺货超时兜底退款：只有整单都是卡密才自动整单退款，混合订单必须转人工。
 */
class CardKeyStockoutRefundTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_mixed_stockout_order_is_skipped_and_logged_for_manual_handling(): void
    {
        [$cardKeySku, $plainSku] = $this->skus();
        $order = $this->stockoutOrder('混合卡密实物订单', [$cardKeySku, $plainSku]);
        Log::spy();

        $this->artisan('card-key:expire-stockout-orders')->assertExitCode(0);

        $this->assertSame(0, Refund::query()->count());
        $this->assertSame('pending_fulfillment', $order->fresh()->status);
        $this->assertNotNull($order->fresh()->card_key_stockout_at);
        Log::shouldHaveReceived('critical')->withArgs(
            fn (string $message, array $context = []): bool => $context['order_no'] === $order->order_no,
        )->once();
    }

    public function test_pure_card_key_stockout_order_is_refunded_automatically(): void
    {
        [$cardKeySku] = $this->skus();
        $order = $this->stockoutOrder('纯卡密订单', [$cardKeySku]);

        $this->artisan('card-key:expire-stockout-orders')->assertExitCode(0);

        $refund = Refund::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertSame('system', $refund->origin);
        $this->assertSame('system_anomaly', $refund->service_type);
        $this->assertSame('card_key_stockout', $refund->reason_code);
        $this->assertSame('succeeded', $refund->status);
        $this->assertSame('refunded', $order->fresh()->status);
        $this->assertSame(990, (int) $order->fresh()->refunded_wallet_amount);
    }

    /**
     * 通过后台接口创建真实 SKU：卡密 SKU 与非卡密虚拟交付 SKU。
     *
     * @return array{int, int}
     */
    private function skus(): array
    {
        return [
            $this->productSku('STOCKOUT-CARD', true),
            $this->productSku('STOCKOUT-PLAIN', false),
        ];
    }

    private function productSku(string $skuCode, bool $cardKey): int
    {
        $account = 'stockout-refund-admin';
        $admin = AdminUser::query()->firstOrCreate(
            ['account' => $account],
            ['display_name' => $account, 'password' => 'AdminPassword12345!', 'status' => 'active'],
        );
        if ($admin->roles()->count() === 0) {
            $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));
        }
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account,
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');

        $category = ProductCategory::query()->firstOrCreate(
            ['slug' => 'stockout-refund-tests'],
            ['name' => '卡密缺货退款测试分类', 'status' => 'active', 'sort_order' => 1],
        );
        $created = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'stockout-product-'.$skuCode])->postJson('/api/v1/admin/products', [
            'category_id' => $category->public_id,
            'name' => '卡密缺货退款商品 '.$skuCode,
            'description' => '卡密缺货兜底退款专项商品。',
            'skus' => [[
                'sku_code' => $skuCode,
                'name' => '标准规格',
                'specs' => ['规格' => '标准'],
                'fulfillment_type' => 'virtual_delivery',
                'card_key_enabled' => $cardKey,
                'purchase_options' => [
                    ['purchase_mode' => 'cash', 'cash_amount' => 990, 'points' => 0, 'enabled' => true],
                ],
            ]],
        ])->assertCreated()->json('data');

        return (int) ProductSku::query()->where('public_id', $created['skus'][0]['id'])->value('id');
    }

    /** @param  array<int, int>  $skuIds */
    private function stockoutOrder(string $name, array $skuIds): Order
    {
        $user = User::factory()->create(['status' => 'active', 'phone_verified_at' => now()]);
        $preview = CheckoutPreview::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', 'stockout-preview-'.$user->public_id),
            'request_hash' => hash('sha256', 'stockout-preview-request-'.$user->public_id),
            'request_snapshot' => [],
            'pricing_snapshot' => [],
            'expires_at' => now()->addMinutes(15),
        ]);
        $batch = OrderBatch::query()->create([
            'batch_no' => 'B'.Str::upper(Str::random(16)),
            'user_id' => $user->id,
            'client_platform' => 'h5-browser',
            'capability_version' => 1,
            'status' => 'active',
            'checkout_preview_id' => $preview->id,
            'idempotency_key_hash' => hash('sha256', 'stockout-batch-'.$user->public_id),
            'request_fingerprint_hash' => hash('sha256', 'stockout-batch-fingerprint-'.$user->public_id),
            ...$this->amounts(),
        ]);
        $order = Order::query()->create([
            'order_no' => 'O'.Str::upper(Str::random(16)),
            'order_batch_id' => $batch->id,
            'user_id' => $user->id,
            'fulfillment_type' => 'virtual_delivery',
            'status' => 'pending_fulfillment',
            'cash_payment_method' => 'wallet',
            'paid_wallet_amount' => 990,
            'paid_at' => now(),
            'card_key_stockout_at' => now()->subHours(3),
            'remark' => $name,
            ...$this->amounts(),
        ]);
        foreach ($skuIds as $skuId) {
            $sku = ProductSku::query()->findOrFail($skuId);
            $order->items()->create([
                'product_sku_id' => $sku->id,
                'product_public_id' => $sku->product->public_id,
                'sku_public_id' => $sku->public_id,
                'product_name' => $sku->product->name,
                'sku_name' => $sku->name,
                'specs_snapshot' => ['规格' => '标准'],
                'purchase_mode' => 'cash',
                'fulfillment_type' => 'virtual_delivery',
                'is_card_key' => (bool) $sku->card_key_enabled,
                'quantity' => 1,
                'unit_cash_amount' => 990,
                'unit_points' => 0,
                'cash_subtotal' => 990,
                'points_subtotal' => 0,
                'paid_cash_amount' => 990,
                'paid_points' => 0,
                'purchase_limit_snapshot' => [],
            ]);
        }

        return $order;
    }

    /** @return array<string, int> */
    private function amounts(): array
    {
        return [
            'items_cash_amount' => 990,
            'items_points' => 0,
            'package_fee_amount' => 0,
            'packing_fee_amount' => 0,
            'cash_discount_amount' => 0,
            'fee_discount_amount' => 0,
            'points_discount' => 0,
            'shipping_amount' => 0,
            'payable_cash_amount' => 990,
            'payable_points' => 0,
        ];
    }
}
