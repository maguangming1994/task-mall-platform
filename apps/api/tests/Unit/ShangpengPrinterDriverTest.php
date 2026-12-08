<?php

namespace Tests\Unit;

use App\Modules\ExpressPickup\Models\CampusPrinter;
use App\Modules\ExpressPickup\Printers\ShangpengPrinterDriver;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class ShangpengPrinterDriverTest extends TestCase
{
    public function test_print_sends_signed_form_request(): void
    {
        Http::fake(['https://open.spyun.net/v1/printer/print' => Http::response(['errorcode' => 0])]);

        (new ShangpengPrinterDriver)->print($this->printer(), '<C>门店小票</C>');

        Http::assertSent(function (Request $request): bool {
            $data = $request->data();
            $sign = $data['sign'] ?? '';
            unset($data['sign']);
            ksort($data, SORT_STRING);

            $pairs = [];
            foreach ($data as $key => $value) {
                $pairs[] = $key.'='.$value;
            }
            $expected = strtoupper(md5(implode('&', $pairs).'&appsecret=shangpeng-secret'));

            return $request->url() === 'https://open.spyun.net/v1/printer/print'
                && $request->method() === 'POST'
                && ($data['appid'] ?? null) === 'shangpeng-appid'
                && ($data['sn'] ?? null) === 'SP-SN-0001'
                && ($data['content'] ?? null) === '<C>门店小票</C>'
                && (string) ($data['times'] ?? '') === '1'
                && $sign === $expected;
        });
    }

    public function test_print_throws_when_vendor_returns_error(): void
    {
        Http::fake(['https://open.spyun.net/v1/printer/print' => Http::response(['errorcode' => 1001, 'msg' => '设备离线'])]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('设备离线');
        (new ShangpengPrinterDriver)->print($this->printer(), '内容');
    }

    public function test_status_reports_online_and_normal(): void
    {
        Http::fake([
            'https://open.spyun.net/v1/printer/info*' => Http::response([
                'errorcode' => 0,
                'online' => 1,
                'status' => 0,
                'sqsnum' => 3,
            ]),
        ]);

        $result = (new ShangpengPrinterDriver)->test($this->printer());

        $this->assertTrue($result['ok']);
        $this->assertStringContainsString('正常', $result['message']);
        $this->assertStringContainsString('3', $result['message']);
    }

    public function test_status_reports_offline(): void
    {
        Http::fake([
            'https://open.spyun.net/v1/printer/info*' => Http::response([
                'errorcode' => 0,
                'online' => 0,
                'status' => 1,
                'sqsnum' => 0,
            ]),
        ]);

        $result = (new ShangpengPrinterDriver)->test($this->printer());

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('离线', $result['message']);
    }

    public function test_missing_credentials_fail_fast_without_http(): void
    {
        Http::fake();
        $printer = $this->printer();
        $printer->setSecret(null);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('商鹏打印机缺少 APPID 或 APPSECRET。');
        (new ShangpengPrinterDriver)->print($printer, '内容');
    }

    private function printer(): CampusPrinter
    {
        $printer = new CampusPrinter([
            'name' => '测试商鹏',
            'vendor' => CampusPrinter::VENDOR_SHANGPENG,
            'sn' => 'SP-SN-0001',
            'username' => 'shangpeng-appid',
            'paper_width' => 58,
        ]);
        $printer->setSecret('shangpeng-secret');

        return $printer;
    }
}
