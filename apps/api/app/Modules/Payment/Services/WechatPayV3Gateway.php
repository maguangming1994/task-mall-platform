<?php

namespace App\Modules\Payment\Services;

use App\Models\User;
use App\Modules\Auth\Models\UserIdentity;
use App\Modules\Payment\Contracts\WechatPaymentGateway;
use App\Modules\Payment\Models\Payment;
use App\Modules\Refund\Models\Refund;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

class WechatPayV3Gateway implements WechatPaymentGateway
{
    public function __construct(private readonly WechatPaymentSettingsService $settings) {}

    public function channel(): string
    {
        return 'wechat';
    }

    public function prepare(Payment $payment, User $user): array
    {
        $this->ensureConfigured();
        $isH5 = $payment->scene === 'h5-browser';
        $path = $isH5 ? '/v3/pay/transactions/h5' : '/v3/pay/transactions/jsapi';
        $appId = $payment->scene === 'wechat-mini' ? $this->value('mini_app_id') : $this->value('official_account_app_id');
        $body = [
            'appid' => $appId, 'mchid' => $this->value('merchant_id'),
            'description' => $this->description($payment),
            'out_trade_no' => $payment->payment_no, 'notify_url' => $this->value('notify_url'),
            'amount' => ['total' => $payment->cash_amount, 'currency' => 'CNY'],
        ];
        if ($isH5) {
            $body['scene_info'] = ['payer_client_ip' => request()->ip() ?: '127.0.0.1', 'h5_info' => ['type' => 'Wap']];
        } else {
            $provider = $payment->scene === 'wechat-mini' ? 'wechat_mini' : 'wechat_oa';
            $identity = UserIdentity::forWechatApi($user->id, $provider);
            if (! $identity) {
                throw ValidationException::withMessages(['payment' => '当前账号缺少有效微信身份，请使用微信授权登录后再支付。']);
            }
            $body['payer'] = ['openid' => $identity->provider_user_value];
        }
        $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        try {
            $response = Http::acceptJson()->withHeaders(['Authorization' => $this->authorization('POST', $path, $json), 'User-Agent' => 'task-mall-api/1.0'])
                ->withBody($json, 'application/json')->timeout((int) $this->value('timeout_seconds'))->post('https://api.mch.weixin.qq.com'.$path);
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['payment' => '微信支付连接失败，请稍后重试。']);
        }
        if (! $response->successful()) {
            throw ValidationException::withMessages(['payment' => '微信支付下单失败，请稍后重试。']);
        }
        $result = $response->json();
        if ($isH5) {
            return ['kind' => 'mweb', 'mweb_url' => $result['h5_url'] ?? null, 'sandbox' => false];
        }

