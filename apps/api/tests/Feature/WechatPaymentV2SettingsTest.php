<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WechatPaymentV2SettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
        config([
            'wechat_payment.enabled' => true,
            'wechat_payment.driver' => 'wechat',
            'wechat_payment.api_version' => 'v2',
            'wechat_payment.merchant_id' => '',
            'wechat_payment.notify_url' => '',
            'wechat_payment.api_key' => null,
        ]);
    }

    public function test_v2_settings_and_api_key_can_be_saved_in_two_steps(): void
    {
        $token = $this->loginAsSuperAdmin('wechat-payment-v2-owner');

        $this->withToken($token)->putJson('/api/v1/admin/wechat/settings/mini', [
            'driver' => 'wechat',
            'app_id' => 'wx1234567890abcdef',
            'timeout_seconds' => 8,
            'app_secret' => 'wechat-mini-secret-value',
            'reason' => '配置小程序 AppID 供支付场景使用。',
        ])->assertOk();

        $this->withToken($token)->putJson('/api/v1/admin/wechat-payment/settings', [
            'enabled' => true,
            'driver' => 'wechat',
            'api_version' => 'v2',
            'merchant_id' => '1524189611',
            'merchant_certificate_serial' => null,
            'notify_url' => 'https://rwsc.jxgxnxs.cn/api/v1/payment-notifications/wechat',
            'refund_notify_url' => null,
            'timeout_seconds' => 8,
            'reason' => '配置微信支付 V2 商户参数。',
        ])->assertOk()->assertJsonPath('data.api_version', 'v2');

        $this->withToken($token)->post('/api/v1/admin/wechat-payment/credentials', [
            'reason' => '填写微信支付 V2 APIKEY。',
            'api_key' => str_repeat('a', 32),
        ])->assertOk()
            ->assertJsonPath('data.api_key.configured', true)
            ->assertJsonPath('data.ready', true);
    }

    private function loginAsSuperAdmin(string $account): string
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
