<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Campus\Models\Campus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 校园门店模块门禁：关闭时门店浏览/入驻接口 403，capabilities 同步下发关闭，
 * 确保小程序审核期不露出餐饮点餐与商家入驻入口。
 */
class StoreModuleGateTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->campus = Campus::query()->create(['code' => 'store-gate', 'name' => '门店门禁校', 'status' => 'active']);
    }

    public function test_store_browse_is_blocked_and_capabilities_report_disabled(): void
    {
        $this->disableModules('module_store', 'module_store_apply');

        $headers = [
            'X-Campus-Id' => $this->campus->public_id,
            'X-Client-Platform' => 'wechat-mini',
            'X-Device-Id' => 'store-gate-device',
        ];

        $this->getJson('/api/v1/stores', $headers)
            ->assertForbidden()
            ->assertJsonPath('code', 'MODULE_DISABLED')
            ->assertJsonPath('details.module', 'module_store');

        $this->getJson('/api/v1/store-specials', $headers)
            ->assertForbidden()
            ->assertJsonPath('details.module', 'module_store');

        $caps = $this->getJson('/api/v1/client-capabilities', $headers)->assertOk();
        $this->assertFalse($caps->json('data.feature_flags.module_store'));
        $this->assertFalse($caps->json('data.feature_flags.module_store_apply'));
        $this->assertNotSame('', (string) $caps->json('data.module_placeholders.module_store.title'));
    }

    public function test_store_browse_recovers_after_module_enabled(): void
    {
        $this->enableModules('module_store');
        $this->disableModules('module_store_apply');

        $this->getJson('/api/v1/stores', [
            'X-Campus-Id' => $this->campus->public_id,
            'X-Client-Platform' => 'wechat-mini',
            'X-Device-Id' => 'store-gate-device',
        ])->assertOk();
    }

    public function test_store_apply_is_blocked_when_apply_module_disabled(): void
    {
        $this->enableModules('module_store');
        $this->disableModules('module_store_apply');
        $token = $this->login('13900000011');

        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'store-gate-user'];

        $this->withToken($token)->withHeaders($headers)->getJson('/api/v1/me/stores')
            ->assertForbidden()
            ->assertJsonPath('details.module', 'module_store_apply');

        $this->enableModules('module_store_apply');

        $this->withToken($token)->withHeaders($headers)->getJson('/api/v1/me/stores')->assertOk();
    }

    private function login(string $phone): string
    {
        $user = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'nickname' => '门店门禁用户'.$phone,
            'phone' => $phone,
            'phone_hash' => hash('sha256', $phone),
            'phone_verified_at' => now(),
            'campus_id' => $this->campus->id,
            'status' => 'active',
        ]);
        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_fingerprint_hash' => hash('sha256', 'store-gate-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'store-gate-refresh-'.$phone),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        return app(AccessTokenService::class)->issue($user, $session)['token'];
    }
}
