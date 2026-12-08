<?php

namespace App\Modules\ExpressPickup\Printers;

use App\Modules\ExpressPickup\Models\CampusPrinter;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * 商鹏智能云打印开放平台。
 *
 * 文档：https://www.spyun.net.cn/open/index.html
 * 公共参数 appid、timestamp、sign；签名规则为参数按参数名 ASCII 升序拼接后
 * 追加 &appsecret={secret}，MD5 后转大写。
 */
class ShangpengPrinterDriver implements PrinterDriver
{
    private const BASE_URL = 'https://open.spyun.net/v1/';

    public function vendor(): string
    {
        return CampusPrinter::VENDOR_SHANGPENG;
    }

    public function print(PrinterTarget $printer, string $content): void
    {
        $result = $this->call($printer, 'POST', 'printer/print', [
            'sn' => $printer->sn(),
            'content' => $content,
            'times' => 1,
        ]);

        if ((int) ($result['errorcode'] ?? -1) !== 0) {
            throw new RuntimeException('商鹏打印失败：'.$this->errorMessage($result));
        }
    }

    public function test(PrinterTarget $printer): array
    {
        try {
            $result = $this->call($printer, 'GET', 'printer/info', ['sn' => $printer->sn()]);
            if ((int) ($result['errorcode'] ?? -1) !== 0) {
                return ['ok' => false, 'message' => $this->errorMessage($result)];
            }

            $online = (int) ($result['online'] ?? 0) === 1;
            $normal = (int) ($result['status'] ?? 1) === 0;
            $queue = max(0, (int) ($result['sqsnum'] ?? 0));

            return [
                'ok' => $online && $normal,
                'message' => $online
                    ? ($normal ? '设备在线，状态正常' : '设备在线，状态异常').'，待打印 '.$queue.' 单'
                    : '设备离线',
            ];
        } catch (Throwable $exception) {
            return ['ok' => false, 'message' => $exception->getMessage()];
        }
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function call(PrinterTarget $printer, string $method, string $action, array $params): array
    {
        $appid = (string) ($printer->username() ?? '');
        $appsecret = $printer->secret();
        if ($appid === '' || $appsecret === null || $appsecret === '') {
            throw new RuntimeException('商鹏打印机缺少 APPID 或 APPSECRET。');
        }
        if ($printer->sn() === '') {
            throw new RuntimeException('商鹏打印机缺少设备编号 SN。');
        }

        $params = array_filter(array_merge([
            'appid' => $appid,
            'timestamp' => time(),
        ], $params), fn ($value): bool => $value !== null && $value !== '');
        $params['sign'] = $this->sign($params, $appsecret);

        $url = self::BASE_URL.$action;
        $response = strtoupper($method) === 'GET'
            ? Http::timeout(15)->get($url, $params)
            : Http::asForm()->timeout(15)->post($url, $params);

        if (! $response->successful()) {
            throw new RuntimeException('商鹏接口请求失败：HTTP '.$response->status());
        }
        $json = $response->json();
        if (! is_array($json) || ! is_numeric($json['errorcode'] ?? null)) {
            throw new RuntimeException('商鹏接口返回格式异常。');
        }

        return $json;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function sign(array $params, string $appsecret): string
    {
        unset($params['sign']);
        ksort($params, SORT_STRING);

        $pairs = [];
        foreach ($params as $key => $value) {
            if (is_array($value) || $value === null || $value === '') {
                continue;
            }
            $pairs[] = $key.'='.$value;
        }

        return strtoupper(md5(implode('&', $pairs).'&appsecret='.$appsecret));
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function errorMessage(array $result): string
    {
        return (string) ($result['msg'] ?? $result['message'] ?? '错误码 '.$result['errorcode']);
    }
}
