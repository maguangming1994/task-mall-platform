<?php

namespace App\Modules\Yunlaba\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * 云喇叭高校聚合配送开放平台客户端（真实协议）。
 *
 * 所有接口统一调用 POST /shop/message/open，通过 cmd 字段区分业务类型。
 * 协议版本 v1.0，Content-Type 为 application/x-www-form-urlencoded。
 * 签名规则：对 body/cmd/source/timestamp/version 按字典序排序后
 * 以 key=value 直接拼接（不 URL 编码），末尾直接拼接 app_secret，再做 MD5 并转大写。
 */
class YunlabaClient
{
    private const API_PATH = '/shop/message/open';

    private const VERSION = 'v1.0';

    public function __construct(private readonly YunlabaSettingsService $settings) {}

    /** @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function bindStore(array $payload): array
    {
        return $this->call('shop.bind.msg', $payload);
    }

    /** @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createOrder(array $payload, ?string $traceId = null): array
    {
        return $this->call('order.create', $payload, $traceId);
    }

    /** @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function urgeOrder(array $payload, ?string $traceId = null): array
    {
        return $this->call('order.remind.push', $payload, $traceId);
    }

    /** @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function cancelOrder(array $payload, ?string $traceId = null): array
    {
        return $this->call('order.cancel.push', $payload, $traceId);
    }

    /** @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function changeStore(array $payload): array
    {
        return $this->call('shop.change.push', $payload);
    }

    /**
     * 校验回调签名。
     *
     * 官方 v1.0 口径：只对 body/cmd/source/timestamp/version 五个顶层字段排序后签名。
     * 兼容部分回调会额外携带 traceId 等字段并参与全字段签名的实现，两种口径都接受，
     * 返回命中的口径，便于在真实回调接入后确认。
     *
     * @param  array<string, mixed>  $payload
     * @return array{valid: bool, scheme: string|null}
     */
    public function callbackSignatureValidation(array $payload): array
    {
        $signature = strtoupper(trim((string) ($payload['sign'] ?? '')));
        $secret = (string) $this->settings->effective()['app_secret'];
        if ($signature === '' || $secret === '') {
            return ['valid' => false, 'scheme' => null];
        }

        $documented = array_intersect_key($payload, array_flip(['body', 'cmd', 'source', 'timestamp', 'version']));
        $all = $payload;
        unset($all['sign']);
        $schemes = ['documented' => $documented, 'all' => $all];
        foreach ($schemes as $scheme => $params) {
            if ($params !== [] && hash_equals($this->signature($params, $secret), $signature)) {
                return ['valid' => true, 'scheme' => $scheme];
            }
        }

        return ['valid' => false, 'scheme' => null];
    }

    /** @param array<string, mixed> $payload */
    public function callbackSignatureIsValid(array $payload): bool
    {
        return $this->callbackSignatureValidation($payload)['valid'];
    }

    /** @param array<string, mixed> $response */
    public function externalShopId(array $response, string $fallback): string
    {
        $body = is_array($response['body'] ?? null) ? $response['body'] : [];

        return trim((string) ($body['shop_id'] ?? $body['shopId'] ?? $response['shop_id'] ?? $fallback)) ?: $fallback;
    }

    /** @param array<string, mixed> $response */
    public function externalOrderNo(array $response, string $fallback): string
    {
        $body = is_array($response['body'] ?? null) ? $response['body'] : [];

        return trim((string) ($body['order_id'] ?? $response['order_id'] ?? $fallback)) ?: $fallback;
    }

    /**
     * @param  array<string, mixed>  $business
     * @return array<string, mixed>
     */
    private function call(string $cmd, array $business, ?string $traceId = null): array
    {
        $settings = $this->settings->effective();
        if (! $this->settings->ready()) {
            throw new RuntimeException('云喇叭尚未启用或凭据不完整。');
        }

        $timestamp = (string) time();
        $body = json_encode($business, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $source = (string) $settings['source'];

        $sign = $this->signature([
            'body' => $body,
            'cmd' => $cmd,
            'source' => $source,
            'timestamp' => $timestamp,
            'version' => self::VERSION,
        ], (string) $settings['app_secret']);

        $request = Http::baseUrl((string) $settings['base_url'])
            ->connectTimeout(5)
            ->timeout((int) $settings['timeout_seconds'])
            ->acceptJson()
            ->asForm();
        if (filled($traceId)) {
            // 与 push.ErrorCallback 的 traceId 对应，用于异步异常回写。
            $request = $request->withHeaders(['traceId' => $traceId]);
        }
        $response = $request->post(self::API_PATH, [
            'source' => $source,
            'cmd' => $cmd,
            'version' => self::VERSION,
            'timestamp' => $timestamp,
            'body' => $body,
            'sign' => $sign,
        ]);
        $result = $response->json();
        if (! is_array($result)) {
            throw new RuntimeException('云喇叭返回了非 JSON 应答（HTTP '.$response->status().'）。');
        }
        if ($response->failed() || ! $this->successful($result)) {
            $body = is_array($result['body'] ?? null) ? $result['body'] : [];
            $message = (string) ($body['errMsg'] ?? $result['message'] ?? $result['msg'] ?? '请求失败');

            throw new RuntimeException('云喇叭请求失败（HTTP '.$response->status().'）：'.mb_substr($message, 0, 300));
        }

        return $result;
    }

    /**
     * v2.0 签名：对 body/cmd/source/timestamp/version 按字典序排序，
     * 以 key=value 直接拼接（不做 URL 编码），& 连接，末尾直接拼接 secret，MD5 转大写。
     *
     * @param  array<string, mixed>  $params
     */
    private function signature(array $params, string $secret): string
    {
        unset($params['sign']);
        ksort($params);
        $canonical = implode('&', array_map(
            static fn (string $key, mixed $value): string => $key.'='.(string) $value,
            array_keys($params),
            array_values($params),
        ));

        return strtoupper(md5($canonical.$secret));
    }

    /** @param array<string, mixed> $response */
    private function successful(array $response): bool
    {
        $body = is_array($response['body'] ?? null) ? $response['body'] : null;
        if ($body === null) {
            // 兼容旧 mock 结构：顶层 code
            if (! array_key_exists('code', $response)) {
                return true;
            }

            return in_array($response['code'], [0, 200, '0', '200', 'SUCCESS', 'success'], true);
        }

        $code = $body['code'] ?? null;

        return in_array($code, [0, '0', 200, '200', 'SUCCESS', 'success'], true);
    }
}
