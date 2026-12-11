<?php

namespace App\Modules\Payment\Services;

use App\Models\User;
use App\Modules\Auth\Models\UserIdentity;
use App\Modules\Payment\Contracts\WechatPaymentGateway;
use App\Modules\Payment\Models\Payment;
use App\Modules\Refund\Models\Refund;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * 微信支付 V2（MD5 签名）网关：只需商户号、APIKEY 和 AppID 即可下单，
 * 退款额外需要商户证书 cert 与私钥 key。
 */
class WechatPayV2Gateway implements WechatPaymentGateway
{
    private const BASE = 'https://api.mch.weixin.qq.com';

    public function __construct(private readonly WechatPaymentSettingsService $settings) {}

    public function channel(): string
    {
        return 'wechat';
    }

    public function prepare(Payment $payment, User $user): array
    {
        $this->ensureConfigured();
        $isH5 = $payment->scene === 'h5-browser';
        $appId = $this->appId($payment->scene);
        $params = [
            'appid' => $appId,
            'mch_id' => (string) $this->value('merchant_id'),
            'nonce_str' => $this->nonce(),
            'body' => mb_substr($this->description($payment), 0, 40),
            'out_trade_no' => $payment->payment_no,
            'total_fee' => (int) $payment->cash_amount,
            'spbill_create_ip' => request()->ip() ?: '127.0.0.1',
            'notify_url' => (string) $this->value('notify_url'),
            'trade_type' => $isH5 ? 'MWEB' : 'JSAPI',
            'sign_type' => 'MD5',
        ];
        if ($isH5) {
            $params['scene_info'] = (string) json_encode(['h5_info' => ['type' => 'Wap']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            $provider = $payment->scene === 'wechat-mini' ? 'wechat_mini' : 'wechat_oa';
            $identity = UserIdentity::forWechatApi($user->id, $provider);
            if (! $identity) {
                throw ValidationException::withMessages(['payment' => '当前账号缺少有效微信身份，请使用微信授权登录后再支付。']);
            }
            $params['openid'] = (string) $identity->provider_user_value;
        }

        $result = $this->request('/pay/unifiedorder', $params, '微信支付下单失败，请稍后重试。');
        if ($isH5) {
            return ['kind' => 'mweb', 'mweb_url' => $result['mweb_url'] ?? null, 'sandbox' => false];
        }

        return $this->clientPayload($appId, (string) ($result['prepay_id'] ?? ''), $payment->scene);
    }

    public function parseNotification(array $headers, string $body): array
    {
        $this->ensureConfigured();
        $data = $this->parseXml($body);
        if (! $this->verifySign($data)) {
            abort(401, 'Invalid WeChat Pay signature.');
        }
        if (($data['return_code'] ?? '') !== 'SUCCESS') {
            abort(400, 'Invalid WeChat Pay notification.');
        }
        $success = ($data['result_code'] ?? '') === 'SUCCESS';
        $transactionId = trim((string) ($data['transaction_id'] ?? ''));

        return [
            'notification_id' => 'v2-'.($transactionId !== '' ? $transactionId : hash('sha256', $body)),
            'event_type' => 'TRANSACTION.NOTIFY',
            'payment_no' => (string) ($data['out_trade_no'] ?? ''),
            'provider_trade_no' => $transactionId !== '' ? $transactionId : null,
            'trade_state' => $success ? 'SUCCESS' : 'PAYERROR',
            'cash_amount' => (int) ($data['total_fee'] ?? 0),
            'success_time' => $success ? ($this->parseTime($data['time_end'] ?? null) ?? now()->toIso8601String()) : null,
            'raw_resource' => $data,
        ];
    }

    public function query(Payment $payment): array
    {
        $this->ensureConfigured();
        $data = $this->request('/pay/orderquery', [
            'appid' => $this->appId($payment->scene),
            'mch_id' => (string) $this->value('merchant_id'),
            'nonce_str' => $this->nonce(),
            'out_trade_no' => $payment->payment_no,
        ], '微信支付查询失败。');
        $state = strtoupper((string) ($data['trade_state'] ?? 'PAYERROR'));
        $transactionId = trim((string) ($data['transaction_id'] ?? ''));

        return [
            'notification_id' => 'v2-query-'.$payment->payment_no.'-'.$state.'-'.($transactionId !== '' ? $transactionId : 'none'),
            'event_type' => 'TRANSACTION.QUERY',
            'payment_no' => $payment->payment_no,
            'provider_trade_no' => $transactionId !== '' ? $transactionId : null,
            'trade_state' => $state,
            'cash_amount' => (int) ($data['total_fee'] ?? $payment->cash_amount),
            'success_time' => $this->parseTime($data['time_end'] ?? null),
            'raw_resource' => $data,
        ];
    }

    public function close(Payment $payment): void
    {
        $this->ensureConfigured();
        $this->request('/pay/closeorder', [
            'appid' => $this->appId($payment->scene),
            'mch_id' => (string) $this->value('merchant_id'),
            'nonce_str' => $this->nonce(),
            'out_trade_no' => $payment->payment_no,
        ], '微信支付关单失败。');
    }

    public function refund(Payment $payment, Refund $refund): array
    {
        $this->ensureRefundConfigured();
        $params = [
            'appid' => $this->appId($payment->scene),
            'mch_id' => (string) $this->value('merchant_id'),
            'nonce_str' => $this->nonce(),
            'out_refund_no' => $refund->refund_no,
            'total_fee' => (int) $payment->cash_amount,
            'refund_fee' => (int) $refund->refund_external_amount,
            'refund_desc' => mb_substr('订单退款 '.$refund->refund_no, 0, 80),
            'notify_url' => (string) $this->value('refund_notify_url'),
            'sign_type' => 'MD5',
        ];
        if (filled($payment->provider_trade_no)) {
            $params['transaction_id'] = (string) $payment->provider_trade_no;
        } else {
            $params['out_trade_no'] = $payment->payment_no;
        }

        $data = $this->request('/secapi/pay/refund', $params, '微信退款请求未被渠道接受，退款仍保持处理中，请核对商户证书和退款配置。', 'refund', true);

        return $this->refundResult($refund, 'PROCESSING', $data['refund_id'] ?? null, (int) ($data['refund_fee'] ?? $refund->refund_external_amount), (int) ($data['total_fee'] ?? $payment->cash_amount), 'REFUND.SUBMIT');
    }

    public function queryRefund(Refund $refund): array
    {
        $this->ensureRefundConfigured();
        $payment = Payment::query()->where('order_id', $refund->order_id)->where('status', 'succeeded')->latest('id')->first();
        $data = $this->request('/pay/refundquery', [
            'appid' => $this->appId((string) ($payment?->scene ?? 'wechat-mini')),
            'mch_id' => (string) $this->value('merchant_id'),
            'nonce_str' => $this->nonce(),
            'out_refund_no' => $refund->refund_no,
        ], '微信退款主动查询失败，未改变本地退款状态。', 'refund');

        $state = match (strtoupper((string) ($data['refund_status_0'] ?? 'PROCESSING'))) {
            'SUCCESS' => 'SUCCESS',
            'REFUNDCLOSE' => 'CLOSED',
            'CHANGE' => 'ABNORMAL',
            default => 'PROCESSING',
        };

        return $this->refundResult($refund, $state, $data['refund_id_0'] ?? null, (int) ($data['refund_fee_0'] ?? 0), (int) ($data['total_fee_0'] ?? 0), 'REFUND.QUERY');
    }

    public function parseRefundNotification(array $headers, string $body): array
    {
        $this->ensureRefundConfigured();
        $data = $this->parseXml($body);
        if (! $this->verifySign($data)) {
            abort(401, 'Invalid WeChat Pay refund signature.');
        }
        if (($data['return_code'] ?? '') !== 'SUCCESS') {
            abort(400, 'Invalid WeChat Pay refund notification.');
        }
        $cipher = base64_decode((string) ($data['req_info'] ?? ''), true);
        if ($cipher === false || $cipher === '') {
            abort(400, 'Invalid WeChat Pay refund ciphertext.');
        }
        $plain = openssl_decrypt($cipher, 'aes-256-ecb', strtolower(md5((string) $this->value('api_key'))), OPENSSL_RAW_DATA);
        if (! is_string($plain) || $plain === '') {
            abort(400, 'WeChat Pay refund notification decryption failed.');
        }
        $info = $this->parseXml($plain);
        $refundStatus = strtoupper((string) ($info['refund_status'] ?? ''));
        $state = match ($refundStatus) {
            'SUCCESS' => 'SUCCESS',
            'REFUNDCLOSE' => 'CLOSED',
            'CHANGE' => 'ABNORMAL',
            default => 'PROCESSING',
        };
        $refundId = trim((string) ($info['refund_id'] ?? ''));

        return [
            'notification_id' => 'v2-refund-'.($refundId !== '' ? $refundId : hash('sha256', $body)).'-'.$refundStatus,
            'event_type' => 'REFUND.NOTIFY',
            'refund_no' => (string) ($info['out_refund_no'] ?? ''),
            'provider_refund_no' => $refundId !== '' ? $refundId : null,
            'refund_state' => $state,
            'refund_amount' => (int) ($info['refund_fee'] ?? 0),
            'total_amount' => (int) ($info['total_fee'] ?? 0),
            'success_time' => $this->parseTime($info['success_time'] ?? null),
            'raw_resource' => $info,
        ];
    }

    /** @return array<string,mixed> */
    private function refundResult(Refund $refund, string $state, mixed $providerNo, int $refundAmount, int $totalAmount, string $eventType): array
    {
        $providerNo = trim((string) $providerNo);
        $notificationId = $eventType === 'REFUND.QUERY'
            ? 'query-'.$refund->refund_no.'-'.$state.'-'.($providerNo !== '' ? $providerNo : 'none')
            : 'v2-refund-submit-'.$refund->refund_no.'-'.($providerNo !== '' ? $providerNo : 'none');

        return [
            'notification_id' => $notificationId,
            'event_type' => $eventType,
            'refund_no' => $refund->refund_no,
            'provider_refund_no' => $providerNo !== '' ? $providerNo : null,
            'refund_state' => $state,
            'refund_amount' => $refundAmount > 0 ? $refundAmount : $refund->refund_external_amount,
            'total_amount' => $totalAmount,
            'success_time' => null,
            'raw_resource' => ['refund_no' => $refund->refund_no, 'provider_no' => $providerNo, 'state' => $state],
        ];
    }

    /** @return array<string,mixed> */
    private function clientPayload(string $appId, string $prepayId, string $scene): array
    {
        $timestamp = (string) time();
        $nonce = $this->nonce();
        $package = 'prepay_id='.$prepayId;
        $params = [
            'appId' => $appId,
            'timeStamp' => $timestamp,
            'nonceStr' => $nonce,
            'package' => $package,
            'signType' => 'MD5',
        ];

        return ['kind' => $scene === 'wechat-mini' ? 'mini_program' : 'jsapi', ...$params, 'paySign' => $this->sign($params), 'sandbox' => false];
    }

    /**
     * 统一的 V2 请求：自动加 MD5 签名并按微信返回的 return_code / result_code 判断结果。
     * 退款接口通过客户端证书双向 TLS 调用。
     *
     * @param  array<string, scalar|null>  $params
     * @return array<string,string>
     */
    private function request(string $path, array $params, string $errorMessage, string $errorField = 'payment', bool $withCertificate = false): array
    {
        $params['sign'] = $this->sign($params);
        $pending = Http::timeout((int) $this->value('timeout_seconds'));
        $files = [];
        if ($withCertificate) {
            $files = $this->certificateFiles();
            $pending = $pending->withOptions(['cert' => $files[0], 'ssl_key' => $files[1]]);
        }
        try {
            $response = $pending->withBody($this->buildXml($params), 'text/xml')->post(self::BASE.$path);
        } catch (ConnectionException) {
            throw ValidationException::withMessages([$errorField => $errorMessage]);
        } finally {
            foreach ($files as $file) {
                @unlink($file);
            }
        }
        if (! $response->successful()) {
            Log::warning('wechat_pay_v2.http_error', ['path' => $path, 'status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);
            throw ValidationException::withMessages([$errorField => $errorMessage]);
        }
        $data = $this->parseXml($response->body());
        if (($data['return_code'] ?? '') !== 'SUCCESS' || ($data['result_code'] ?? '') !== 'SUCCESS') {
            $this->logChannelError($path, $data);
            throw ValidationException::withMessages([$errorField => $this->errorWithDetail($errorMessage, $data)]);
        }

        return $data;
    }

    /** 记录微信原始错误，避免排障时只有笼统提示。 */
    private function logChannelError(string $path, array $data): void
    {
        Log::warning('wechat_pay_v2.channel_error', [
            'path' => $path,
            'return_code' => $data['return_code'] ?? null,
            'return_msg' => $data['return_msg'] ?? null,
            'err_code' => $data['err_code'] ?? null,
            'err_code_des' => $data['err_code_des'] ?? null,
        ]);
    }

    /** @param array<string,string> $data */
    private function errorWithDetail(string $errorMessage, array $data): string
    {
        $detail = trim((string) ($data['err_code_des'] ?? $data['return_msg'] ?? ''));

        return $detail === '' ? $errorMessage : $errorMessage.'（微信返回：'.$detail.'）';
    }

    /** @return array{0:string,1:string} */
    private function certificateFiles(): array
    {
        $certificate = (string) $this->value('merchant_certificate');
        $privateKey = (string) $this->value('merchant_private_key');
        if ($certificate === '' || $privateKey === '') {
            throw ValidationException::withMessages(['refund' => '微信退款需要商户证书 cert 与私钥 key，请先在后台补齐。']);
        }
        $certPath = tempnam(sys_get_temp_dir(), 'wxpay_cert_');
        $keyPath = tempnam(sys_get_temp_dir(), 'wxpay_key_');
        if ($certPath === false || $keyPath === false || file_put_contents($certPath, $certificate) === false || file_put_contents($keyPath, $privateKey) === false) {
            throw new RuntimeException('Unable to prepare the WeChat Pay client certificate.');
        }
        @chmod($certPath, 0600);
        @chmod($keyPath, 0600);

        return [$certPath, $keyPath];
    }

    /** @param array<string, scalar|null> $params */
    private function sign(array $params): string
    {
        unset($params['sign']);
        $params = array_filter($params, fn ($value) => $value !== '' && $value !== null);
        ksort($params);
        $pairs = [];
        foreach ($params as $key => $value) {
            $pairs[] = $key.'='.$value;
        }

        return strtoupper(md5(implode('&', $pairs).'&key='.(string) $this->value('api_key')));
    }

    /** @param array<string,string> $data */
    private function verifySign(array $data): bool
    {
        $provided = strtoupper(trim((string) ($data['sign'] ?? '')));
        if ($provided === '') {
            return false;
        }

        return hash_equals($this->sign($data), $provided);
    }

    /** @param array<string, scalar|null> $params */
    private function buildXml(array $params): string
    {
        $xml = '<xml>';
        foreach ($params as $key => $value) {
            $xml .= '<'.$key.'><![CDATA['.$value.']]></'.$key.'>';
        }

        return $xml.'</xml>';
    }

    /** @return array<string,string> */
    private function parseXml(string $xml): array
    {
        $previous = libxml_use_internal_errors(true);
        $element = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($element === false) {
            throw ValidationException::withMessages(['payment' => '微信支付返回内容无法解析。']);
        }
        $data = [];
        foreach ($element->children() as $node) {
            $data[$node->getName()] = (string) $node;
        }

        return $data;
    }

    private function parseTime(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        try {
            return preg_match('/^\d{14}$/', $value)
                ? Carbon::createFromFormat('YmdHis', $value)->toIso8601String()
                : Carbon::parse($value)->toIso8601String();
        } catch (Throwable) {
            return null;
        }
    }

    private function appId(string $scene): string
    {
        $appId = (string) $this->value($scene === 'wechat-mini' ? 'mini_app_id' : 'official_account_app_id');
        if ($appId === '') {
            throw ValidationException::withMessages(['payment' => '微信支付缺少对应场景的 AppID 绑定。']);
        }

        return $appId;
    }

    private function nonce(): string
    {
        return bin2hex(random_bytes(16));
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
        foreach (['merchant_id', 'api_key', 'notify_url'] as $key) {
            if (! filled($this->value($key))) {
                throw ValidationException::withMessages(['payment' => '微信支付 V2 参数尚未配置完整（商户号 / APIKEY / 回调地址）。']);
            }
        }
        if (blank($this->value('mini_app_id')) && blank($this->value('official_account_app_id'))) {
            throw ValidationException::withMessages(['payment' => '微信支付 V2 缺少小程序或公众号 AppID 绑定。']);
        }
    }

    private function ensureRefundConfigured(): void
    {
        $this->ensureConfigured();
        foreach (['merchant_certificate', 'merchant_private_key', 'refund_notify_url'] as $key) {
            if (! filled($this->value($key))) {
                throw ValidationException::withMessages(['refund' => '微信退款需要商户证书 cert、私钥 key 和退款回调地址，已阻止退款。']);
            }
        }
        if (openssl_x509_read((string) $this->value('merchant_certificate')) === false
            || openssl_pkey_get_private((string) $this->value('merchant_private_key')) === false) {
            throw ValidationException::withMessages(['refund' => '微信退款商户证书或私钥不可用，已阻止退款。']);
        }
    }

    private function value(string $key): mixed
    {
        return $this->settings->effective()[$key] ?? null;
    }
}
