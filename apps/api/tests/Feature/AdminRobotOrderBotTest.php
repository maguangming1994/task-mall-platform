<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminSession;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Order\Models\Order;
use App\Modules\Robot\Models\RobotOrderBot;
use App\Modules\Robot\Services\RobotOrderBotService;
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
