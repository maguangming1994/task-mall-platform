<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Assets\Models\WalletRecharge;
use App\Modules\Payment\Models\Payment;
use App\Modules\Payment\Models\PaymentSceneChannel;
use App\Modules\Payment\Services\PaymentSceneChannelService;
use App\Modules\Payment\Services\PaymentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PaymentSceneChannelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_capabilities_expose_scene_channels_and_cashier_template(): void
    {
        $response = $this->getJson('/api/v1/client-capabilities', ['X-Client-Platform' => 'wechat-mini'])
            ->assertOk()
            ->assertJsonPath('data.payment_cashier.brand_name', '任务商城');

        $scenes = $response->json('data.payment_scenes');
        $this->assertSame(
            ['mall_order', 'second_hand_order', 'express_pickup', 'course_enrollment', 'course_package', 'community_promotion', 'wallet_recharge'],
            array_keys($scenes),
        );
        $this->assertCount(3, $scenes['mall_order']['channels']);
        // 余额充值不允许「余额充余额」。
        $this->assertSame(['wechat', 'saobei'], array_column($scenes['wallet_recharge']['channels'], 'code'));
        $this->assertSame('余额支付', collect($scenes['mall_order']['channels'])->firstWhere('code', 'wallet')['label']);
        // 默认渠道必须是可用渠道，全部不可用时为 null。
        foreach ($scenes as $scene) {
            $enabled = array_column(array_filter($scene['channels'], fn (array $channel): bool => $channel['enabled']), 'code');
            $this->assertTrue($scene['default'] === null || in_array($scene['default'], $enabled, true));
        }
    }

    public function test_admin_can_update_scene_copy_order_default_and_cashier_template(): void
    {
        $token = $this->adminToken('payment-center-owner');
        $catalog = $this->withToken($token)->getJson('/api/v1/admin/payment-center/scenes')
            ->assertOk()
            ->assertJsonCount(7, 'data.scenes');
        $this->assertArrayHasKey('global_enabled', $catalog->json('data.scenes.0.channels.0'));

        $this->withToken($token)->putJson('/api/v1/admin/payment-center/scenes/mall_order', [
            'channels' => [
                ['channel' => 'wallet', 'enabled' => true, 'is_default' => true, 'sort_order' => 10, 'label' => '余额安心付'],
                ['channel' => 'wechat', 'enabled' => true, 'is_default' => false, 'sort_order' => 20],
                ['channel' => 'saobei', 'enabled' => true, 'is_default' => false, 'sort_order' => 30, 'subtitle' => '支持微信与支付宝'],
            ],
            'reason' => '调整商城支付渠道顺序与文案。',
        ])->assertOk()
            ->assertJsonPath('data.channels.0.default_label', '微信支付');

        $this->withToken($token)->putJson('/api/v1/admin/payment-center/cashier', [
            'brand_name' => '校园任务商城',
            'payment_description' => '收银台统一由平台提供',
            'footer_tip' => '支付完成后请留意订单状态',
            'reason' => '更新收银台展示模板。',
        ])->assertOk()->assertJsonPath('data.brand_name', '校园任务商城');

        // 避免沿用后台请求的 Authorization 头，能力接口按匿名客户端访问。
        $response = $this->flushHeaders()->getJson('/api/v1/client-capabilities', ['X-Client-Platform' => 'wechat-mini'])->assertOk();
        $mall = $response->json('data.payment_scenes.mall_order');
        $this->assertSame('wallet', $mall['channels'][0]['code']);
        $this->assertSame('余额安心付', $mall['channels'][0]['label']);
        $this->assertSame('wallet', $mall['default']);
        $this->assertSame('支持微信与支付宝', collect($mall['channels'])->firstWhere('code', 'saobei')['subtitle']);
        $this->assertSame('校园任务商城', $response->json('data.payment_cashier.brand_name'));
    }

    public function test_disabled_scene_channel_is_rejected_at_payment_entry(): void
    {
        PaymentSceneChannel::query()
            ->where('scene', 'wallet_recharge')->where('channel', 'wechat')
            ->update(['enabled' => false, 'unavailable_reason' => '充值暂时只支持扫呗。']);

        $scene = app(PaymentSceneChannelService::class)->forScene('wallet_recharge', 'wechat-mini');
        $wechat = collect($scene['channels'])->firstWhere('code', 'wechat');
        $this->assertFalse($wechat['enabled']);
        $this->assertSame('充值暂时只支持扫呗。', $wechat['reason']);

        $user = User::factory()->create();
        $recharge = WalletRecharge::query()->create([
            'recharge_no' => 'RC'.Str::upper(Str::random(10)),
            'user_id' => $user->id,
            'method' => 'online',
            'amount_cents' => 1000,
            'status' => 'pending_payment',
            'idempotency_key_hash' => hash('sha256', 'scene-recharge-'.$user->id),
            'expires_at' => now()->addMinutes(15),
        ]);

        try {
            app(PaymentService::class)->createRecharge($recharge, $user, 'wechat-mini', 'scene-recharge-key-0001', 'wechat');
            $this->fail('场景禁用的支付方式不应再创建支付单。');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('充值暂时只支持扫呗', $exception->getMessage());
        }

        // 其他场景不受充值场景配置影响。
        app(PaymentSceneChannelService::class)->assertAllowed('mall_order', 'wechat');
        $this->assertSame(0, Payment::query()->where('wallet_recharge_id', $recharge->id)->count());
    }

    public function test_wallet_recharge_scene_rejects_wallet_and_unknown_scene(): void
    {
        $token = $this->adminToken('payment-center-guard');
        $this->withToken($token)->putJson('/api/v1/admin/payment-center/scenes/wallet_recharge', [
            'channels' => [
                ['channel' => 'wallet', 'enabled' => true, 'is_default' => true, 'sort_order' => 10],
                ['channel' => 'wechat', 'enabled' => true, 'is_default' => false, 'sort_order' => 20],
            ],
        ])->assertStatus(422);

        $this->withToken($token)->putJson('/api/v1/admin/payment-center/scenes/not-a-scene', [
            'channels' => [['channel' => 'wechat', 'enabled' => true]],
        ])->assertStatus(422);

        // 一个场景只能有一个默认支付方式。
        $this->withToken($token)->putJson('/api/v1/admin/payment-center/scenes/wallet_recharge', [
            'channels' => [
                ['channel' => 'wechat', 'enabled' => true, 'is_default' => true, 'sort_order' => 10],
                ['channel' => 'saobei', 'enabled' => true, 'is_default' => true, 'sort_order' => 20],
            ],
        ])->assertStatus(422);
    }

    public function test_scene_configuration_requires_settings_permission(): void
    {
        $plain = AdminUser::query()->create([
            'account' => 'payment-center-plain', 'display_name' => '无权限管理员',
            'password' => 'AdminPassword12345!', 'status' => 'active',
        ]);
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'payment-center-plain', 'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');

        $this->withToken($token)->getJson('/api/v1/admin/payment-center/scenes')->assertForbidden();
        $this->withToken($token)->putJson('/api/v1/admin/payment-center/cashier', ['brand_name' => '越权修改'])->assertForbidden();
        $this->assertNotSame('越权修改', app(PaymentSceneChannelService::class)->cashier()['brand_name']);
    }

    private function adminToken(string $account): string
    {
        $admin = AdminUser::query()->create([
            'account' => $account, 'display_name' => $account,
            'password' => 'AdminPassword12345!', 'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));

        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account, 'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
    }
}
