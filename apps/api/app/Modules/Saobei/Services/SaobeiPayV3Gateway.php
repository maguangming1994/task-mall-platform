<?php

namespace App\Modules\Saobei\Services;

use App\Models\User;
use App\Modules\Auth\Models\UserIdentity;
use App\Modules\Auth\Services\WechatProviderSettingsService;
use App\Modules\Payment\Models\Payment;
use App\Modules\Refund\Models\Refund;
use App\Modules\Saobei\Contracts\SaobeiPayGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * 扫呗普通支付 2.0 网关。
 *
 * 文档：https://help.lcsw.cn/xrmpic/tisnldchblgxohfl/rinsc3
 * 生产参数未到位前默认走 local 驱动（LocalSaobeiPayGateway）。
 */
class SaobeiPayV3Gateway implements SaobeiPayGateway
{
    private const BASE_URL = 'https://pay.lcsw.cn/lcsw/';

    public function __construct(
        private readonly SaobeiPaymentSettingsService $settings,
        private readonly WechatProviderSettingsService $wechatSettings,
    ) {}

    public function channel(): string
    {
        return 'saobei';
    }

    public function prepare(Payment $payment, User $user): array
    {
        $configuration = $this->settings->effective();
        $path = match ($payment->scene) {
            'wechat-mini' => 'pay/open/minipay',
            'h5-wechat' => 'pay/open/jspay',
            default => 'pay/open/wappay',
        };
        $payload = [
            'pay_ver' => '202',
            'pay_type' => '010',
            // 文档 4.3 公众号支付 service_id=012、4.4 小程序支付 service_id=015。
            'service_id' => match ($payment->scene) {
                'wechat-mini' => '015',
                'h5-wechat' => '012',
                // H5 收银台（wappay）的 service_id 需按官方 H5 章节确认后再启用真实通道。
                default => '010',
            },
            'merchant_no' => (string) ($configuration['merchant_no'] ?? ''),
            'terminal_id' => (string) ($configuration['terminal_id'] ?? ''),
            'terminal_trace' => $payment->payment_no,
            'terminal_time' => now()->format('YmdHis'),
            'total_fee' => (string) $payment->cash_amount,
            'notify_url' => (string) ($configuration['notify_url'] ?? ''),
        ];
        if ($payment->scene !== 'h5-browser') {
            $provider = $payment->scene === 'wechat-mini' ? 'wechat_mini' : 'wechat_oa';
            $identity = UserIdentity::query()
                ->where('user_id', $user->id)
                ->where('provider', $provider)
                ->first();
            if (! $identity) {
                throw ValidationException::withMessages(['payment' => '当前账号缺少对应微信身份，请先使用微信登录。']);
            }
            $payload['open_id'] = $identity->provider_user_value;
            $payload['sub_appid'] = (string) ($this->wechatSettings->effective($payment->scene === 'wechat-mini' ? 'mini' : 'official_account')['app_id'] ?? '');
        }
        $payload['key_sign'] = $this->sign($payload, (string) ($configuration['terminal_key'] ?? ''));

        $result = $this->post($path, $payload, (int) ($configuration['timeout_seconds'] ?? 15));
        if ($payment->scene === 'h5-browser') {
            return [
                'kind' => 'saobei_h5',
                'pay_url' => (string) ($result['pay_url'] ?? $result['url'] ?? ''),
                'sandbox' => false,
            ];
        }
        $payInfo = $result['pay_info'] ?? null;
        if (is_string($payInfo)) {
            $decoded = json_decode($payInfo, true);
            if (is_array($decoded)) {
                $result = [...$result, ...$decoded];
            }
        }

        return [
            'kind' => $payment->scene === 'wechat-mini' ? 'saobei_mini' : 'saobei_jsapi',
            'appId' => (string) ($result['appId'] ?? $result['appid'] ?? ''),
            'timeStamp' => (string) ($result['timeStamp'] ?? ''),
            'nonceStr' => (string) ($result['nonceStr'] ?? ''),
            'package' => (string) ($result['package'] ?? ''),
            'signType' => (string) ($result['signType'] ?? 'MD5'),
            'paySign' => (string) ($result['paySign'] ?? ''),
            'sandbox' => false,
        ];
    }

