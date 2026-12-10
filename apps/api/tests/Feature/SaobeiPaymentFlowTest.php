<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Campus\Models\Campus;
use App\Modules\ExpressPickup\Models\ExpressPickupOrder;
use App\Modules\ExpressPickup\Services\ExpressPickupOrderService;
use App\Modules\ExpressPickup\Services\ExpressPickupSettlementService;
use App\Modules\Payment\Models\Payment;
use App\Modules\Payment\Services\PaymentNotificationService;
use App\Modules\Saobei\Models\PaymentSplitPlan;
use App\Modules\Saobei\Models\SaobeiAccount;
use App\Modules\Saobei\Models\SaobeiSetting;
use App\Modules\Saobei\Services\SaobeiPaymentSettingsService;
use App\Modules\Saobei\Services\SaobeiSplitPlanService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class SaobeiPaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->configureSaobei();
    }

    public function test_capabilities_expose_saobei_when_configured(): void
    {
        $this->getJson('/api/v1/client-capabilities', ['X-Client-Platform' => 'wechat-mini'])
            ->assertOk()
            ->assertJsonPath('data.saobei_payment_enabled', true)
            ->assertJsonFragment(['code' => 'saobei']);
    }

    public function test_express_payment_freezes_and_settles_split_when_order_completes(): void
    {
        $buyer = User::factory()->create();
        $runner = User::factory()->create();
        $this->bindAccount('user', $runner->id, 'RUNNER-CBK-1');
        $order = $this->expressOrder($buyer, $runner);
        $payment = $this->pendingPayment($order, 1000);

        $this->postJson('/api/v1/payment-notifications/saobei', [
            'payment_no' => $payment->payment_no,
            'trade_state' => 'SUCCESS',
            'cash_amount' => 1000,
            'notification_id' => 'sb-notify-1',
        ])->assertOk();

        $this->assertSame('pending_accept', $order->fresh()->status);
        $plan = PaymentSplitPlan::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame(PaymentSplitPlan::STATUS_FROZEN, $plan->status);
        $this->assertSame(800, $plan->items()->where('role', 'runner')->value('amount_cents'));
        $this->assertSame(200, $plan->items()->where('role', 'platform')->value('amount_cents'));

        $order->forceFill(['status' => ExpressPickupOrder::STATUS_DELIVERED, 'delivered_at' => now()])->save();
        app(ExpressPickupOrderService::class)->confirm($buyer, $order->fresh());

        $this->assertSame(PaymentSplitPlan::STATUS_SETTLED, $plan->fresh()->status);
        $this->assertNotNull($order->fresh()->cbk_settled_at);

        try {
            app(ExpressPickupSettlementService::class)->build($buyer->id, now()->toDateString(), now()->toDateString(), $order->campus_id);
            $this->fail('CBK settled express orders must be excluded from wallet settlement.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('没有待结算', $exception->getMessage());
        }
    }

    public function test_runner_without_cbk_account_falls_back_to_platform_and_keeps_wallet_settlement(): void
    {
        $buyer = User::factory()->create();
        $runner = User::factory()->create();
        $order = $this->expressOrder($buyer, $runner);
        $payment = $this->pendingPayment($order, 1000);

        $this->postJson('/api/v1/payment-notifications/saobei', [
            'payment_no' => $payment->payment_no,
            'trade_state' => 'SUCCESS',
            'cash_amount' => 1000,
            'notification_id' => 'sb-notify-2',
        ])->assertOk();

        $plan = PaymentSplitPlan::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame(PaymentSplitPlan::STATUS_DEGRADED, $plan->status);
        $this->assertSame(0, $plan->items()->where('role', 'runner')->value('amount_cents'));
        $this->assertSame(1000, $plan->items()->where('role', 'platform')->value('amount_cents'));
        $this->assertNull($order->fresh()->cbk_settled_at);

        $order->forceFill(['status' => ExpressPickupOrder::STATUS_COMPLETED, 'completed_at' => now(), 'runner_user_id' => $runner->id])->save();
        $admin = AdminUser::query()->create([
            'account' => 'saobei-settlement-admin',
            'display_name' => '结算管理员',
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $batch = app(ExpressPickupSettlementService::class)->build($admin->id, now()->toDateString(), now()->toDateString(), $order->campus_id);
        $this->assertSame(800, $batch->total_cents);
    }

    public function test_refund_reverses_frozen_split_before_provider_refund(): void
    {
        $buyer = User::factory()->create();
        $runner = User::factory()->create();
        $this->bindAccount('user', $runner->id, 'RUNNER-CBK-2');
        $order = $this->expressOrder($buyer, $runner);
        $payment = $this->pendingPayment($order, 1000);
        $this->postJson('/api/v1/payment-notifications/saobei', [
            'payment_no' => $payment->payment_no,
            'trade_state' => 'SUCCESS',
            'cash_amount' => 1000,
            'notification_id' => 'sb-notify-3',
        ])->assertOk();

        $plan = PaymentSplitPlan::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertTrue(app(SaobeiSplitPlanService::class)->reverseForRefund($payment->fresh(), 1000));
        $this->assertContains($plan->fresh()->status, [PaymentSplitPlan::STATUS_REVERSED, PaymentSplitPlan::STATUS_FROZEN]);
    }

    public function test_normal_mode_skips_split_and_keeps_wallet_settlement(): void
    {
        // 普通模式：全平台统一扫呗收款，不冻结、不分账，跑腿收益仍走钱包结算批次。
        SaobeiSetting::current()->update(['split_enabled' => false]);
        $buyer = User::factory()->create();
        $runner = User::factory()->create();
        $this->bindAccount('user', $runner->id, 'RUNNER-CBK-NORMAL');
        $order = $this->expressOrder($buyer, $runner);
        $payment = $this->pendingPayment($order, 1000);

        $this->postJson('/api/v1/payment-notifications/saobei', [
            'payment_no' => $payment->payment_no,
            'trade_state' => 'SUCCESS',
            'cash_amount' => 1000,
            'notification_id' => 'sb-notify-normal',
        ])->assertOk();

        $this->assertSame('pending_accept', $order->fresh()->status);
        $this->assertNull(PaymentSplitPlan::query()->where('payment_id', $payment->id)->first());

        $order->forceFill(['status' => ExpressPickupOrder::STATUS_DELIVERED, 'delivered_at' => now()])->save();
        app(ExpressPickupOrderService::class)->confirm($buyer, $order->fresh());
        $this->assertNull($order->fresh()->cbk_settled_at);

        $admin = AdminUser::query()->create([
            'account' => 'saobei-normal-admin', 'display_name' => '结算管理员',
            'password' => 'AdminPassword12345!', 'status' => 'active',
        ]);
        $batch = app(ExpressPickupSettlementService::class)->build($admin->id, now()->toDateString(), now()->toDateString(), $order->campus_id);
        $this->assertSame(800, $batch->total_cents);
    }

    public function test_switching_to_normal_mode_does_not_block_in_flight_plans(): void
    {
        $buyer = User::factory()->create();
        $runner = User::factory()->create();
        $this->bindAccount('user', $runner->id, 'RUNNER-CBK-SWITCH');
        $order = $this->expressOrder($buyer, $runner);
        $payment = $this->pendingPayment($order, 1000);
        $this->postJson('/api/v1/payment-notifications/saobei', [
            'payment_no' => $payment->payment_no,
            'trade_state' => 'SUCCESS',
            'cash_amount' => 1000,
            'notification_id' => 'sb-notify-switch',
        ])->assertOk();
        $plan = PaymentSplitPlan::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame(PaymentSplitPlan::STATUS_FROZEN, $plan->status);

        // 切换为普通模式后，在途已冻结计划仍须可结算、可退款冲正。
        SaobeiSetting::current()->update(['split_enabled' => false]);
        $order->forceFill(['status' => ExpressPickupOrder::STATUS_DELIVERED, 'delivered_at' => now()])->save();
        app(ExpressPickupOrderService::class)->confirm($buyer, $order->fresh());
        $this->assertSame(PaymentSplitPlan::STATUS_SETTLED, $plan->fresh()->status);
        $this->assertNotNull($order->fresh()->cbk_settled_at);
    }

    public function test_platform_cbk_account_is_synced_from_settings(): void
    {
        SaobeiAccount::query()->where('owner_type', SaobeiAccount::OWNER_PLATFORM)->delete();
        $admin = AdminUser::query()->create([
            'account' => 'saobei-sync-admin', 'display_name' => '同步管理员',
            'password' => 'AdminPassword12345!', 'status' => 'active',
        ]);
        // 只在支付中心填写平台总户，即可用于分账，不需要再手工建收款账户。
        app(SaobeiPaymentSettingsService::class)->update(['platform_account_no' => 'PLATFORM-CBK-AUTO'], $admin);
        $account = SaobeiAccount::activeFor(SaobeiAccount::OWNER_PLATFORM, null);
        $this->assertNotNull($account);
        $this->assertSame('PLATFORM-CBK-AUTO', $account->cbk_account_no);

        app(SaobeiPaymentSettingsService::class)->update(['split_enabled' => false, 'platform_account_no' => ''], $admin);
        $this->assertSame('disabled', SaobeiAccount::query()->where('owner_type', SaobeiAccount::OWNER_PLATFORM)->value('status'));
    }

    public function test_saobei_notify_url_is_required_only_when_enabling(): void
    {
        $admin = AdminUser::query()->create([
            'account' => 'saobei-toggle-admin', 'display_name' => '开关管理员',
            'password' => 'AdminPassword12345!', 'status' => 'active',
        ]);
        SaobeiSetting::current()->forceFill([
            'driver' => 'saobei',
            'enabled' => false,
            'notify_url' => '',
        ])->save();

        try {
            app(SaobeiPaymentSettingsService::class)->update(['enabled' => true], $admin);
            $this->fail('启用扫呗时缺少回调地址应被拒绝。');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('notify_url', $exception->errors());
        }

        $snapshot = app(SaobeiPaymentSettingsService::class)->update(['enabled' => false], $admin);
        $this->assertFalse((bool) $snapshot['enabled']);
    }

    public function test_rejected_notification_is_retried_and_settles_payment(): void
    {
        $buyer = User::factory()->create();
        $runner = User::factory()->create();
        $order = $this->expressOrder($buyer, $runner);
        $payment = $this->pendingPayment($order, 1000);

        // 模拟上一次通知处理失败被标记为 rejected，微信/扫呗重试同一事件号时必须重新入账。
        DB::table('payment_notifications')->insert([
            'provider' => 'saobei',
            'notification_id' => 'sb-notify-retry',
            'event_type' => 'TRANSACTION',
            'trade_state' => 'SUCCESS',
            'resource_hash' => hash('sha256', 'stale'),
            'headers_summary' => '{}',
            'status' => 'rejected',
            'error_message' => '上次处理失败',
            'processed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/v1/payment-notifications/saobei', [
            'payment_no' => $payment->payment_no,
            'trade_state' => 'SUCCESS',
            'cash_amount' => 1000,
            'notification_id' => 'sb-notify-retry',
        ])->assertOk();

        $this->assertSame('succeeded', $payment->fresh()->status);
        $row = DB::table('payment_notifications')->where('notification_id', 'sb-notify-retry')->first();
        $this->assertSame('processed', $row->status);
        $this->assertNull($row->error_message);
    }

    public function test_notification_without_event_id_is_rejected(): void
    {
        try {
            app(PaymentNotificationService::class)->process([
                'provider' => 'wechat',
                'trade_state' => 'SUCCESS',
                'payment_no' => 'P-UNKNOWN',
            ]);
            $this->fail('缺少通知编号时应拒绝处理。');
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame(400, $exception->getStatusCode());
        }
    }

    private function configureSaobei(): void
    {
        SaobeiSetting::query()->create([
            'driver' => 'local',
            'enabled' => true,
            'split_enabled' => true,
            'platform_account_no' => 'PLATFORM-CBK-1',
            'terminal_key' => 'test-terminal-key',
            'notify_url' => 'https://example.test/api/v1/payment-notifications/saobei',
        ]);
        $this->bindAccount('platform', null, 'PLATFORM-CBK-1');
    }

    private function bindAccount(string $type, ?int $ownerId, string $accountNo): SaobeiAccount
    {
        return SaobeiAccount::query()->create([
            'owner_type' => $type,
            'owner_id' => $ownerId,
            'cbk_account_no' => $accountNo,
            'account_name' => $type.' account',
            'status' => 'active',
            'verified_at' => now(),
        ]);
    }

    private function expressOrder(User $buyer, User $runner): ExpressPickupOrder
    {
        $campus = Campus::query()->firstOrFail();
        $buyer->forceFill(['campus_id' => $campus->id])->save();

        return ExpressPickupOrder::query()->create([
            'public_id' => (string) Str::ulid(),
            'order_no' => 'EP'.Str::upper(Str::random(10)),
            'campus_id' => $campus->id,
            'user_id' => $buyer->id,
            'runner_user_id' => $runner->id,
            'status' => ExpressPickupOrder::STATUS_PENDING_PAYMENT,
            'pickup_site' => '菜鸟驿站 1 号柜',
            'pickup_code' => 'A-1024',
            'deliver_building' => '图书馆',
            'deliver_address' => '四楼自习区',
            'contact_name' => '测试同学',
            'contact_phone' => '13800138000',
            'reward_cents' => 800,
            'total_cents' => 1000,
            'payment_method' => 'saobei',
        ]);
    }

    private function pendingPayment(ExpressPickupOrder $order, int $amount): Payment
    {
        return Payment::query()->create([
            'payment_no' => 'P'.Str::upper(Str::random(12)),
            'express_pickup_order_id' => $order->id,
            'user_id' => $order->user_id,
            'channel' => 'saobei',
            'scene' => 'wechat-mini',
            'cash_amount' => $amount,
            'status' => 'pending',
            'idempotency_key_hash' => hash('sha256', 'saobei-test-'.$order->id),
            'expires_at' => now()->addMinutes(15),
        ]);
    }
}
