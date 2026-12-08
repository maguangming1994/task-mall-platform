<?php

namespace App\Modules\ExpressPickup\Printers;

use App\Modules\ExpressPickup\Models\CampusPrinter;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * 大趋智能 IoT 开放平台云打印。
 *
 * 文档：https://doc.trenditiot.com/docs/start
 * 公共请求头：appid、uid（请求唯一 ID）、stime（秒级时间戳）、
 * sign = md5(uid + appid + stime + appsecret + 请求体 JSON)。
 */
class DaquPrinterDriver implements PrinterDriver
{
    private const BASE_URL = 'https://api.trenditiot.com';

    private const MAX_CONTENT_BYTES = 20000;

    public function vendor(): string
    {
        return CampusPrinter::VENDOR_DAQU;
    }

    public function print(PrinterTarget $printer, string $content): void
    {
        $result = $this->call($printer, '/openapi/print', [
            'sn' => $printer->sn(),
            'content' => mb_strcut($content, 0, self::MAX_CONTENT_BYTES, 'UTF-8'),
            'copies' => 1,
        ]);

        if ((int) ($result['code'] ?? -1) !== 0) {
            throw new RuntimeException('大趋打印失败：'.(string) ($result['message'] ?? '未知错误'));
        }
    }

    public function test(PrinterTarget $printer): array
    {
        try {
            $result = $this->call($printer, '/openapi/getDeviceStatus', ['sn' => $printer->sn()]);
            if ((int) ($result['code'] ?? -1) !== 0) {
                return ['ok' => false, 'message' => (string) ($result['message'] ?? '设备状态查询失败')];
            }

            $data = is_array($result['data'] ?? null) ? $result['data'] : [];
            $online = (int) ($data['onlineStatus'] ?? 0) === 1;
            $idle = (int) ($data['workStatus'] ?? -1) === 0;
            $queue = max(0, (int) ($data['queueSize'] ?? 0));

            return [
                'ok' => $online && $idle,
                'message' => $online
                    ? ($idle ? '设备在线，状态空闲' : '设备在线，状态：'.(string) ($data['workStatusDesc'] ?? '未知')).'，待打印 '.$queue.' 单'
                    : '设备离线',
            ];
        } catch (Throwable $exception) {
            return ['ok' => false, 'message' => $exception->getMessage()];
        }
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function call(PrinterTarget $printer, string $path, array $body): array
    {
        $appid = (string) ($printer->username() ?? '');
        $appsecret = $printer->secret();
        if ($appid === '' || $appsecret === null || $appsecret === '') {
            throw new RuntimeException('大趋打印机缺少 APPID 或 APPKEY。');
        }
        if ($printer->sn() === '') {
            throw new RuntimeException('大趋打印机缺少设备编号 SN。');
        }

        $uid = (string) Str::uuid();
        $stime = (string) time();
        $bodyJson = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($bodyJson === false) {
            throw new RuntimeException('大趋打印内容编码失败。');
        }

        $response = Http::withHeaders([
            'Content-Type' => 'application/json;charset=UTF-8',
            'appid' => $appid,
            'uid' => $uid,
            'stime' => $stime,
            'sign' => md5($uid.$appid.$stime.$appsecret.$bodyJson),
        ])->withBody($bodyJson, 'application/json;charset=UTF-8')->timeout(15)->post(self::BASE_URL.$path);

        if (! $response->successful()) {
            throw new RuntimeException('大趋接口请求失败：HTTP '.$response->status());
        }
        $json = $response->json();
        if (! is_array($json)) {
            throw new RuntimeException('大趋接口返回格式异常。');
        }

        return $json;
    }
}
