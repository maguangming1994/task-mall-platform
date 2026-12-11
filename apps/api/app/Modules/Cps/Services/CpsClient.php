<?php

namespace App\Modules\Cps\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * 云瞻开放平台 CPS 客户端。
 *
 * 签名规则：除 sign 外的参数按 key 的 ASCII 升序排列，数组按 JSON 参与签名，
 * 以 key=value 用 & 连接，首尾各拼接一次 app_secret，最后取 32 位小写 MD5。
 */
class CpsClient
{
    public function __construct(private readonly CpsSettingsService $settings) {}

    public function isMock(): bool
    {
        return $this->settings->effective()['mode'] === 'mock';
    }

    /** @return array<string, mixed> */
    public function businessList(): array
    {
        if ($this->isMock()) {
            return ['code' => 0, 'msg' => 'SUCCESS', 'data' => ['list' => $this->mockBusinesses()]];
        }

        return $this->post('/api/business/api-list');
    }

    /** @return array<string, mixed> */
    public function platformList(): array
    {
        if ($this->isMock()) {
            return ['code' => 0, 'msg' => 'SUCCESS', 'data' => ['list' => $this->mockBusinesses()]];
        }

        return $this->post('/api/business/platform-list');
    }

    /** @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function promotionLink(array $params): array
    {
        if ($this->isMock()) {
            $origin = (string) ($params['origin_url'] ?? $params['url'] ?? '');
            $biz = (string) ($params['biz'] ?? 'local_life');

            return [
                'code' => 0,
                'msg' => 'SUCCESS',
                'data' => [
                    'promotion_url' => 'https://cps.example.com/go?biz='.rawurlencode($biz).'&url='.rawurlencode($origin),
                    'link_type' => (string) ($params['link_type'] ?? 'h5'),
                ],
            ];
        }

        return $this->post('/api/api-list/promotion-link', $params);
    }

    /** @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function orderList(array $params): array
    {
        if ($this->isMock()) {
            return ['code' => 0, 'msg' => 'SUCCESS', 'data' => ['list' => $this->mockOrders()]];
        }

        return $this->post('/api/api-list/order_list', $params);
    }

    /** @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function settlementList(array $params): array
    {
        if ($this->isMock()) {
            return ['code' => 0, 'msg' => 'SUCCESS', 'data' => ['list' => $this->mockSettlements()]];
        }

        return $this->post('/api/api-list/order-settle-list', $params);
    }

    /** @return array{ok: bool, message: string, business_count: int} */
    public function testConnection(): array
    {
        $result = $this->businessList();
        $items = $this->items($result);

        return [
            'ok' => true,
            'message' => $this->isMock() ? '模拟模式连通正常。' : '云瞻接口连通正常。',
            'business_count' => count($items),
        ];
    }

    /**
     * 从统一响应中提取列表，兼容 data.list / data.data / 顶层 list。
     *
     * @param  array<string, mixed>  $response
     * @return array<int, array<string, mixed>>
     */
    public function items(array $response): array
    {
        $data = $response['data'] ?? [];
        $candidates = [
            is_array($data) ? ($data['list'] ?? null) : null,
            is_array($data) ? ($data['data'] ?? null) : null,
            $response['list'] ?? null,
            is_array($data) ? $data : null,
        ];
        foreach ($candidates as $candidate) {
            if (is_array($candidate) && array_is_list($candidate)) {
                return array_values(array_filter($candidate, 'is_array'));
            }
        }

        return [];
    }

