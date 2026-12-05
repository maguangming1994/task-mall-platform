<?php

namespace Tests\Feature;

use App\Modules\Yunlaba\Services\YunlabaSettingsService;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * 真实 API 联调测试。
 *
 * 由环境变量 YUNLABA_LIVE_SHOP_ID 门控：
 *  - 未配置或云喇叭凭据不完整 → 自动 markTestSkipped，不报错（TR-4.1）。
 *  - 已配置 → 运行 yunlaba:health-check，断言最小链路成功且输出不含密钥（TR-4.2）。
 *
 * 切勿在 CI 或提交中配置真实值；仅本地联调时在 .env 设置。
 */
class YunlabaLiveApiTest extends TestCase
{
    public function test_live_connectivity_runs_when_credentials_configured(): void
    {
        $shopId = trim((string) env('YUNLABA_LIVE_SHOP_ID', ''));
        if ($shopId === '') {
            $this->markTestSkipped('YUNLABA_LIVE_SHOP_ID 未配置，跳过真实 API 联调测试。');
        }
        if (! app(YunlabaSettingsService::class)->ready()) {
            $this->markTestSkipped('云喇叭凭据不完整（source/app_id/app_secret），跳过真实 API 联调测试。');
        }

        $exit = Artisan::call('yunlaba:health-check', ['--shop' => $shopId]);
        $output = Artisan::output();

        $this->assertSame(0, $exit, "health-check 未成功：\n".$output);
        $this->assertStringContainsString('shop.bind.msg 调用成功', $output);
        $this->assertStringContainsString('order.create 调用成功', $output);

        // TR-4.2 输出不得包含密钥明文
        $secret = (string) app(YunlabaSettingsService::class)->effective()['app_secret'];
        if ($secret !== '') {
            $this->assertStringNotContainsString($secret, $output);
        }
    }
}
