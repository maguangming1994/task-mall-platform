<?php

namespace Tests\Feature;

use App\Modules\Auth\Services\WechatOfficialAccountMenuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class WechatOfficialAccountMenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'wechat_auth.driver' => 'wechat',
            'wechat_auth.official_account.app_id' => 'wx1234567890abcdef',
            'wechat_auth.official_account.app_secret' => 'test-app-secret',
        ]);
    }

    public function test_publish_menu_sends_raw_utf8_json_instead_of_unicode_escapes(): void
    {
        Http::fake([
            'api.weixin.qq.com/cgi-bin/token*' => Http::response(['access_token' => 'token-123', 'expires_in' => 7200]),
            'api.weixin.qq.com/cgi-bin/menu/create*' => Http::response(['errcode' => 0, 'errmsg' => 'ok']),
            'api.weixin.qq.com/cgi-bin/menu/get*' => Http::response(['menu' => ['button' => []]]),
        ]);

        app(WechatOfficialAccountMenuService::class)->publish();

        Http::assertSent(function (Request $request): bool {
            if (! str_contains($request->url(), '/cgi-bin/menu/create')) {
                return false;
            }

            $body = $request->body();

            // 微信拒绝 \uxxxx 转义（errcode 40033），中文菜单名必须以原始 UTF-8 发送。
            return str_contains($body, '逛逛')
                && str_contains($body, '做任务')
                && ! str_contains($body, '\\u')
                && $request->hasHeader('Content-Type', 'application/json');
        });
    }

    public function test_publish_menu_surfaces_wechat_error_code_and_message(): void
    {
        Http::fake([
            'api.weixin.qq.com/cgi-bin/token*' => Http::response(['access_token' => 'token-123', 'expires_in' => 7200]),
            'api.weixin.qq.com/cgi-bin/menu/create*' => Http::response(['errcode' => 40033, 'errmsg' => 'invalid request character']),
        ]);

        try {
            app(WechatOfficialAccountMenuService::class)->publish();
            $this->fail('微信返回 40033 时应抛出异常。');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('40033', $exception->getMessage());
            $this->assertStringContainsString('invalid request character', $exception->getMessage());
        }
    }
}