    /** @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function post(string $path, array $params = []): array
    {
        $settings = $this->settings->effective();
        if (! $this->settings->ready()) {
            throw new RuntimeException('CPS 尚未启用或凭据不完整。');
        }

        $params = array_filter([...$params, 'app_key' => $settings['app_key']], static fn ($value) => $value !== null && $value !== '');
        $params['timestamp'] = time();
        $params['sign'] = self::sign($params, (string) $settings['app_secret']);

        $response = Http::baseUrl((string) $settings['base_url'])
            ->connectTimeout(5)
            ->timeout((int) $settings['timeout_seconds'])
            ->acceptJson()
            ->asForm()
            ->post($path, $params);

        $result = $response->json();
        if (! is_array($result)) {
            throw new RuntimeException('云瞻返回了非 JSON 应答（HTTP '.$response->status().'）。');
        }
        $code = $result['code'] ?? null;
        if ($response->failed() || ($result['status'] ?? true) === false || ! in_array($code, [0, '0', 200, '200', 'SUCCESS', 'success'], true)) {
            $message = (string) ($result['msg'] ?? $result['message'] ?? '请求失败');

            throw new RuntimeException('云瞻请求失败（HTTP '.$response->status().'）：'.mb_substr($message, 0, 300));
        }

        return $result;
    }

    /** @param array<string, mixed> $params */
    public static function sign(array $params, string $secret): string
    {
        unset($params['sign']);
        ksort($params);
        $pairs = [];
        foreach ($params as $key => $value) {
            if (is_array($value)) {
                $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            $pairs[] = $key.'='.(string) $value;
        }

        return md5($secret.implode('&', $pairs).$secret);
    }

    /** @return array<int, array<string, mixed>> */
    private function mockBusinesses(): array
    {
        return [
            ['id' => 'meituan_takeout', 'name' => '美团外卖', 'type' => 'takeout', 'group' => '本地生活'],
            ['id' => 'eleme_takeout', 'name' => '饿了么', 'type' => 'takeout', 'group' => '本地生活'],
            ['id' => 'taobao', 'name' => '淘宝', 'type' => 'ecommerce', 'group' => '电商'],
            ['id' => 'jd', 'name' => '京东', 'type' => 'ecommerce', 'group' => '电商'],
            ['id' => 'pdd', 'name' => '拼多多', 'type' => 'ecommerce', 'group' => '电商'],
            ['id' => 'douyin', 'name' => '抖音', 'type' => 'ecommerce', 'group' => '电商'],
            ['id' => 'vip', 'name' => '唯品会', 'type' => 'ecommerce', 'group' => '电商'],
            ['id' => 'didi', 'name' => '滴滴出行', 'type' => 'trip', 'group' => '出行'],
            ['id' => 'tongcheng', 'name' => '同程旅行', 'type' => 'trip', 'group' => '出行'],
            ['id' => 'local_life', 'name' => '本地生活', 'type' => 'local', 'group' => '本地生活'],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function mockOrders(): array
    {
        $today = now()->format('Ymd');
        $rows = [];
        for ($i = 1; $i <= 12; $i++) {
            $biz = $this->mockBusinesses()[$i % 10];
            $paid = 1990 + $i * 370;
            $rows[] = [
                'order_no' => 'MOCK'.$today.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'biz' => $biz['id'],
                'platform' => $biz['name'],
                'title' => $biz['name'].'推广订单 '.$i,
                'paid_amount' => $paid / 100,
                'commission' => round($paid * 0.08, 2) / 100,
                'settle_status' => $i % 3 === 0 ? 'settled' : 'pending',
                'status' => 'paid',
                'order_time' => now()->subHours($i)->toDateTimeString(),
            ];
        }

        return $rows;
    }

    /** @return array<int, array<string, mixed>> */
    private function mockSettlements(): array
    {
        $rows = [];
        for ($i = 1; $i <= 4; $i++) {
            $rows[] = [
                'settlement_no' => 'SETTLE'.now()->format('Ym').str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'platform' => '云瞻 CPS',
                'order_count' => 10 * $i,
                'amount' => 128.5 * $i,
                'status' => $i <= 2 ? 'settled' : 'pending',
                'settled_at' => $i <= 2 ? now()->subDays($i)->toDateTimeString() : null,
            ];
        }

        return $rows;
    }
}
