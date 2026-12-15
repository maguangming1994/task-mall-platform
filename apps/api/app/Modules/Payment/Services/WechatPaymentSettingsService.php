<?php

namespace App\Modules\Payment\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Auth\Services\WechatProviderSettingsService;
use App\Modules\Payment\Models\WechatPaymentCredential;
use App\Modules\Settings\Services\SystemSettingService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class WechatPaymentSettingsService
{
    public const SETTING_KEY = 'payment.wechat';

    private const SECRET_FIELDS = ['api_key', 'api_v3_key', 'merchant_certificate', 'merchant_private_key', 'platform_certificate'];

    /** @var array<string,mixed>|null */
    private ?array $effectiveCache = null;

    public function __construct(
        private readonly SystemSettingService $systemSettings,
        private readonly WechatProviderSettingsService $wechatSettings,
    ) {}

    /** @return array<string, mixed> */
    public function effective(): array
    {
        if ($this->effectiveCache !== null) {
            return $this->effectiveCache;
        }
        $configuration = $this->resolvedConfiguration()['configuration'];
        $credentials = $this->resolvedCredentials();

        return $this->effectiveCache = [
            ...$configuration,
            ...$credentials,
            'mini_app_id' => $this->wechatSettings->effective('mini')['app_id'],
            'official_account_app_id' => $this->wechatSettings->effective('official_account')['app_id'],
        ];
    }

    /** @return array<string, mixed> */
    public function snapshot(): array
    {
        $configuration = $this->effective();
        $record = WechatPaymentCredential::query()->where('provider', 'wechat_pay_v3')->first();
        $environment = $this->environmentCredentials();
        $secretStates = [];
        foreach (self::SECRET_FIELDS as $field) {
            $stored = $this->storedValue($record, $field);
            $fallback = $environment[$field];
            $value = filled($stored) ? $stored : $fallback;
            $secretStates[$field] = [
                'configured' => filled($value),
                'masked' => in_array($field, ['api_key', 'api_v3_key'], true) ? $this->mask($value) : null,
                'source' => filled($stored) ? 'backend' : (filled($fallback) ? 'env' : 'none'),
            ];
        }

        return [
            'enabled' => (bool) ($configuration['enabled'] ?? true),
            'driver' => $configuration['driver'],
            'api_version' => $configuration['api_version'],
            'merchant_id' => $configuration['merchant_id'],
            'merchant_certificate_serial' => $configuration['merchant_certificate_serial'],
            'notify_url' => $configuration['notify_url'],
            'refund_notify_url' => $configuration['refund_notify_url'],
            'timeout_seconds' => $configuration['timeout_seconds'],
            'api_key' => $secretStates['api_key'],
            'api_v3_key' => $secretStates['api_v3_key'],
            'merchant_certificate' => $secretStates['merchant_certificate'],
            'merchant_private_key' => $secretStates['merchant_private_key'],
            'platform_certificate' => $secretStates['platform_certificate'],
            // 场景 AppID 绑定：自动取自小程序/公众号配置，无需重复填写。
            'mini_app_id' => (string) ($configuration['mini_app_id'] ?? ''),
            'official_account_app_id' => (string) ($configuration['official_account_app_id'] ?? ''),
            'ready' => $this->isReady($configuration),
            'last_tested_at' => $record?->last_tested_at?->toIso8601String(),
            'last_test_status' => $record?->last_test_status,
            'last_test_message' => $record?->last_test_message,
        ];
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function buildSettings(array $input): array
    {
        $fields = ['enabled', 'driver', 'api_version', 'merchant_id', 'merchant_certificate_serial', 'notify_url', 'refund_notify_url', 'timeout_seconds'];
        $unknown = array_diff(array_keys($input), $fields);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['settings' => '包含不支持的微信支付配置字段。']);
        }
        $current = Arr::only($this->effective(), $fields);
        foreach ($fields as $field) {
            if (array_key_exists($field, $input)) {
                $current[$field] = $input[$field];
            }
        }

        return $this->validateSettings($current);
    }

    /** @param array<string, mixed> $settings
     * @param  array<string, mixed>  $credentials
     * @return array<string, mixed>
     */
    public function update(array $settings, array $credentials, string $reason, AdminUser $actor): array
    {
        $settings = $this->validateSettings($settings);
        $credentials = Arr::only($credentials, self::SECRET_FIELDS);
        $this->validateCredentials($credentials);
        $previous = $this->effective();

        DB::transaction(function () use ($settings, $credentials, $reason, $actor): void {
            $this->systemSettings->saveDraft(self::SETTING_KEY, $settings, $reason, $actor);
            $this->systemSettings->publish(self::SETTING_KEY, $actor);
            if ($credentials !== []) {
                $record = WechatPaymentCredential::query()->firstOrNew(['provider' => 'wechat_pay_v3']);
                foreach (self::SECRET_FIELDS as $field) {
                    if (array_key_exists($field, $credentials)) {
                        $record->{$field} = $this->nullableString($credentials[$field]);
                    }
                }
                $record->save();
            }
        });
        $this->effectiveCache = null;
        $this->closeStalePayments($previous, $settings, $credentials);

        return $this->snapshot();
    }

    /**
     * 商户号、接口版本、回调地址或签名密钥变化后，旧支付单里的 prepay_id 与签名会失效，
     * 继续复用会导致小程序调起失败且没有提示，因此保存后直接作废旧单，让用户重新下单。
     */
    private function closeStalePayments(array $previous, array $settings, array $credentials): void
    {
        $changed = array_intersect_key($credentials, array_flip(['api_key', 'api_v3_key', 'merchant_private_key'])) !== [];
        foreach (['driver', 'api_version', 'merchant_id', 'notify_url'] as $field) {
            if (($previous[$field] ?? null) !== ($settings[$field] ?? null)) {
                $changed = true;
                break;
            }
        }
        if (! $changed) {
            return;
        }
        try {
            app(PaymentService::class)->closePendingForChannel('wechat');
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** @return array{accepted:bool,tested_at:string,message:string} */
    public function test(): array
    {
        $config = $this->effective();
        if (! $this->isReady($config)) {
            throw ValidationException::withMessages(['payment' => '请先完整保存微信支付商户参数、密钥和证书。']);
        }
        $record = WechatPaymentCredential::query()->firstOrNew(['provider' => 'wechat_pay_v3']);
        try {
            if (($config['api_version'] ?? 'v3') === 'v2') {
                $this->testV2Credentials($config);
            } else {
                $this->testV3Credentials($config);
            }
        } catch (ConnectionException|RuntimeException $exception) {
            report($exception);
            $message = ($config['api_version'] ?? 'v3') === 'v2'
                ? '微信支付 V2 连接测试失败，请检查商户号、APIKEY 与 AppID 绑定。'
                : '微信支付连接测试失败，请检查商户号、证书序列号、私钥和平台权限。';
            $this->recordTest($record, 'failed', $message);
            throw ValidationException::withMessages(['payment' => $message]);
        }
        $message = '微信支付商户接口验证通过。';
        $this->recordTest($record, 'success', $message);

        return ['accepted' => true, 'tested_at' => now()->toIso8601String(), 'message' => $message];
    }

    /** @param array<string,mixed> $config */
    private function testV3Credentials(array $config): void
    {
        $path = '/v3/certificates';
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(12));
        $messageToSign = "GET\n{$path}\n{$timestamp}\n{$nonce}\n\n";
        if (! openssl_sign($messageToSign, $signature, (string) $config['merchant_private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The merchant private key cannot sign.');
        }
        $authorization = sprintf(
            'WECHATPAY2-SHA256-RSA2048 mchid="%s",nonce_str="%s",timestamp="%s",serial_no="%s",signature="%s"',
            $config['merchant_id'], $nonce, $timestamp, $config['merchant_certificate_serial'], base64_encode($signature),
        );
        $response = Http::acceptJson()->withHeaders(['Authorization' => $authorization, 'User-Agent' => 'task-mall-api/1.0'])
            ->timeout((int) $config['timeout_seconds'])->get('https://api.mch.weixin.qq.com'.$path);
        if (! $response->successful()) {
            throw new RuntimeException('Wechat Pay rejected the credentials.');
        }
    }

    /** @param array<string,mixed> $config */
    private function testV2Credentials(array $config): void
    {
        $appId = (string) ($config['mini_app_id'] ?: $config['official_account_app_id']);
        if ($appId === '') {
            throw new RuntimeException('Missing WeChat AppID.');
        }
        $params = [
            'appid' => $appId,
            'mch_id' => (string) $config['merchant_id'],
            'nonce_str' => bin2hex(random_bytes(12)),
            'out_trade_no' => 'TEST'.now()->format('YmdHis').random_int(1000, 9999),
        ];
        $params['sign'] = $this->v2Sign($params, (string) $config['api_key']);
        $response = Http::timeout((int) $config['timeout_seconds'])
            ->withBody($this->v2Xml($params), 'text/xml')
            ->post('https://api.mch.weixin.qq.com/pay/orderquery');
        if (! $response->successful()) {
            throw new RuntimeException('Wechat Pay rejected the request.');
        }
        $data = $this->v2XmlArray($response->body());
        if (($data['return_code'] ?? '') !== 'SUCCESS') {
            throw new RuntimeException((string) ($data['return_msg'] ?? 'Wechat Pay rejected the credentials.'));
        }
        // 订单不存在也说明商户号与 APIKEY 已被渠道接受；签名错误会返回 FAIL。
        if (($data['result_code'] ?? '') !== 'SUCCESS' && ($data['err_code'] ?? '') !== 'ORDERNOTEXIST') {
            throw new RuntimeException((string) ($data['err_code_des'] ?? 'Wechat Pay rejected the credentials.'));
        }
    }

    /** @return array{configuration:array<string,mixed>,source:string} */
    private function resolvedConfiguration(): array
    {
        $environment = [
            'enabled' => filter_var(config('wechat_payment.enabled', true), FILTER_VALIDATE_BOOLEAN),
            'driver' => (string) config('wechat_payment.driver', 'local'),
            'api_version' => (string) config('wechat_payment.api_version', 'v3'),
            'merchant_id' => (string) config('wechat_payment.merchant_id', ''),
            'merchant_certificate_serial' => (string) config('wechat_payment.merchant_certificate_serial', ''),
            'notify_url' => (string) config('wechat_payment.notify_url', ''),
            'refund_notify_url' => (string) config('wechat_payment.refund_notify_url', ''),
            'timeout_seconds' => max(1, min(30, (int) config('wechat_payment.timeout_seconds', 8))),
        ];
        try {
            $reading = $this->systemSettings->read(self::SETTING_KEY);
            if ($reading['source'] === 'published' && is_array($reading['value'])) {
                return ['configuration' => array_replace($environment, $reading['value']), 'source' => 'backend'];
            }
        } catch (Throwable) {
            // Environment configuration remains the compatibility fallback.
        }

        return ['configuration' => $environment, 'source' => 'env'];
    }

    /** @return array{api_v3_key:?string,merchant_private_key:?string,platform_certificate:?string} */
    private function resolvedCredentials(): array
    {
        $record = WechatPaymentCredential::query()->where('provider', 'wechat_pay_v3')->first();
        $environment = $this->environmentCredentials();
        $values = [];
        foreach (self::SECRET_FIELDS as $field) {
            $stored = $this->storedValue($record, $field);
            $values[$field] = filled($stored) ? $stored : $environment[$field];
        }

        return $values;
    }

    /** @return array{api_v3_key:?string,merchant_private_key:?string,platform_certificate:?string} */
    private function environmentCredentials(): array
    {
        return [
            'api_key' => $this->nullableString(config('wechat_payment.api_key')),
            'api_v3_key' => $this->nullableString(config('wechat_payment.api_v3_key')),
            'merchant_certificate' => $this->readEnvironmentFile(config('wechat_payment.merchant_certificate_path')),
            'merchant_private_key' => $this->readEnvironmentFile(config('wechat_payment.merchant_private_key_path')),
            'platform_certificate' => $this->readEnvironmentFile(config('wechat_payment.platform_certificate_path')),
        ];
    }

    /** @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private function validateSettings(array $settings): array
    {
        $driver = (string) ($settings['driver'] ?? '');
        $apiVersion = (string) ($settings['api_version'] ?? 'v3');
        $settings['enabled'] = filter_var($settings['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
        if (! in_array($driver, ['local', 'wechat'], true)) {
            throw ValidationException::withMessages(['driver' => '支付驱动只能为本地模拟或真实微信。']);
        }
        if (! in_array($apiVersion, ['v2', 'v3'], true)) {
            throw ValidationException::withMessages(['api_version' => '微信支付接口版本只能为 V2 或 V3。']);
        }
        foreach (['merchant_id', 'merchant_certificate_serial'] as $field) {
            $settings[$field] = trim((string) ($settings[$field] ?? ''));
            if (strlen($settings[$field]) > 128 || ($settings[$field] !== '' && ! preg_match('/^[A-Za-z0-9]+$/', $settings[$field]))) {
                throw ValidationException::withMessages([$field => '字段格式不正确。']);
            }
        }
        foreach (['notify_url', 'refund_notify_url'] as $field) {
            $settings[$field] = trim((string) ($settings[$field] ?? ''));
            if ($settings[$field] !== '' && (! str_starts_with($settings[$field], 'https://') || filter_var($settings[$field], FILTER_VALIDATE_URL) === false)) {
                throw ValidationException::withMessages([$field => '回调地址必须为有效 HTTPS 地址。']);
            }
        }
        if (! is_int($settings['timeout_seconds'] ?? null) || $settings['timeout_seconds'] < 1 || $settings['timeout_seconds'] > 30) {
            throw ValidationException::withMessages(['timeout_seconds' => '请求超时必须为 1 至 30 秒的整数。']);
        }

        return Arr::only(['enabled' => $settings['enabled'], 'driver' => $driver, 'api_version' => $apiVersion, ...$settings], [
            'enabled', 'driver', 'api_version', 'merchant_id', 'merchant_certificate_serial', 'notify_url', 'refund_notify_url', 'timeout_seconds',
        ]);
    }

    /** @param array<string, mixed> $credentials */
    private function validateCredentials(array $credentials): void
    {
        if (filled($credentials['api_key'] ?? null) && strlen((string) $credentials['api_key']) !== 32) {
            throw ValidationException::withMessages(['api_key' => 'APIKEY 必须正好为 32 个字节。']);
        }
        if (filled($credentials['api_v3_key'] ?? null) && strlen((string) $credentials['api_v3_key']) !== 32) {
            throw ValidationException::withMessages(['api_v3_key' => 'APIv3 密钥必须正好为 32 个字节。']);
        }
        if (filled($credentials['merchant_certificate'] ?? null) && openssl_x509_read((string) $credentials['merchant_certificate']) === false) {
            throw ValidationException::withMessages(['merchant_certificate' => '上传内容不是有效的 PEM 商户证书。']);
        }
        if (filled($credentials['merchant_private_key'] ?? null) && openssl_pkey_get_private((string) $credentials['merchant_private_key']) === false) {
            throw ValidationException::withMessages(['merchant_private_key' => '上传内容不是有效的 PEM 商户私钥。']);
        }
        if (filled($credentials['platform_certificate'] ?? null) && openssl_x509_read((string) $credentials['platform_certificate']) === false) {
            throw ValidationException::withMessages(['platform_certificate' => '上传内容不是有效的 PEM 平台证书。']);
        }
    }

    /** @param array<string, mixed> $config */
    private function isReady(array $config): bool
    {
        if ($config['driver'] !== 'wechat') {
            return false;
        }
        if (($config['api_version'] ?? 'v3') === 'v2') {
            return filled($config['merchant_id'])
                && filled($config['api_key'])
                && filled($config['notify_url']);
        }

        return filled($config['merchant_id'])
            && filled($config['merchant_certificate_serial'])
            && filled($config['api_v3_key'])
            && filled($config['merchant_private_key'])
            && filled($config['platform_certificate'])
            && filled($config['notify_url']);
    }

    /** @param array<string, scalar|null> $params */
    private function v2Sign(array $params, string $apiKey): string
    {
        unset($params['sign']);
        $params = array_filter($params, fn ($value) => $value !== '' && $value !== null);
        ksort($params);
        $pairs = [];
        foreach ($params as $key => $value) {
            $pairs[] = $key.'='.$value;
        }

        return strtoupper(md5(implode('&', $pairs).'&key='.$apiKey));
    }

    /** @param array<string, scalar|null> $params */
    private function v2Xml(array $params): string
    {
        $xml = '<xml>';
        foreach ($params as $key => $value) {
            $xml .= '<'.$key.'><![CDATA['.$value.']]></'.$key.'>';
        }

        return $xml.'</xml>';
    }

    /** @return array<string,string> */
    private function v2XmlArray(string $xml): array
    {
        $previous = libxml_use_internal_errors(true);
        $element = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($element === false) {
            throw new RuntimeException('Wechat Pay returned invalid XML.');
        }
        $data = [];
        foreach ($element->children() as $node) {
            $data[$node->getName()] = (string) $node;
        }

        return $data;
    }

    /**
     * 返回明文密钥供超级管理员核对并复制到本地环境。
     * 仅供 AdminSecretRevealController 调用，禁止进入普通快照与审计载荷。
     *
     * @return array<string, array{value: ?string, source: string}>
     */
    public function revealSecrets(): array
    {
        $record = WechatPaymentCredential::query()->where('provider', 'wechat_pay_v3')->first();
        $environment = $this->environmentCredentials();
        $configuration = $this->effective();
        $fields = [];
        foreach (self::SECRET_FIELDS as $field) {
            $stored = $this->storedValue($record, $field);
            $fallback = $environment[$field] ?? null;
            $fields[$field] = [
                'value' => filled($stored) ? $stored : $fallback,
                'source' => filled($stored) ? 'backend' : (filled($fallback) ? 'env' : 'none'),
            ];
        }
        foreach (['merchant_id', 'merchant_certificate_serial', 'notify_url', 'refund_notify_url'] as $field) {
            $fields[$field] = ['value' => (string) ($configuration[$field] ?? ''), 'source' => 'configuration'];
        }

        return $fields;
    }

    private function storedValue(?WechatPaymentCredential $record, string $field): ?string
    {
        if ($record === null) {
            return null;
        }
        try {
            return $this->nullableString($record->{$field});
        } catch (Throwable $exception) {
            throw new RuntimeException('The stored WeChat Pay credentials are unavailable.', 0, $exception);
        }
    }

    private function readEnvironmentFile(mixed $path): ?string
    {
        $path = trim((string) $path);

        return $path !== '' && is_file($path) ? $this->nullableString(file_get_contents($path)) : null;
    }

    private function recordTest(WechatPaymentCredential $record, string $status, string $message): void
    {
        $record->forceFill(['last_tested_at' => now(), 'last_test_status' => $status, 'last_test_message' => $message])->save();
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function mask(mixed $value): ?string
    {
        return filled($value) ? '****************************'.substr((string) $value, -4) : null;
    }
}
