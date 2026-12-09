<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminSession;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\Order\Models\Order;
use App\Modules\Robot\Models\RobotOrderBot;
use App\Modules\Robot\Services\RobotOrderBotService;
use App\Modules\Store\Models\Store;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminRobotOrderBotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_order_bot_crud_status_and_audit(): void
    {
        [, $token] = $this->admin('operations_admin', 'order-bot-admin');
        AdminSession::query()->whereNull('revoked_at')->update(['verified_at' => now()->subHours(13)]);
        $this->withToken($token)->postJson('/api/v1/admin/robot/order-bots', $this->payload())->assertForbidden();
        $this->verify($token);

        $created = $this->withToken($token)->postJson('/api/v1/admin/robot/order-bots', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.name', '本系统订单机器人')
            ->assertJsonPath('data.source_type', 'internal')
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.last_order_id', 0)
            ->json('data');

        $this->withToken($token)->getJson('/api/v1/admin/robot/order-bots')
            ->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $created['id']);

        $payload = $this->payload('已改名的订单机器人');
        $payload['enabled'] = false;
        $this->withToken($token)->putJson('/api/v1/admin/robot/order-bots/'.$created['id'], $payload)
            ->assertOk()->assertJsonPath('data.name', '已改名的订单机器人')->assertJsonPath('data.enabled', false);

        $this->withToken($token)->patchJson('/api/v1/admin/robot/order-bots/'.$created['id'].'/status', ['enabled' => true])
            ->assertOk()->assertJsonPath('data.enabled', true);

        $this->withToken($token)->deleteJson('/api/v1/admin/robot/order-bots/'.$created['id'])->assertOk();
        $this->assertSoftDeleted('robot_order_bots', ['public_id' => $created['id']]);
        $this->assertDatabaseHas('operation_logs', ['action' => 'robot.order_bot.create', 'subject_id' => $created['id']]);
        $this->assertDatabaseHas('operation_logs', ['action' => 'robot.order_bot.delete', 'subject_id' => $created['id']]);
    }

    public function test_database_connection_test_endpoint_reports_failure_safely(): void
    {
        [, $token] = $this->admin('operations_admin', 'order-bot-conn');
        $this->verify($token);

        $this->withToken($token)->postJson('/api/v1/admin/robot/order-bots/test-connection', [
            'external' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'nope', 'username' => 'nobody', 'password' => 'bad'],
        ])->assertOk()->assertJsonPath('data.ok', false);

        $this->withToken($token)->postJson('/api/v1/admin/robot/order-bots/test-connection', [
            'external' => ['driver' => 'mysql', 'host' => '', 'port' => 1, 'database' => '', 'username' => ''],
        ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_external_order_bot_requires_placeholder_and_hides_password(): void
    {
        [, $token] = $this->admin('operations_admin', 'order-bot-external');
        $this->verify($token);

        $invalid = $this->payload('外部订单', 'external');
        $invalid['external'] = ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 3306, 'database' => 'shop', 'username' => 'reader', 'password' => 'secret-pass'];
        $invalid['external_query'] = 'SELECT id FROM orders WHERE id > 0';
        $this->withToken($token)->postJson('/api/v1/admin/robot/order-bots', $invalid)
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

        $valid = $invalid;
        $valid['external_query'] = 'SELECT id, order_no FROM orders WHERE id > :last_id ORDER BY id ASC LIMIT 50';
        $valid['start_from'] = 'earliest';
        $created = $this->withToken($token)->postJson('/api/v1/admin/robot/order-bots', $valid)
            ->assertCreated()
            ->assertJsonPath('data.external.password_configured', true)
            ->json('data');

        $this->assertArrayNotHasKey('password', $created['external']);
        $raw = (string) DB::table('robot_order_bots')->where('public_id', $created['id'])->value('external_connection');
        $this->assertStringNotContainsString('secret-pass', $raw);

        $bot = RobotOrderBot::query()->where('public_id', $created['id'])->firstOrFail();
        $this->assertSame('secret-pass', $bot->external_connection['password']);
    }

    public function test_duplicates_order_bot_with_password_and_cursor(): void
    {
        [, $token] = $this->admin('operations_admin', 'order-bot-duplicate');
        $this->verify($token);

        $payload = $this->payload('同学校机器人', 'external');
        $payload['external'] = ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 3306, 'database' => 'shop', 'username' => 'reader', 'password' => 'secret-pass'];
        $payload['external_query'] = 'SELECT id, order_no FROM orders WHERE id > :last_id ORDER BY id ASC LIMIT 50';
        $payload['start_from'] = 'earliest';
        $created = $this->withToken($token)->postJson('/api/v1/admin/robot/order-bots', $payload)
            ->assertCreated()
            ->json('data');

        RobotOrderBot::query()->where('public_id', $created['id'])->firstOrFail()
            ->forceFill(['last_order_id' => 123, 'dispatched_total' => 9])->save();

        $copy = $this->withToken($token)->postJson('/api/v1/admin/robot/order-bots/'.$created['id'].'/duplicate')
            ->assertCreated()
            ->assertJsonPath('data.name', '同学校机器人 · 副本')
            ->assertJsonPath('data.enabled', false)
            ->assertJsonPath('data.last_order_id', 123)
            ->assertJsonPath('data.dispatched_total', 0)
            ->assertJsonPath('data.external.password_configured', true)
            ->json('data');

        $this->assertNotSame($created['id'], $copy['id']);
        $this->assertNotSame($created['robot_targets'][0]['target_id'], $copy['robot_targets'][0]['target_id']);
        $copyModel = RobotOrderBot::query()->where('public_id', $copy['id'])->firstOrFail();
        $this->assertSame('secret-pass', $copyModel->external_connection['password']);
    }

    public function test_paid_order_is_pushed_to_order_bot_once(): void
    {
        [, $token] = $this->admin('operations_admin', 'order-bot-push');
        $this->verify($token);
        config()->set('services.xp.api_key', 'xp-test-key');
        Http::fake(['https://xp.vvbot.cc/api/msg/send-group' => Http::response([
            'code' => 0, 'msg' => 'ok', 'data' => ['cmd_id' => 'cmd-order-1'],
        ])]);

        $this->withToken($token)->postJson('/api/v1/admin/robot/order-bots', $this->payload('支付推送机器人'))
            ->assertCreated();

        $order = $this->makeOrder('ORDER-PAID-001');
        $service = app(RobotOrderBotService::class);
        $service->notifyPaid($order);
        $service->notifyPaid($order);

        $this->assertDatabaseCount('robot_message_requests', 1);
        $this->assertDatabaseHas('robot_message_requests', [
            'group_id' => 'order-group@chatroom',
            'trigger_type' => 'ORDER_BOT',
        ]);
        $this->assertStringContainsString('ORDER-PAID-001', (string) DB::table('robot_message_requests')->value('message'));
    }

    public function test_internal_bot_scope_filters_stores_and_template_variables_use_real_order_data(): void
    {
        [, $token] = $this->admin('operations_admin', 'order-bot-internal-scope');
        $this->verify($token);
        config()->set('services.xp.api_key', 'xp-test-key');
        Http::fake(['https://xp.vvbot.cc/api/msg/send-group' => Http::response([
            'code' => 0, 'msg' => 'ok', 'data' => ['cmd_id' => 'cmd-order-scope'],
        ])]);

        $campus = Campus::query()->create([
            'public_id' => (string) Str::ulid(),
            'code' => 'order-bot-scope-campus',
            'name' => '测试学校',
            'status' => 'active',
        ]);
        $owner = User::factory()->create();
        $storeA = $this->makeStore($campus, $owner, '范围内门店');
        $storeB = $this->makeStore($campus, $owner, '范围外门店');

        $payload = $this->payload('本系统门店机器人');
        $payload['campus_id'] = $campus->public_id;
        $payload['internal_scope'] = ['store_ids' => [$storeA->public_id]];
        $payload['template_config']['template'] = '学校：{campus}|门店：{store}|收货人：{buyer}|手机号：{mobile}|地址：{address}|预约：{reserve}|商品：{goods_name}|规格：{goods_spec}|订单号：{order_no}|金额：{amount}|明细：{items}';
        $this->withToken($token)->postJson('/api/v1/admin/robot/order-bots', $payload)
            ->assertCreated()
            ->assertJsonPath('data.internal_scope.store_ids.0', (int) $storeA->id)
            ->assertJsonPath('data.internal_stores.0.id', $storeA->public_id)
            ->assertJsonPath('data.internal_stores.0.name', '范围内门店');

        $service = app(RobotOrderBotService::class);
        $service->notifyPaid($this->makeStoreOrder('ORDER-SCOPE-OUT', $storeB, $campus));
        $this->assertDatabaseCount('robot_message_requests', 0);

        $service->notifyPaid($this->makeStoreOrder('ORDER-SCOPE-IN', $storeA, $campus));
        $this->assertDatabaseCount('robot_message_requests', 1);
        $message = (string) DB::table('robot_message_requests')->value('message');
        foreach (['测试学校', '范围内门店', '张同学', '13800002222', '江西省南昌市青山湖区测试路 1 号', '测试商品', '大杯', 'ORDER-SCOPE-IN'] as $expected) {
            $this->assertStringContainsString($expected, $message);
        }
        foreach (['{campus}', '{store}', '{buyer}', '{mobile}', '{address}', '{reserve}', '{goods_name}', '{goods_spec}', '{order_no}', '{amount}', '{items}'] as $placeholder) {
            $this->assertStringNotContainsString($placeholder, $message);
        }
    }

    private function makeStore(Campus $campus, User $owner, string $name): Store
    {
        return Store::query()->create([
            'owner_user_id' => $owner->id,
            'campus_id' => $campus->id,
            'name' => $name,
            'contact_phone' => '13800003333',
            'status' => Store::STATUS_ACTIVE,
            'applied_at' => now(),
            'reviewed_at' => now(),
        ]);
    }

    private function makeStoreOrder(string $orderNo, Store $store, Campus $campus): Order
    {
        $order = $this->makeOrder($orderNo);
        DB::table('orders')->where('id', $order->id)->update([
            'campus_id' => $campus->id,
            'address_snapshot' => json_encode([
                'recipient_name' => '张同学',
                'phone' => '13800002222',
                'province' => '江西省',
                'city' => '南昌市',
                'district' => '青山湖区',
                'detail' => '测试路 1 号',
            ]),
        ]);
        DB::table('order_items')->insert([
            'public_id' => (string) Str::ulid(),
            'order_id' => $order->id,
            'product_sku_id' => null,
            'product_public_id' => (string) Str::ulid(),
            'sku_public_id' => (string) Str::ulid(),
            'product_name' => '测试商品',
            'sku_name' => '大杯',
            'specs_snapshot' => '{}',
            'purchase_mode' => 'direct',
            'fulfillment_type' => 'delivery',
            'quantity' => 1,
            'unit_cash_amount' => 1000,
            'unit_points' => 0,
            'cash_subtotal' => 1000,
            'points_subtotal' => 0,
            'store_id' => $store->id,
            'store_name' => $store->name,
            'purchase_limit_snapshot' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $order->fresh();
    }

    /** @return array<string, mixed> */
    private function payload(string $name = '本系统订单机器人', string $sourceType = 'internal'): array
    {
        return [
            'name' => $name,
            'description' => '测试订单机器人',
            'enabled' => true,
            'campus_id' => null,
            'source_type' => $sourceType,
            'robot_targets' => [[
                'device_id' => 'device-order-001',
                'device_name' => '订单推送设备',
                'wxid' => 'wxid_order_owner',
                'account_name' => '订单运营微信',
                'groups' => [[
                    'group_id' => 'order-group@chatroom',
                    'group_name' => '订单通知群',
                ]],
            ]],
            'template_config' => [
                'template' => "【新订单】\n订单号：{order_no}\n金额：{amount}\n买家：{buyer}",
            ],
        ];
    }

    private function makeOrder(string $orderNo): Order
    {
        $user = User::factory()->create(['nickname' => '下单同学', 'phone' => '13800001111']);

        $previewId = DB::table('checkout_previews')->insertGetId([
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
            'checkout_preview_id' => $previewId,
            'items_cash_amount' => 1000,
            'items_points' => 0,
            'cash_discount_amount' => 0,
            'points_discount' => 0,
            'shipping_amount' => 0,
            'payable_cash_amount' => 1000,
            'payable_points' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $orderId = DB::table('orders')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'order_no' => $orderNo,
            'order_batch_id' => $batchId,
            'user_id' => $user->id,
            'fulfillment_type' => 'virtual',
            'status' => 'pending_fulfillment',
            'cash_payment_method' => 'wechat',
            'items_cash_amount' => 1000,
            'items_points' => 0,
            'cash_discount_amount' => 0,
            'points_discount' => 0,
            'shipping_amount' => 0,
            'payable_cash_amount' => 1000,
            'payable_points' => 0,
            'paid_wallet_amount' => 0,
            'paid_external_amount' => 1000,
            'paid_points' => 0,
            'paid_at' => now(),
            'fulfill_by' => now()->addDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Order::query()->findOrFail($orderId);
    }

    private function verify(string $token): void
    {
        $this->withToken($token)->postJson('/api/v1/admin/auth/verify', ['password' => 'AdminPassword12345!'])->assertOk();
    }

    /** @return array{AdminUser, string} */
    private function admin(string $roleCode, string $account): array
    {
        $admin = AdminUser::query()->create([
            'account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!', 'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', $roleCode)->value('id'));

        return [$admin, $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account, 'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token')];
    }
}