    public function parseNotification(array $headers, string $body): array
    {
        $payload = json_decode($body, true);
        if (! is_array($payload)) {
            $payload = [];
            parse_str($body, $payload);
        }
        if ($payload === []) {
            abort(400, 'Invalid Saobei notification.');
        }
        $signature = (string) ($payload['key_sign'] ?? '');
        if ($signature !== '' && ! hash_equals($this->sign($payload, (string) ($this->settings->effective()['terminal_key'] ?? '')), $signature)) {
            abort(401, 'Invalid Saobei signature.');
        }
        $success = ($payload['return_code'] ?? '') === '01'
            && in_array((string) ($payload['result_code'] ?? '01'), ['01', 'SUCCESS', ''], true);
        // 文档 4.10：pay_trace 才是支付时的终端流水号（本系统 payment_no），out_trade_no 是扫呗订单号。
        $paymentNo = (string) ($payload['pay_trace'] ?? $payload['terminal_trace'] ?? '');

        return [
            'provider' => 'saobei',
            'notification_id' => (string) ($payload['out_trade_no'] ?? $payload['transaction_id'] ?? hash('sha256', $paymentNo.'|'.($payload['terminal_time'] ?? $body))),
            'event_type' => 'TRANSACTION',
            'trade_state' => $success ? 'SUCCESS' : 'PAYERROR',
            'payment_no' => $paymentNo,
            'provider_trade_no' => $payload['out_trade_no'] ?? $payload['transaction_id'] ?? null,
            'cash_amount' => (int) ($payload['total_fee'] ?? 0),
            'success_time' => $payload['time_end'] ?? now()->toIso8601String(),
            'raw_resource' => $payload,
        ];
    }

    public function query(Payment $payment): array
    {
        $configuration = $this->settings->effective();
        // 文档 4.5 支付查询：service_id=020，pay_trace 传支付时的 terminal_trace，且必须与 pay_time 同时传递。
        $result = $this->post('pay/open/query', [
            'pay_ver' => '202',
            'service_id' => '020',
            'merchant_no' => (string) ($configuration['merchant_no'] ?? ''),
            'terminal_id' => (string) ($configuration['terminal_id'] ?? ''),
            'pay_trace' => $payment->payment_no,
            'pay_time' => ($payment->created_at ?? now())->format('YmdHis'),
        ], (int) ($configuration['timeout_seconds'] ?? 15));
        // return_code=01 只代表查询成功，是否已支付要看 result_code / trade_state。
        $resultCode = (string) ($result['result_code'] ?? '');
        $state = strtoupper((string) ($result['trade_state'] ?? ''));
        $success = ($result['return_code'] ?? '') === '01'
            && ($resultCode === '01' || in_array($state, ['SUCCESS', 'TRADE_SUCCESS'], true));

        return [
            'provider' => 'saobei',
            'notification_id' => 'query:'.$payment->payment_no,
            'event_type' => 'ACTIVE_QUERY',
            'trade_state' => $success ? 'SUCCESS' : ($state !== '' ? $state : ($resultCode !== '' ? $resultCode : 'NOTPAY')),
            'payment_no' => $payment->payment_no,
            'provider_trade_no' => $result['transaction_id'] ?? null,
            'cash_amount' => (int) ($result['total_fee'] ?? 0),
            'success_time' => $result['time_end'] ?? now()->toIso8601String(),
            'raw_resource' => $result,
        ];
    }

    public function close(Payment $payment): void
    {
        $configuration = $this->settings->effective();
        $this->post('pay/open/close', [
            'pay_ver' => '202',
            'merchant_no' => (string) ($configuration['merchant_no'] ?? ''),
            'terminal_id' => (string) ($configuration['terminal_id'] ?? ''),
            'terminal_trace' => $payment->payment_no,
        ], (int) ($configuration['timeout_seconds'] ?? 15));
    }