        return $this->clientPayload((string) $appId, (string) ($result['prepay_id'] ?? ''), $payment->scene);
    }

    public function parseNotification(array $headers, string $body): array
    {
        $this->ensureConfigured();
        $this->verifySignature($headers, $body);
        $envelope = json_decode($body, true);
        $resource = $envelope['resource'] ?? null;
        abort_unless(is_array($envelope) && is_array($resource), 400, 'Invalid WeChat Pay notification.');
        $cipher = base64_decode((string) ($resource['ciphertext'] ?? ''), true);
        abort_unless($cipher !== false && strlen($cipher) > 16, 400, 'Invalid WeChat Pay ciphertext.');
        $plain = openssl_decrypt(substr($cipher, 0, -16), 'aes-256-gcm', (string) $this->value('api_v3_key'), OPENSSL_RAW_DATA, (string) ($resource['nonce'] ?? ''), substr($cipher, -16), (string) ($resource['associated_data'] ?? ''));
        $trade = $plain === false ? null : json_decode($plain, true);
        abort_unless(is_array($trade), 400, 'WeChat Pay notification decryption failed.');

        return ['notification_id' => (string) ($envelope['id'] ?? ''), 'event_type' => (string) ($envelope['event_type'] ?? ''), 'payment_no' => (string) ($trade['out_trade_no'] ?? ''), 'provider_trade_no' => $trade['transaction_id'] ?? null, 'trade_state' => (string) ($trade['trade_state'] ?? ''), 'cash_amount' => (int) ($trade['amount']['total'] ?? 0), 'success_time' => $trade['success_time'] ?? null, 'raw_resource' => $trade];
    }

    public function query(Payment $payment): array
    {
        $this->ensureConfigured();
        $path = '/v3/pay/transactions/out-trade-no/'.$payment->payment_no.'?mchid='.urlencode((string) $this->value('merchant_id'));
        try {
            $response = Http::acceptJson()->withHeaders(['Authorization' => $this->authorization('GET', $path, ''), 'User-Agent' => 'task-mall-api/1.0'])->timeout((int) $this->value('timeout_seconds'))->get('https://api.mch.weixin.qq.com'.$path);
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['payment' => '微信支付查询连接失败。']);
        }
        abort_unless($response->successful(), 503, 'WeChat Pay query failed.');
        $trade = $response->json();

        $state = (string) ($trade['trade_state'] ?? '');
        $resultKey = (string) ($trade['transaction_id'] ?? now()->format('YmdHi'));

        return ['notification_id' => 'query-'.$payment->payment_no.'-'.$state.'-'.$resultKey, 'event_type' => 'TRANSACTION.QUERY', 'payment_no' => $payment->payment_no, 'provider_trade_no' => $trade['transaction_id'] ?? null, 'trade_state' => $state, 'cash_amount' => (int) ($trade['amount']['total'] ?? $payment->cash_amount), 'success_time' => $trade['success_time'] ?? null, 'raw_resource' => $trade];
    }

    public function close(Payment $payment): void
    {
        $this->ensureConfigured();
        $path = '/v3/pay/transactions/out-trade-no/'.$payment->payment_no.'/close';
        $json = json_encode(['mchid' => $this->value('merchant_id')], JSON_UNESCAPED_SLASHES);
        try {
            $response = Http::withHeaders(['Authorization' => $this->authorization('POST', $path, $json), 'User-Agent' => 'task-mall-api/1.0'])->withBody($json, 'application/json')->timeout((int) $this->value('timeout_seconds'))->post('https://api.mch.weixin.qq.com'.$path);
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['payment' => '微信支付关单连接失败。']);
        }
        abort_unless($response->successful() || $response->status() === 204, 503, 'WeChat Pay close failed.');
    }

    public function refund(Payment $payment, Refund $refund): array
    {
        $this->ensureRefundConfigured();
        $path = '/v3/refund/domestic/refunds';
        $payload = [
            'out_refund_no' => $refund->refund_no,
            'reason' => mb_substr('订单退款 '.$refund->refund_no, 0, 80),
            'notify_url' => $this->value('refund_notify_url'),
            'amount' => [
                'refund' => $refund->refund_external_amount,
                'total' => $payment->cash_amount,
                'currency' => 'CNY',
            ],
        ];
        if (filled($payment->provider_trade_no)) {
            $payload['transaction_id'] = $payment->provider_trade_no;
        } else {
            $payload['out_trade_no'] = $payment->payment_no;
        }
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        try {
            $response = Http::acceptJson()->withHeaders([
                'Authorization' => $this->authorization('POST', $path, $json),
                'User-Agent' => 'task-mall-api/1.0',
            ])->withBody($json, 'application/json')->timeout((int) $this->value('timeout_seconds'))
                ->post('https://api.mch.weixin.qq.com'.$path);
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['refund' => '微信退款渠道连接失败，退款仍保持处理中，请稍后主动查询。']);
        }
        if (! $response->successful()) {
            throw ValidationException::withMessages(['refund' => '微信退款请求未被渠道接受，退款仍保持处理中，请核对商户证书和退款配置。']);
        }

        return $this->normalizeRefund((array) $response->json(), 'REFUND.SUBMIT');
    }

    public function queryRefund(Refund $refund): array
    {
        $this->ensureRefundConfigured();
        $path = '/v3/refund/domestic/refunds/out-refund-no/'.rawurlencode($refund->refund_no);
        try {
            $response = Http::acceptJson()->withHeaders([
                'Authorization' => $this->authorization('GET', $path, ''),
                'User-Agent' => 'task-mall-api/1.0',
            ])->timeout((int) $this->value('timeout_seconds'))->get('https://api.mch.weixin.qq.com'.$path);
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['refund' => '微信退款查询连接失败，未改变本地退款状态。']);
        }
        if (! $response->successful()) {
            throw ValidationException::withMessages(['refund' => '微信退款主动查询失败，未改变本地退款状态。']);
        }

        return $this->normalizeRefund((array) $response->json(), 'REFUND.QUERY');
    }

    public function parseRefundNotification(array $headers, string $body): array
    {
        $this->ensureRefundConfigured();
        [$envelope, $resource] = $this->decryptNotification($headers, $body);

        return [
            'notification_id' => (string) ($envelope['id'] ?? ''),
            'event_type' => (string) ($envelope['event_type'] ?? ''),
            'refund_no' => (string) ($resource['out_refund_no'] ?? ''),
            'provider_refund_no' => $resource['refund_id'] ?? null,
            'refund_state' => strtoupper((string) ($resource['refund_status'] ?? '')),
            'refund_amount' => (int) ($resource['amount']['refund'] ?? 0),
            'total_amount' => (int) ($resource['amount']['total'] ?? 0),
            'success_time' => $resource['success_time'] ?? null,
            'raw_resource' => $resource,
        ];
    }

    /** @param array<string,mixed> $resource
     * @return array<string,mixed>
     */
    private function normalizeRefund(array $resource, string $eventType): array
    {
        $state = strtoupper((string) ($resource['status'] ?? $resource['refund_status'] ?? ''));
        $refundNo = (string) ($resource['out_refund_no'] ?? '');
        $providerNo = $resource['refund_id'] ?? null;

        return [
            'notification_id' => 'query-'.$refundNo.'-'.$state.'-'.($providerNo ?: 'none'),
            'event_type' => $eventType,
            'refund_no' => $refundNo,
            'provider_refund_no' => $providerNo,
            'refund_state' => $state,
            'refund_amount' => (int) ($resource['amount']['refund'] ?? 0),
            'total_amount' => (int) ($resource['amount']['total'] ?? 0),
            'success_time' => $resource['success_time'] ?? null,
            'raw_resource' => $resource,
        ];
    }

    /** @param array<string,string|null> $headers
     * @return array{0:array<string,mixed>,1:array<string,mixed>}
     */
    private function decryptNotification(array $headers, string $body): array
    {
        $this->verifySignature($headers, $body);
        $envelope = json_decode($body, true);
        $encrypted = $envelope['resource'] ?? null;
        abort_unless(is_array($envelope) && is_array($encrypted), 400, 'Invalid WeChat Pay notification.');
        $cipher = base64_decode((string) ($encrypted['ciphertext'] ?? ''), true);
        abort_unless($cipher !== false && strlen($cipher) > 16, 400, 'Invalid WeChat Pay ciphertext.');
        $plain = openssl_decrypt(substr($cipher, 0, -16), 'aes-256-gcm', (string) $this->value('api_v3_key'), OPENSSL_RAW_DATA, (string) ($encrypted['nonce'] ?? ''), substr($cipher, -16), (string) ($encrypted['associated_data'] ?? ''));
        $resource = $plain === false ? null : json_decode($plain, true);
        abort_unless(is_array($resource), 400, 'WeChat Pay notification decryption failed.');

        return [$envelope, $resource];
    }

    /**
     * 用微信支付平台证书验签。优先使用回调头 Wechatpay-Serial 指向的证书，
     * 其次使用后台配置的证书，最后回退到已下载的全部证书，以兼容平台证书轮换。
     *
     * @param  array<string,string|null>  $headers
     */
    private function verifySignature(array $headers, string $body): void
    {
        $timestamp = (string) ($headers['timestamp'] ?? '');
        $nonce = (string) ($headers['nonce'] ?? '');
        $signature = base64_decode((string) ($headers['signature'] ?? ''), true);
        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300 || ! $signature) {
            abort(401, 'Invalid WeChat Pay signature.');
        }
        $message = "{$timestamp}\n{$nonce}\n{$body}\n";
        foreach ($this->verificationCertificates((string) ($headers['serial'] ?? '')) as $certificate) {
            if (openssl_verify($message, $signature, $certificate, OPENSSL_ALGO_SHA256) === 1) {
                return;
            }
        }
        abort(401, 'Invalid WeChat Pay signature.');
    }

    /** @return list<string> */
    private function verificationCertificates(string $serial): array
    {
        $certificates = [];
        $downloaded = $this->platformCertificates();
        if ($serial !== '' && isset($downloaded[$serial])) {
            $certificates[] = $downloaded[$serial];
        }
        $configured = (string) $this->value('platform_certificate');
        if ($configured !== '') {
            $certificates[] = $configured;
        }
        if ($serial === '' || ! isset($downloaded[$serial])) {
            foreach ($downloaded as $certificate) {
                $certificates[] = $certificate;
            }
        }

        return array_values(array_unique($certificates));
    }

    /** @return array<string,string> serial_no => PEM 证书 */
    private function platformCertificates(): array
    {
        try {
            $cached = Cache::get('wechat-pay:platform-certificates');
            if (is_array($cached) && $cached !== []) {
                return $cached;
            }
            $downloaded = $this->downloadPlatformCertificates();
            if ($downloaded !== []) {
                Cache::put('wechat-pay:platform-certificates', $downloaded, now()->addHours(12));
            }

            return $downloaded;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * 主动拉取并解密平台证书列表。下载失败时返回空数组，回调验签仍回退到已配置证书。
     *
     * @return array<string,string>
     */
    private function downloadPlatformCertificates(): array
    {
        $path = '/v3/certificates';
        try {
            $response = Http::acceptJson()->withHeaders(['Authorization' => $this->authorization('GET', $path, ''), 'User-Agent' => 'task-mall-api/1.0'])
                ->timeout((int) $this->value('timeout_seconds'))->get('https://api.mch.weixin.qq.com'.$path);
        } catch (ConnectionException) {
            return [];
        }
        if (! $response->successful()) {
            return [];
        }
        $items = $response->json('data');
        if (! is_array($items)) {
            return [];
        }
        $apiV3Key = (string) $this->value('api_v3_key');
        $certificates = [];
        foreach ($items as $item) {
            $serialNo = (string) ($item['serial_no'] ?? '');
            $encrypted = $item['encrypt_certificate'] ?? null;
            if ($serialNo === '' || ! is_array($encrypted)) {
                continue;
            }
            $cipher = base64_decode((string) ($encrypted['ciphertext'] ?? ''), true);
            if ($cipher === false || strlen($cipher) <= 16) {
                continue;
            }
            $plain = openssl_decrypt(substr($cipher, 0, -16), 'aes-256-gcm', $apiV3Key, OPENSSL_RAW_DATA, (string) ($encrypted['nonce'] ?? ''), substr($cipher, -16), (string) ($encrypted['associated_data'] ?? ''));
            if (is_string($plain) && $plain !== '' && openssl_x509_read($plain) !== false) {
                $certificates[$serialNo] = $plain;
            }
        }

        return $certificates;
    }

    private function clientPayload(string $appId, string $prepayId, string $scene): array
    {
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(12));
        $package = 'prepay_id='.$prepayId;

        return ['kind' => $scene === 'wechat-mini' ? 'mini_program' : 'jsapi', 'appId' => $appId, 'timeStamp' => $timestamp, 'nonceStr' => $nonce, 'package' => $package, 'signType' => 'RSA', 'paySign' => $this->sign("{$appId}\n{$timestamp}\n{$nonce}\n{$package}\n"), 'sandbox' => false];
    }

    private function authorization(string $method, string $path, string $body): string
    {
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(12));
        $signature = $this->sign("{$method}\n{$path}\n{$timestamp}\n{$nonce}\n{$body}\n");

        return sprintf('WECHATPAY2-SHA256-RSA2048 mchid="%s",nonce_str="%s",timestamp="%s",serial_no="%s",signature="%s"', $this->value('merchant_id'), $nonce, $timestamp, $this->value('merchant_certificate_serial'), $signature);
    }

    private function sign(string $message): string
    {
        $key = (string) $this->value('merchant_private_key');
        if (! $key || ! openssl_sign($message, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw ValidationException::withMessages(['payment' => '微信支付商户私钥不可用。']);
        }

        return base64_encode($signature);
    }

    private function description(Payment $payment): string
    {
        if ($payment->order_id) {
            return '任务商城订单 '.$payment->order->order_no;
        }
        if ($payment->wallet_recharge_id) {
            return '任务商城余额充值 '.$payment->walletRecharge->recharge_no;
        }
        if ($payment->express_pickup_order_id) {
            return '快递代取跑腿费 '.$payment->expressPickupOrder->order_no;
        }
        if ($payment->course_package_enrollment_id) {
            return '课程包报名 '.$payment->coursePackageEnrollment->public_id;
        }
        if ($payment->course_enrollment_id) {
            return '课程报名 '.$payment->courseEnrollment->public_id;
        }
        if ($payment->second_hand_order_id) {
            return '校园闲置订单支付';
        }
        if ($payment->community_post_pin_id) {
            return '社区帖子置顶服务';
        }
        if ($payment->community_ad_campaign_id) {
            return '社区广告投放服务';
        }

        return '任务商城支付';
    }

    private function ensureConfigured(): void
    {
        foreach (['merchant_id', 'merchant_certificate_serial', 'merchant_private_key', 'api_v3_key', 'notify_url'] as $key) {
            if (! filled($this->value($key))) {
                throw ValidationException::withMessages(['payment' => '微信支付生产参数尚未配置完整。']);
            }
        }
    }

    private function ensureRefundConfigured(): void
    {
        foreach (['merchant_id', 'merchant_certificate_serial', 'merchant_private_key', 'api_v3_key', 'platform_certificate', 'refund_notify_url'] as $key) {
            $value = $this->value($key);
            if (! filled($value)) {
                throw ValidationException::withMessages(['refund' => '微信退款生产参数尚未配置完整，已阻止退款，未伪造成功结果。']);
            }
        }
        if (openssl_pkey_get_private((string) $this->value('merchant_private_key')) === false
            || openssl_x509_read((string) $this->value('platform_certificate')) === false) {
            throw ValidationException::withMessages(['refund' => '微信退款商户私钥或平台证书不可用，已阻止退款，未伪造成功结果。']);
        }
        if (strlen((string) $this->value('api_v3_key')) !== 32) {
            throw ValidationException::withMessages(['refund' => '微信支付 API V3 密钥必须为 32 字节，已阻止退款。']);
        }
    }

    private function value(string $key): mixed
    {
        return $this->settings->effective()[$key] ?? null;
    }
}
