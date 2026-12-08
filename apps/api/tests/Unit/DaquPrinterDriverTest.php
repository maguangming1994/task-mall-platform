<?php

namespace Tests\Unit;

use App\Modules\ExpressPickup\Models\CampusPrinter;
use App\Modules\ExpressPickup\Printers\DaquPrinterDriver;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class DaquPrinterDriverTest extends TestCase
{
    public function test_print_sends_signed_json_request(): void
    {
        Http::fake(['https://api.trenditiot.com/openapi/print' => Http::response(['code' => 0, 'message' => 'ok'])]);

        (new DaquPrinterDriver)->print($this->printer(), '<C>门店小票</C>');

        Http::assertSent(function (Request $request): bool {
            $appid = $request->header('appid')[0] ?? '';
            $uid = $request->header('uid')[0] ?? '';
            $stime = $request->header('stime')[0] ?? '';
            $body = $request->body();
            $payload = json_decode($body, true);

            return $request->url() === 'https://api.trenditiot.com/openapi/print'
                && $appid === 'daqu-appid'
                && $uid !== ''
                && ($request->header('sign')[0] ?? '') === md5($uid.$appid.$stime.'daqu-appsecret'.$body)
                && ($payload['sn'] ?? null) === 'DAQU-SN-0001'
                && ($payload['content'] ?? null) === '<C>门店小票</C>'
                && (int) ($payload['copies'] ?? 0) === 1;
        });
    }

    public function test_print_throws_when_vendor_returns_error(): void
    {
        Http::fake(['https://api.trenditiot.com/openapi/print' => Http::response(['code' => 1419, 'message' => '请求过快'])]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('请求过快');
        (new DaquPrinterDriver)->print($this->printer(), '内容');
    }

    public function test_status_reports_online_and_idle(): void
    {
        Http::fake([
            'https://api.trenditiot.com/openapi/getDeviceStatus' => Http::response([
                'code' => 0,
                'message' => 'ok',
                'data' => ['onlineStatus' => 1, 'workStatus' => 0, 'workStatusDesc' => '空闲', 'queueSize' => 2],
            ]),
        ]);

        $result = (new DaquPrinterDriver)->test($this->printer());

        $this->assertTrue($result['ok']);
        $this->assertStringContainsString('空闲', $result['message']);
        $this->assertStringContainsString('2', $result['message']);
    }

    public function test_status_reports_offline(): void
    {
        Http::fake([
            'https://api.trenditiot.com/openapi/getDeviceStatus' => Http::response([
                'code' => 0,
                'message' => 'ok',
                'data' => ['onlineStatus' => 0, 'workStatus' => -1, 'workStatusDesc' => '无状态', 'queueSize' => 0],
            ]),
        ]);

        $result = (new DaquPrinterDriver)->test($this->printer());

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('离线', $result['message']);
    }

    public function test_missing_credentials_fail_fast_without_http(): void
    {
        Http::fake();
        $printer = $this->printer();
        $printer->setSecret(null);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('大趋打印机缺少 APPID 或 APPKEY。');
        (new DaquPrinterDriver)->print($printer, '内容');
    }

    private function printer(): CampusPrinter
    {
        $printer = new CampusPrinter([
            'name' => '测试大趋',
            'vendor' => CampusPrinter::VENDOR_DAQU,
            'sn' => 'DAQU-SN-0001',
            'username' => 'daqu-appid',
            'paper_width' => 58,
        ]);
        $printer->setSecret('daqu-appsecret');

        return $printer;
    }
}