    public function refund(Payment $payment, Refund $refund): array
    {
        $configuration = $this->settings->effective();
        // 文档 4.6 退款申请：service_id=030，terminal_trace 为退款流水号（不能复用支付单号），
        // 原支付订单用 pay_trace + pay_time 定位。
        $result = $this->post('pay/open/refund', [
            'pay_ver' => '202',
            'service_id' => '030',
            'merchant_no' => (string) ($configuration['merchant_no'] ?? ''),
            'terminal_id' => (string) ($configuration['terminal_id'] ?? ''),
            'terminal_trace' => $refund->refund_no,
            'terminal_time' => now()->format('YmdHis'),
            'pay_trace' => $payment->payment_no,
            'pay_time' => ($payment->created_at ?? now())->format('YmdHis'),
            'refund_fee' => (string) $refund->refund_external_amount,
        ], (int) ($configuration['timeout_seconds'] ?? 15));

        return [
            'status' => ($result['return_code'] ?? '') === '01' ? 'PROCESSING' : 'FAILED',
            'refund_no' => $result['out_refund_no'] ?? $refund->refund_no,
            'raw' => $result,
        ];
    }

    public function queryRefund(Refund $refund): array
    {
        $configuration = $this->settings->effective();
        // 文档 4.9 退款订单查询：路径为 queryrefund，service_id=031，按退款流水号 + 退款时间查询。
        $result = $this->post('pay/open/queryrefund', [
            'pay_ver' => '202',
            'service_id' => '031',
            'merchant_no' => (string) ($configuration['merchant_no'] ?? ''),
            'terminal_id' => (string) ($configuration['terminal_id'] ?? ''),
            'pay_trace' => $refund->refund_no,
            'pay_time' => ($refund->created_at ?? now())->format('YmdHis'),
        ], (int) ($configuration['timeout_seconds'] ?? 15));

        return [
            'status' => ($result['return_code'] ?? '') === '01' ? 'SUCCESS' : 'PROCESSING',
            'raw' => $result,
        ];
    }

    public function parseRefundNotification(array $headers, string $body): array
    {
        $payload = json_decode($body, true);
        if (! is_array($payload)) {
            $payload = [];
            parse_str($body, $payload);
        }

        return [
            'provider' => 'saobei',
            // 退款回调同样以 pay_trace 回传退款时的终端流水号，即本系统 refund_no。
            'refund_no' => (string) ($payload['pay_trace'] ?? $payload['out_refund_no'] ?? ''),
            'status' => ($payload['return_code'] ?? '') === '01' ? 'SUCCESS' : 'FAILED',
            'raw' => $payload,
        ];
    }

    /** @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function post(string $path, array $payload, int $timeout): array
    {
        $payload['key_sign'] = $this->sign($payload, (string) ($this->settings->effective()['terminal_key'] ?? ''));
        try {
            $response = Http::asForm()->timeout($timeout)->post(self::BASE_URL.$path, $payload);
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['payment' => '扫呗支付通道连接失败，请稍后重试。']);
        }
        $result = $response->json();
        if (! is_array($result)) {
            throw ValidationException::withMessages(['payment' => '扫呗支付通道返回异常。']);
        }
        if (($result['return_code'] ?? '') !== '01') {
            throw ValidationException::withMessages(['payment' => '扫呗支付失败：'.(string) ($result['return_msg'] ?? '未知错误')]);
        }

        return $result;
    }

    /** @param array<string,mixed> $payload */
    private function sign(array $payload, string $terminalKey): string
    {
        unset($payload['key_sign']);
        ksort($payload);
        $pairs = [];
        foreach ($payload as $key => $value) {
            // 文档 2.5：未赋值（null）字段不参与签名，赋值为空字符串的字段必须参与（attach=）。
            if ($value === null || is_array($value)) {
                continue;
            }
            $pairs[] = $key.'='.$value;
        }

        return md5(implode('&', $pairs).'&access_token='.$terminalKey);
    }
}
