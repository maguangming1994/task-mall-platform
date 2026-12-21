<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Account\Models\UserAssetAccount;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Order\Models\Order;
use App\Modules\Product\Models\ProductCategory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 退款回补库存的售后类型差异：已发货仅退款不回补，未发货仅退款与退货退款回补。
 */
class RefundStockRestoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_refund_only_before_shipping_restores_stock(): void
    {
        [$adminToken, $userToken, $order] = $this->paidOrder('RESTOCK-U1');
        $this->assertDatabaseHas('inventories', ['on_hand_quantity' => 1, 'reserved_quantity' => 0]);

        $refund = $this->requestRefund($userToken, $order, 'refund_only', 'restock-unshipped-refund');
        $this->approve($adminToken, $refund['id']);

        $this->assertDatabaseHas('inventories', ['on_hand_quantity' => 2, 'reserved_quantity' => 0]);
        $this->assertDatabaseHas('inventory_transactions', ['transaction_type' => 'refund_return', 'on_hand_change' => 1]);
        $this->withToken($adminToken)->getJson('/api/v1/admin/refunds?order_no='.$order['order_no'])
            ->assertOk()->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.status', 'succeeded')
            ->assertJsonPath('data.items.0.platform_restock', 1)
            ->assertJsonPath('data.items.0.store_restock', 0)
            ->assertJsonMissingPath('data.items.0.user');
        $this->withToken($adminToken)->getJson('/api/v1/admin/refunds?order_no=missing')->assertNotFound();

    }

    public function test_refund_only_after_shipping_keeps_stock_untouched(): void
    {
        [$adminToken, $userToken, $order] = $this->paidOrder('RESTOCK-S1');
        Order::query()->where('public_id', $order['id'])->update(['shipped_at' => now()]);

        $refund = $this->requestRefund($userToken, $order, 'refund_only', 'restock-shipped-refund');
        $this->approve($adminToken, $refund['id']);

        // 货已发出且用户不退货，库存不能凭空恢复。
        $this->assertDatabaseHas('inventories', ['on_hand_quantity' => 1, 'reserved_quantity' => 0]);
        $this->assertSame(0, DB::table('inventory_transactions')->where('transaction_type', 'refund_return')->count());
        $this->assertDatabaseHas('refunds', ['public_id' => $refund['id'], 'status' => 'succeeded']);
    }

    public function test_return_and_refund_after_shipping_restores_stock(): void
    {
        [$adminToken, $userToken, $order] = $this->paidOrder('RESTOCK-R1');
        Order::query()->where('public_id', $order['id'])->update(['shipped_at' => now()]);

        $refund = $this->requestRefund($userToken, $order, 'return_and_refund', 'restock-return-refund');
        $this->approve($adminToken, $refund['id']);

        $this->assertDatabaseHas('inventories', ['on_hand_quantity' => 2, 'reserved_quantity' => 0]);
        $this->assertDatabaseHas('inventory_transactions', ['transaction_type' => 'refund_return', 'on_hand_change' => 1]);
    }

    /** @return array{string, string, array<string, mixed>} */
    private function paidOrder(string $skuCode): array
    {
        $adminToken = $this->adminToken($skuCode);
        $skuId = $this->product($adminToken, $skuCode, 2);
        [$user, $userToken] = $this->loginAndConsent($skuCode);
        UserAssetAccount::query()->firstOrCreate(['user_id' => $user->id])->update(['wallet_available_cents' => 5000]);
        $order = $this->userRequest($userToken, ['Idempotency-Key' => $skuCode.'-order'])
            ->postJson('/api/v1/orders', $this->orderRequest($userToken, $skuId))
            ->assertCreated()
            ->json('data.orders.0');
        $this->userRequest($userToken, ['Idempotency-Key' => $skuCode.'-payment'])
            ->postJson('/api/v1/orders/'.$order['id'].'/payments')
            ->assertCreated();

        return [$adminToken, $userToken, $order];
    }

    /** @return array<string, mixed> */
    private function orderRequest(string $userToken, string $skuId): array
    {
        $request = [
            'capability_version' => 1,
            'items' => [['sku_id' => $skuId, 'quantity' => 1, 'purchase_mode' => 'cash']],
            'group_options' => [['fulfillment_type' => 'no_logistics', 'cash_payment_method' => 'wallet']],
        ];
        $request['preview_token'] = $this->userRequest($userToken)
            ->postJson('/api/v1/checkout/preview', $request)
            ->assertOk()
            ->json('data.preview_token');

        return $request;
    }

    /**
     * @param  array<string, mixed>  $order
     * @return array<string, mixed>
     */
    private function requestRefund(string $userToken, array $order, string $serviceType, string $key): array
    {
        return $this->userRequest($userToken, ['Idempotency-Key' => $key])
            ->postJson('/api/v1/refunds', [
                'order_id' => $order['id'],
                'service_type' => $serviceType,
                'reason_code' => 'buyer_request',
                'items' => [['order_item_id' => $order['items'][0]['id'], 'quantity' => 1]],
            ])->assertCreated()->json('data');
    }

    private function approve(string $adminToken, string $refundPublicId): void
    {
        $this->withToken($adminToken)->postJson('/api/v1/admin/refunds/'.$refundPublicId.'/review', [
            'decision' => 'approve',
            'note' => '退款回补库存专项测试。',
        ])->assertOk()->assertJsonPath('data.status', 'succeeded');
    }

    private function adminToken(string $suffix): string
    {
        $account = 'refund-stock-'.strtolower($suffix);
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => $account,
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));

        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account,
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
    }

    private function product(string $token, string $skuCode, int $stock): string
    {
        $category = ProductCategory::query()->firstOrCreate(
            ['slug' => 'refund-stock-tests'],
            ['name' => '退款库存测试分类', 'status' => 'active', 'sort_order' => 1],
        );
        $created = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'refund-stock-product-'.$skuCode])->postJson('/api/v1/admin/products', [
            'category_id' => $category->public_id,
            'name' => '退款库存商品 '.$skuCode,
            'description' => '退款回补库存专项商品。',
            'skus' => [[
                'sku_code' => $skuCode,
                'name' => '标准规格',
                'specs' => ['规格' => '标准'],
                'fulfillment_type' => 'no_logistics',
                'purchase_options' => [
                    ['purchase_mode' => 'cash', 'cash_amount' => 990, 'points' => 0, 'enabled' => true],
                ],
            ]],
        ])->assertCreated()->json('data');
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'refund-stock-publish-'.$skuCode])->postJson('/api/v1/admin/products/'.$created['id'].'/status', ['action' => 'publish', 'reason' => '退款库存测试上架。'])->assertOk();
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'refund-stock-stock-'.$skuCode])->postJson('/api/v1/admin/inventories/'.$created['skus'][0]['id'].'/adjustments', ['action' => 'increase', 'quantity' => $stock, 'version' => 1, 'reason' => '退款库存测试入库。'])->assertOk();

        return $created['skus'][0]['id'];
    }

    private function userRequest(string $token, array $headers = [])
    {
        return $this->withToken($token)->withHeaders(['X-Client-Platform' => 'h5-browser', ...$headers]);
    }

    /** @return array{User, string} */
    private function loginAndConsent(string $suffix): array
    {
        $phone = '1380013'.sprintf('%04d', crc32($suffix) % 10000);
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'refund-stock-'.$suffix];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();
        $token = $login->json('data.access_token');
        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=account')->json('data') as $index => $document) {
            $this->withToken($token)->withHeaders([
                'Idempotency-Key' => 'refund-stock-consent-'.$suffix.'-'.$index,
                'X-Client-Platform' => 'h5-browser',
            ])->postJson('/api/v1/me/legal-consents', [
                'legal_document_version_id' => $document['id'],
                'action' => 'accept',
                'acknowledge_service_restriction' => false,
            ])->assertCreated();
        }

        return [User::query()->where('public_id', $login->json('data.user.id'))->firstOrFail(), $token];
    }
}
