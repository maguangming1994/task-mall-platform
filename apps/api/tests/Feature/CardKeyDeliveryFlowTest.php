<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Account\Models\UserAssetAccount;
use App\Modules\Admin\Models\AdminSession;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\CardKey\Models\CardKeyItem;
use App\Modules\CardKey\Services\CardKeyDeliveryService;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Product\Models\ProductCategory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CardKeyDeliveryFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_admin_imports_card_keys_and_wallet_payment_delivers_automatically(): void
    {
        $admin = $this->adminToken('card-key-admin');
        $product = $this->cardKeyProduct($admin, 'CARD-KEY-001');

        $this->withToken($admin)
            ->postJson('/api/v1/admin/card-keys/'.$product['sku_id'].'/import-text', [
                'text' => "账号,密码,到期时间\nuser1@example.com,Pass1234,2027-01-01\nuser2@example.com,Pass5678,2027-02-01",
            ])
            ->assertCreated()
            ->assertJsonPath('data.imported', 2)
            ->assertJsonPath('data.duplicates', 0);
        $this->assertDatabaseHas('card_key_stocks', ['available_count' => 2, 'sold_count' => 0, 'total_count' => 2]);

        [$user, $token] = $this->loginAndConsent('13800139001');
        UserAssetAccount::query()->firstOrCreate(['user_id' => $user->id])->update(['wallet_available_cents' => 10000]);

        $order = $this->checkoutCardKeyOrder($token, $product['sku_id'], 2, 'card-key-order-1');
        $beforePayment = $this->userRequest($token)->getJson('/api/v1/orders/'.$order['id'])->assertOk();
        $this->assertEmpty($beforePayment->json('data.fulfillments'));
        $this->assertDatabaseCount('card_key_view_logs', 0);
        $this->assertDatabaseHas('card_key_stocks', ['available_count' => 2, 'sold_count' => 0]);

        $this->userRequest($token, ['Idempotency-Key' => 'card-key-payment-1'])
            ->postJson('/api/v1/orders/'.$order['id'].'/payments')
            ->assertCreated()
            ->assertJsonPath('data.status', 'succeeded');

        $this->userRequest($token, ['Idempotency-Key' => 'card-key-payment-1'])
            ->postJson('/api/v1/orders/'.$order['id'].'/payments')
            ->assertSuccessful()->assertJsonPath('data.status', 'succeeded');

        $this->assertDatabaseHas('orders', ['public_id' => $order['id'], 'status' => 'fulfilled', 'card_key_stockout_at' => null]);
        $this->assertDatabaseHas('card_key_stocks', ['available_count' => 0, 'sold_count' => 2]);
        $this->assertDatabaseCount('card_key_items', 2);
        $this->assertSame(0, \DB::table('card_key_items')->where('status', '!=', 'sold')->count());

        $detail = $this->userRequest($token)->getJson('/api/v1/orders/'.$order['id'])->assertOk();
        $detail->assertJsonPath('data.fulfillments.0.virtual_delivery.delivery_type', 'card_key')
            ->assertJsonCount(2, 'data.fulfillments.0.virtual_delivery.cards')
            ->assertJsonPath('data.fulfillments.0.virtual_delivery.cards.0.fields.0.label', '账号')
            ->assertJsonPath('data.fulfillments.0.virtual_delivery.cards.0.fields.0.value', 'user1@example.com');
        $this->assertStringContainsString('Pass1234', (string) $detail->json('data.fulfillments.0.virtual_delivery.content'));

        // 用户查看订单详情会记录卡密查看时间与次数。
        $this->assertDatabaseCount('card_key_view_logs', 2);

        $again = $this->userRequest($token)->getJson('/api/v1/orders/'.$order['id'])->assertOk();
        $again->assertJsonCount(1, 'data.fulfillments')
            ->assertJsonCount(2, 'data.fulfillments.0.virtual_delivery.cards');
        $this->assertTrue($detail->json('data.fulfillments.0.virtual_delivery.cards') === $again->json('data.fulfillments.0.virtual_delivery.cards'));
        $this->assertDatabaseHas('card_key_stocks', ['available_count' => 0, 'sold_count' => 2]);
        $this->assertDatabaseCount('card_key_items', 2);
    }

    public function test_delivered_card_key_blocks_user_after_sale_requests(): void
    {
        $admin = $this->adminToken('card-key-after-sale-admin');
        $product = $this->cardKeyProduct($admin, 'CARD-KEY-004');
        $this->withToken($admin)
            ->postJson('/api/v1/admin/card-keys/'.$product['sku_id'].'/import-text', [
                'text' => "账号,密码\nnosale@example.com,NoSalePass1",
            ])
            ->assertCreated();

        [$user, $token] = $this->loginAndConsent('13800139003');
        UserAssetAccount::query()->firstOrCreate(['user_id' => $user->id])->update(['wallet_available_cents' => 10000]);
        $order = $this->checkoutCardKeyOrder($token, $product['sku_id'], 1, 'card-key-order-4');
        $this->userRequest($token, ['Idempotency-Key' => 'card-key-payment-4'])
            ->postJson('/api/v1/orders/'.$order['id'].'/payments')
            ->assertCreated();

        // 发放后：订单详情关闭售后入口，且用户自助退款被后端拒绝。
        $detail = $this->userRequest($token)->getJson('/api/v1/orders/'.$order['id'])->assertOk();
        $detail->assertJsonPath('data.items.0.is_card_key', true)
            ->assertJsonPath('data.items.0.after_sale_workflow.allowed', false);

        $this->userRequest($token, ['Idempotency-Key' => 'card-key-refund-4'])
            ->postJson('/api/v1/refunds', [
                'order_id' => $order['id'],
                'reason_code' => 'buyer_request',
                'items' => [['order_item_id' => $order['items'][0]['id'], 'quantity' => 1]],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('details.errors.items.0', '卡密已发放，不支持自助售后，请联系客服处理。');
        $this->assertDatabaseCount('refunds', 0);
    }

    public function test_stockout_order_waits_for_replenishment_then_delivers_automatically(): void
    {
        $admin = $this->adminToken('card-key-stockout-admin');
        $product = $this->cardKeyProduct($admin, 'CARD-KEY-002');
        $this->withToken($admin)
            ->postJson('/api/v1/admin/card-keys/'.$product['sku_id'].'/import-text', [
                'text' => "账号,密码\nfirst@example.com,FirstPass1",
            ])
            ->assertCreated()
            ->assertJsonPath('data.imported', 1);

        [$user, $token] = $this->loginAndConsent('13800139002');
        UserAssetAccount::query()->firstOrCreate(['user_id' => $user->id])->update(['wallet_available_cents' => 10000]);
        // 两笔订单在池内仅剩 1 张卡密时同时下单，第二笔支付时必然缺货。
        $first = $this->checkoutCardKeyOrder($token, $product['sku_id'], 1, 'card-key-order-2a');
        $second = $this->checkoutCardKeyOrder($token, $product['sku_id'], 1, 'card-key-order-2b');

        $this->userRequest($token, ['Idempotency-Key' => 'card-key-payment-2a'])
            ->postJson('/api/v1/orders/'.$first['id'].'/payments')
            ->assertCreated();
        $this->assertDatabaseHas('orders', ['public_id' => $first['id'], 'status' => 'fulfilled']);

        $this->userRequest($token, ['Idempotency-Key' => 'card-key-payment-2b'])
            ->postJson('/api/v1/orders/'.$second['id'].'/payments')
            ->assertCreated();
        $this->assertDatabaseHas('orders', ['public_id' => $second['id'], 'status' => 'pending_fulfillment']);
        $this->assertNotNull(\DB::table('orders')->where('public_id', $second['id'])->value('card_key_stockout_at'));
        $this->assertDatabaseHas('card_key_audit_logs', ['action' => 'stockout']);

        $this->withToken($admin)
            ->postJson('/api/v1/admin/card-keys/'.$product['sku_id'].'/import-text', [
                'text' => "账号,密码\nlate@example.com,LatePass9",
            ])
            ->assertCreated()
            ->assertJsonPath('data.imported', 1);

        // 补货后系统自动补发并完成履约。
        $this->assertDatabaseHas('orders', ['public_id' => $second['id'], 'status' => 'fulfilled', 'card_key_stockout_at' => null]);
        $this->assertSame(2, \DB::table('card_key_items')->where('status', 'sold')->count());
    }

    public function test_revoking_batch_voids_only_unsold_cards(): void
    {
        $admin = $this->adminToken('card-key-revoke-admin');
        $product = $this->cardKeyProduct($admin, 'CARD-KEY-003');

        $batchId = $this->withToken($admin)
            ->postJson('/api/v1/admin/card-keys/'.$product['sku_id'].'/import-text', [
                'text' => "账号,密码\nrevoke1@example.com,PassA\nrevoke2@example.com,PassB",
            ])
            ->assertCreated()
            ->json('data.batch.id');

        $this->withToken($admin)
            ->postJson('/api/v1/admin/card-key-batches/'.$batchId.'/revoke', ['note' => '供应商召回'])
            ->assertOk()
            ->assertJsonPath('data.batch.status', 'revoked')
            ->assertJsonPath('data.batch.voided_count', 2);

        $this->assertDatabaseHas('card_key_stocks', ['available_count' => 0, 'voided_count' => 2]);
        $this->assertSame(0, \DB::table('card_key_items')->where('status', '!=', 'voided')->count());
        $this->assertDatabaseHas('card_key_audit_logs', ['action' => 'revoke_batch']);
    }

    public function test_pending_fulfillment_card_key_order_without_stockout_can_request_after_sale(): void
    {
        $admin = $this->adminToken('card-key-pending-admin');
        $product = $this->cardKeyProduct($admin, 'CARD-KEY-007');
        $this->withToken($admin)
            ->postJson('/api/v1/admin/card-keys/'.$product['sku_id'].'/import-text', [
                'text' => "账号,密码\npending@example.com,PendingPass1",
            ])
            ->assertCreated();

        [$user, $token] = $this->loginAndConsent('13800139007');
        UserAssetAccount::query()->firstOrCreate(['user_id' => $user->id])->update(['wallet_available_cents' => 10000]);
        $order = $this->checkoutCardKeyOrder($token, $product['sku_id'], 1, 'card-key-order-7');

        // 模拟「已支付但尚未发放、也没有缺货标记」的待履约订单。
        $orderModel = Order::query()->where('public_id', $order['id'])->firstOrFail();
        $orderModel->update([
            'status' => 'pending_fulfillment',
            'paid_wallet_amount' => 990,
            'paid_at' => now(),
            'expires_at' => null,
            'card_key_stockout_at' => null,
        ]);
        OrderItem::query()->where('order_id', $orderModel->id)->update(['paid_cash_amount' => 990]);

        // 未发放、无缺货标记的卡密订单仍开放售后入口，且可以提交退款申请。
        $this->userRequest($token)->getJson('/api/v1/orders/'.$order['id'])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_fulfillment')
            ->assertJsonPath('data.card_key_stockout_at', null)
            ->assertJsonPath('data.items.0.after_sale_workflow.allowed', true)
            ->assertJsonPath('data.items.0.after_sale_workflow.available_service_types.0', 'refund_only');

        $this->userRequest($token, ['Idempotency-Key' => 'card-key-refund-7'])
            ->postJson('/api/v1/refunds', [
                'order_id' => $order['id'],
                'reason_code' => 'buyer_request',
                'items' => [['order_item_id' => $order['items'][0]['id'], 'quantity' => 1]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.refund_wallet_amount', 990);
    }

    public function test_same_sku_multiple_order_items_never_share_the_same_card_key(): void
    {
        $admin = $this->adminToken('card-key-duplicate-admin');
        $product = $this->cardKeyProduct($admin, 'CARD-KEY-010');
        $this->withToken($admin)
            ->postJson('/api/v1/admin/card-keys/'.$product['sku_id'].'/import-text', [
                'text' => "账号,密码\nsplit1@example.com,SplitPass1\nsplit2@example.com,SplitPass2",
            ])
            ->assertCreated()
            ->assertJsonPath('data.imported', 2);

        [$user, $token] = $this->loginAndConsent('13800139010');
        UserAssetAccount::query()->firstOrCreate(['user_id' => $user->id])->update(['wallet_available_cents' => 10000]);
        $order = $this->checkoutCardKeyOrder($token, $product['sku_id'], 2, 'card-key-order-10');

        // 同一规格的 2 件拆成两个卡密订单项，复现同一订单多行共用同一卡密池的场景。
        $orderModel = Order::query()->where('public_id', $order['id'])->firstOrFail();
        $original = OrderItem::query()->where('order_id', $orderModel->id)->firstOrFail();
        $clone = $original->replicate();
        $clone->public_id = null;
        $clone->quantity = 1;
        $clone->save();
        $original->update(['quantity' => 1, 'paid_cash_amount' => 990]);

        $orderModel->update([
            'status' => 'pending_fulfillment',
            'paid_wallet_amount' => 1980,
            'paid_at' => now(),
            'expires_at' => null,
            'card_key_stockout_at' => null,
        ]);

        $this->assertTrue(app(CardKeyDeliveryService::class)->deliver($orderModel->fresh(['items'])));

        // 两个订单项各拿一张不同的卡密，不会把同一张卡重复发给两行。
        $this->assertDatabaseHas('orders', ['id' => $orderModel->id, 'status' => 'fulfilled']);
        $this->assertSame(2, CardKeyItem::query()->where('status', CardKeyItem::STATUS_SOLD)->count());
        $this->assertSame(1, CardKeyItem::query()->where('order_item_id', $original->id)->where('status', CardKeyItem::STATUS_SOLD)->count());
        $this->assertSame(1, CardKeyItem::query()->where('order_item_id', $clone->id)->where('status', CardKeyItem::STATUS_SOLD)->count());
        $this->assertDatabaseHas('card_key_stocks', ['available_count' => 0, 'sold_count' => 2]);
        $this->assertSame(0, \DB::table('card_key_items')->where('status', 'available')->count());
    }

    public function test_delivered_card_key_stays_after_sale_blocked_when_order_status_rolls_back(): void
    {
        $admin = $this->adminToken('card-key-rollback-admin');
        $product = $this->cardKeyProduct($admin, 'CARD-KEY-011');
        $this->withToken($admin)
            ->postJson('/api/v1/admin/card-keys/'.$product['sku_id'].'/import-text', [
                'text' => "账号,密码\nrollback@example.com,RollbackPass1",
            ])
            ->assertCreated();

        [$user, $token] = $this->loginAndConsent('13800139011');
        UserAssetAccount::query()->firstOrCreate(['user_id' => $user->id])->update(['wallet_available_cents' => 10000]);
        $order = $this->checkoutCardKeyOrder($token, $product['sku_id'], 1, 'card-key-order-11');
        $this->userRequest($token, ['Idempotency-Key' => 'card-key-payment-11'])
            ->postJson('/api/v1/orders/'.$order['id'].'/payments')
            ->assertCreated();
        $this->assertSame(1, CardKeyItem::query()->where('status', CardKeyItem::STATUS_SOLD)->count());

        // 订单状态被人工回退到待履约后，已售出的卡密仍然必须关闭自助售后。
        Order::query()->where('public_id', $order['id'])->update([
            'status' => 'pending_fulfillment',
            'card_key_stockout_at' => null,
        ]);

        $this->userRequest($token, ['Idempotency-Key' => 'card-key-refund-11'])
            ->postJson('/api/v1/refunds', [
                'order_id' => $order['id'],
                'reason_code' => 'buyer_request',
                'items' => [['order_item_id' => $order['items'][0]['id'], 'quantity' => 1]],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('details.errors.items.0', '卡密已发放，不支持自助售后，请联系客服处理。');
        $this->assertDatabaseCount('refunds', 0);
    }

    public function test_card_key_import_deduplicates_and_limits_field_size(): void
    {
        $admin = $this->adminToken('card-key-import-admin');
        $product = $this->cardKeyProduct($admin, 'CARD-KEY-012');

        // 同一份文件内重复的卡密按重复计数，不再报错；短卡密在列表预览里只保留首字符。
        $this->withToken($admin)
            ->postJson('/api/v1/admin/card-keys/'.$product['sku_id'].'/import-text', [
                'text' => "卡号\n12345\n12345",
            ])
            ->assertCreated()
            ->assertJsonPath('data.imported', 1)
            ->assertJsonPath('data.duplicates', 1);
        $this->assertDatabaseHas('card_key_items', ['masked_preview' => '1****']);

        // 单字段超过 500 字符直接拒绝，避免异常文件写入超长内容。
        $this->withToken($admin)
            ->postJson('/api/v1/admin/card-keys/'.$product['sku_id'].'/import-text', [
                'text' => "账号\n".str_repeat('a', 501),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('details.errors.file.0', '第 2 行「账号」超过 500 个字符，请缩短后重试。');

        // 字段数量超过 20 个同样拒绝。
        $headers = implode("\t", array_map(static fn (int $i): string => '字段'.$i, range(1, 21)));
        $this->withToken($admin)
            ->postJson('/api/v1/admin/card-keys/'.$product['sku_id'].'/import-text', [
                'text' => $headers."\n".implode("\t", array_fill(0, 21, '值')),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('details.errors.file.0', '单条卡密最多 20 个字段，请精简表头后重试。');
    }

    public function test_card_key_zone_lists_only_in_stock_skus_with_pagination(): void
    {
        $admin = $this->adminToken('card-key-zone-admin');
        $product = $this->cardKeyProduct($admin, 'CARD-KEY-013');

        // 未导入卡密即无库存，专区不应展示。
        $this->getJson('/api/v1/card-key-zone')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 0)
            ->assertJsonCount(0, 'data.items');

        $this->withToken($admin)
            ->postJson('/api/v1/admin/card-keys/'.$product['sku_id'].'/import-text', [
                'text' => "账号,密码\nzone@example.com,ZonePass1",
            ])
            ->assertCreated();

        $this->getJson('/api/v1/card-key-zone?page=1&page_size=10')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.pagination.has_more', false)
            ->assertJsonPath('data.items.0.sku_id', $product['sku_id'])
            ->assertJsonPath('data.items.0.available_count', 1);

        // 关键词由服务端过滤，未命中时分页总数同步归零。
        $this->getJson('/api/v1/card-key-zone?keyword=完全不存在的卡密名称')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 0)
            ->assertJsonCount(0, 'data.items');
    }

    public function test_order_list_hides_card_key_plaintext_while_detail_returns_it(): void
    {
        $admin = $this->adminToken('card-key-list-admin');
        $product = $this->cardKeyProduct($admin, 'CARD-KEY-006');
        $this->withToken($admin)
            ->postJson('/api/v1/admin/card-keys/'.$product['sku_id'].'/import-text', [
                'text' => "账号,密码\nlist@example.com,ListPass1234",
            ])
            ->assertCreated();

        [$user, $token] = $this->loginAndConsent('13800139006');
        UserAssetAccount::query()->firstOrCreate(['user_id' => $user->id])->update(['wallet_available_cents' => 10000]);
        $order = $this->checkoutCardKeyOrder($token, $product['sku_id'], 1, 'card-key-order-6');
        $this->userRequest($token, ['Idempotency-Key' => 'card-key-payment-6'])
            ->postJson('/api/v1/orders/'.$order['id'].'/payments')
            ->assertCreated();

        // 列表不再批量返回卡密明文，只保留履约基础字段。
        $list = $this->userRequest($token)->getJson('/api/v1/orders')->assertOk()->assertJsonCount(1, 'data.items');
        $list->assertJsonCount(1, 'data.items.0.fulfillments');
        $this->assertArrayNotHasKey('virtual_delivery', $list->json('data.items.0.fulfillments.0'));
        $this->assertArrayHasKey('card_key_stockout_at', $list->json('data.items.0'));
        $this->assertStringNotContainsString('ListPass1234', (string) $list->getContent());
        $this->assertStringNotContainsString('list@example.com', (string) $list->getContent());

        // 详情仍返回完整卡密内容，并带缺货时间字段（未缺货为 null）。
        $detail = $this->userRequest($token)->getJson('/api/v1/orders/'.$order['id'])->assertOk();
        $this->assertArrayHasKey('card_key_stockout_at', $detail->json('data'));
        $detail->assertJsonPath('data.card_key_stockout_at', null)
            ->assertJsonPath('data.fulfillments.0.virtual_delivery.cards.0.fields.0.value', 'list@example.com');
    }

    public function test_disabling_card_key_switch_voids_pending_cards_and_reopening_keeps_them_voided(): void
    {
        $admin = $this->adminToken('card-key-switch-admin');
        $product = $this->cardKeyProduct($admin, 'CARD-KEY-009');
        $this->withToken($admin)
            ->postJson('/api/v1/admin/card-keys/'.$product['sku_id'].'/import-text', [
                'text' => "账号,密码\nswitch1@example.com,SwitchPass1\nswitch2@example.com,SwitchPass2",
            ])
            ->assertCreated()
            ->assertJsonPath('data.imported', 2);

        $detail = $this->withToken($admin)->getJson('/api/v1/admin/products/'.$product['product_id'])
            ->assertOk()->json('data');

        $this->withToken($admin)
            ->putJson('/api/v1/admin/products/'.$product['product_id'], $this->productPayload($detail, false))
            ->assertOk()
            ->assertJsonPath('data.skus.0.card_key_enabled', false);

        // 关闭卡密交付：池内待售卡密全部作废，可售库存归零并写审计日志。
        $this->assertDatabaseHas('card_key_stocks', ['available_count' => 0, 'sold_count' => 0, 'voided_count' => 2]);
        $this->assertSame(0, \DB::table('card_key_items')->where('status', 'available')->count());
        $this->assertSame(2, \DB::table('card_key_items')->where('status', 'voided')->count());
        $this->assertDatabaseHas('card_key_audit_logs', ['action' => 'void_item']);

        // 重新开启开关不会恢复旧卡密，需要重新导入才能继续发放。
        $detail = $this->withToken($admin)->getJson('/api/v1/admin/products/'.$product['product_id'])
            ->assertOk()->json('data');
        $this->withToken($admin)
            ->putJson('/api/v1/admin/products/'.$product['product_id'], $this->productPayload($detail, true))
            ->assertOk()
            ->assertJsonPath('data.skus.0.card_key_enabled', true);

        $this->assertDatabaseHas('card_key_stocks', ['available_count' => 0, 'voided_count' => 2]);
        $this->assertSame(0, \DB::table('card_key_items')->where('status', 'available')->count());
    }

    public function test_card_key_reveal_requires_recent_admin_verification(): void
    {
        $admin = $this->adminToken('card-key-reveal-admin');
        $product = $this->cardKeyProduct($admin, 'CARD-KEY-008');
        $this->withToken($admin)
            ->postJson('/api/v1/admin/card-keys/'.$product['sku_id'].'/import-text', [
                'text' => "账号,密码\nreveal@example.com,RevealPass1",
            ])
            ->assertCreated();
        $item = CardKeyItem::query()->firstOrFail();
        $payload = ['confirmed' => true, 'reason' => '客服核对卡密内容'];

        $this->withToken($admin)->postJson('/api/v1/admin/card-key-items/'.$item->public_id.'/reveal', $payload)
            ->assertOk()
            ->assertJsonFragment(['账号' => 'reveal@example.com']);

        // 会话的近期验证过期后，明文解密必须被拒绝。
        AdminSession::query()->whereNull('revoked_at')->update(['verified_at' => now()->subHours(13)]);
        $this->withToken($admin)->postJson('/api/v1/admin/card-key-items/'.$item->public_id.'/reveal', $payload)
            ->assertForbidden()
            ->assertJsonPath('code', 'ADMIN_RECENT_VERIFICATION_REQUIRED');

        $this->withToken($admin)->postJson('/api/v1/admin/auth/verify', ['password' => 'AdminPassword12345!'])->assertOk();

        $this->withToken($admin)->postJson('/api/v1/admin/card-key-items/'.$item->public_id.'/reveal', $payload)
            ->assertOk()
            ->assertJsonFragment(['账号' => 'reveal@example.com']);
    }

    private function cardKeyProduct(string $token, string $skuCode): array
    {
        $category = ProductCategory::query()->firstOrCreate(
            ['slug' => 'card-key-tests'],
            ['name' => '卡密测试分类', 'status' => 'active', 'sort_order' => 1],
        );
        $created = $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'card-key-product-'.$skuCode])
            ->postJson('/api/v1/admin/products', [
                'category_id' => $category->public_id,
                'name' => '卡密商品 '.$skuCode,
                'description' => '卡密自动发货测试商品。',
                'skus' => [[
                    'sku_code' => $skuCode,
                    'name' => '标准卡密',
                    'specs' => ['规格' => '标准'],
                    'fulfillment_type' => 'virtual_delivery',
                    'card_key_enabled' => true,
                    'card_key_delivery_note' => '付款后自动发放，不支持自助售后。',
                    'purchase_options' => [
                        ['purchase_mode' => 'cash', 'cash_amount' => 990, 'points' => 0, 'enabled' => true],
                    ],
                ]],
            ])->assertCreated()->json('data');
        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'card-key-publish-'.$skuCode])
            ->postJson('/api/v1/admin/products/'.$created['id'].'/status', ['action' => 'publish', 'reason' => '卡密测试上架。'])
            ->assertOk();

        return ['product_id' => $created['id'], 'sku_id' => $created['skus'][0]['id']];
    }

    /** @return array<string,mixed> */
    private function productPayload(array $detail, bool $cardKeyEnabled): array
    {
        $sku = $detail['skus'][0];

        return [
            'version' => (int) $detail['version'],
            'category_id' => $detail['category']['id'],
            'name' => $detail['name'],
            'product_type' => $detail['product_type'],
            'description' => $detail['description'],
            'skus' => [[
                'sku_code' => $sku['sku_code'],
                'name' => $sku['name'],
                'specs' => $sku['specs'] ?? [],
                'fulfillment_type' => $sku['fulfillment_type'],
                'card_key_enabled' => $cardKeyEnabled,
                'card_key_delivery_note' => $sku['card_key_delivery_note'],
                'purchase_options' => array_map(fn (array $option): array => [
                    'purchase_mode' => $option['purchase_mode'],
                    'cash_amount' => $option['cash_amount'],
                    'points' => $option['points'],
                    'enabled' => $option['enabled'],
                ], $sku['purchase_options']),
            ]],
        ];
    }

    private function checkoutCardKeyOrder(string $token, string $skuId, int $quantity, string $key): array
    {
        $request = [
            'capability_version' => 1,
            'items' => [['sku_id' => $skuId, 'quantity' => $quantity, 'purchase_mode' => 'cash']],
            'group_options' => [['fulfillment_type' => 'virtual_delivery', 'cash_payment_method' => 'wallet']],
        ];
        $request['preview_token'] = $this->userRequest($token)
            ->postJson('/api/v1/checkout/preview', $request)
            ->assertOk()
            ->json('data.preview_token');

        return $this->userRequest($token, ['Idempotency-Key' => $key])
            ->postJson('/api/v1/orders', $request)
            ->assertCreated()
            ->json('data.orders.0');
    }

    private function userRequest(string $token, array $headers = [])
    {
        return $this->withToken($token)->withHeaders(['X-Client-Platform' => 'h5-browser', ...$headers]);
    }

    private function adminToken(string $account): string
    {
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

    private function loginAndConsent(string $phone): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'card-key-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();
        $token = $login->json('data.access_token');
        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=account')->json('data') as $index => $document) {
            $this->withToken($token)->withHeaders([
                'Idempotency-Key' => 'card-key-consent-'.$phone.'-'.$index,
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
