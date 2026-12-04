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
            // 与支付查询/退款/关单的 pay_time 使用同一时间源，保证接口间可精确匹配。
            'terminal_time' => ($payment->created_at ?? now())->format('YmdHis'),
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
        $this->assertSignature($payload);

        $success = $this->isPaymentSuccess($payload);
        // 文档 4.10：pay_trace 才是支付时的终端流水号（本系统 payment_no），out_trade_no 是扫呗订单号。
        $paymentNo = (string) ($payload['pay_trace'] ?? $payload['terminal_trace'] ?? '');
        $providerTradeNo = $payload['out_trade_no'] ?? $payload['transaction_id'] ?? null;
        $tradeState = $success ? 'SUCCESS' : 'PAYERROR';

        return [
            'provider' => 'saobei',
            'notification_id' => (string) ($providerTradeNo ?? hash('sha256', $paymentNo.'|'.($payload['terminal_time'] ?? $body))).':'.$tradeState,
            'event_type' => 'TRANSACTION',
            'trade_state' => $tradeState,
            'payment_no' => $paymentNo,
            'provider_trade_no' => $providerTradeNo,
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
        ], (int) ($configuration['timeout_seconds'] ?? 15), false);
        // return_code=01 只代表查询成功，是否已支付必须以 trade_state 为准，不能只看 result_code。
        $resultCode = (string) ($result['result_code'] ?? '');
        $state = strtoupper((string) ($result['trade_state'] ?? ''));
        $success = ($result['return_code'] ?? '') === '01'
            && ($resultCode === '' || $resultCode === '01')
            && in_array($state, ['SUCCESS', 'TRADE_SUCCESS'], true);
        $tradeState = $success ? 'SUCCESS' : ($state !== '' ? $state : 'NOTPAY');

        return [
            'provider' => 'saobei',
            // 查询结果状态可能从 NOTPAY 变为 SUCCESS，事件号必须随状态变化，否则幂等会把后续成功结果丢弃。
            'notification_id' => 'query:'.$payment->payment_no.':'.$tradeState,
            'event_type' => 'ACTIVE_QUERY',
            'trade_state' => $tradeState,
            'payment_no' => $payment->payment_no,
            'provider_trade_no' => $result['out_trade_no'] ?? $result['transaction_id'] ?? null,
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
            'terminal_time' => ($payment->created_at ?? now())->format('YmdHis'),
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
            'terminal_time' => ($refund->created_at ?? now())->format('YmdHis'),
            'pay_trace' => $payment->payment_no,
            'pay_time' => ($payment->created_at ?? now())->format('YmdHis'),
            'refund_fee' => (string) $refund->refund_external_amount,
        ], (int) ($configuration['timeout_seconds'] ?? 15));

        $providerRefundNo = (string) ($result['out_refund_no'] ?? $result['refund_no'] ?? $refund->refund_no);

        return [
            'provider' => 'saobei',
            // 退款提交成功即进入处理中，后续状态由退款回调或主动查询推进。
            'notification_id' => 'refund-submit:'.$refund->refund_no,
            'event_type' => 'REFUND.SUBMIT',
            'refund_no' => $refund->refund_no,
            'provider_refund_no' => $providerRefundNo,
            'refund_state' => 'PROCESSING',
            'refund_amount' => (int) $refund->refund_external_amount,
            'raw_resource' => $result,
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
        ], (int) ($configuration['timeout_seconds'] ?? 15), false);

        $state = strtoupper((string) ($result['refund_state'] ?? $result['refund_status'] ?? $result['trade_state'] ?? ''));
        $refundState = match (true) {
            in_array($state, ['SUCCESS', 'REFUND_SUCCESS', 'TRADE_SUCCESS'], true) => 'SUCCESS',
            in_array($state, ['FAILED', 'CLOSED', 'ABNORMAL', 'REFUND_FAIL'], true) => 'FAILED',
            default => 'PROCESSING',
        };
        $providerRefundNo = (string) ($result['out_refund_no'] ?? $result['refund_no'] ?? $refund->refund_no);

        return [
            'provider' => 'saobei',
            'notification_id' => 'query-refund:'.$refund->refund_no.':'.$refundState,
            'event_type' => 'REFUND.QUERY',
            'refund_no' => $refund->refund_no,
            'provider_refund_no' => $providerRefundNo,
            'refund_state' => $refundState,
            'refund_amount' => (int) $refund->refund_external_amount,
            'raw_resource' => $result,
        ];
    }

    public function parseRefundNotification(array $headers, string $body): array
    {
        $payload = json_decode($body, true);
        if (! is_array($payload)) {
            $payload = [];
            parse_str($body, $payload);
        }
        if ($payload === []) {
            abort(400, 'Invalid Saobei refund notification.');
        }
        $this->assertSignature($payload);

        $refundNo = (string) ($payload['pay_trace'] ?? $payload['out_refund_no'] ?? '');
        $state = $this->refundNotificationState($payload);
        $providerRefundNo = (string) ($payload['out_refund_no'] ?? $payload['refund_no'] ?? $refundNo);

        return [
            'provider' => 'saobei',
            'notification_id' => 'refund-notify:'.$refundNo.':'.$state.':'.($payload['time_end'] ?? $payload['terminal_time'] ?? ''),
            'event_type' => 'REFUND.NOTIFY',
            'refund_no' => $refundNo,
            'provider_refund_no' => $providerRefundNo,
            'refund_state' => $state,
            'refund_amount' => (int) ($payload['refund_fee'] ?? $payload['total_fee'] ?? 0),
            'raw_resource' => $payload,
        ];
    }

    /** @param array<string,mixed> $payload */
    private function assertSignature(array $payload): void
    {
        $signature = (string) ($payload['key_sign'] ?? '');
        $expected = $this->sign($payload, (string) ($this->settings->effective()['terminal_key'] ?? ''));
        if ($signature === '' || ! hash_equals($expected, $signature)) {
            abort(401, 'Invalid Saobei signature.');
        }
    }

    /** @param array<string,mixed> $payload */
    private function isPaymentSuccess(array $payload): bool
    {
        if ((string) ($payload['return_code'] ?? '') !== '01') {
            return false;
        }
        $resultCode = (string) ($payload['result_code'] ?? '');
        $tradeState = strtoupper((string) ($payload['trade_state'] ?? ''));

        return $resultCode === '01'
            || ($resultCode === '' && in_array($tradeState, ['SUCCESS', 'TRADE_SUCCESS'], true));
    }

    /**
     * 退款回调状态：优先使用明确的退款状态字段，缺失时再回落到 result_code。
     *
     * @param  array<string,mixed>  $payload
     */
    private function refundNotificationState(array $payload): string
    {
        $state = strtoupper((string) ($payload['refund_state'] ?? $payload['refund_status'] ?? $payload['trade_state'] ?? ''));
        if (in_array($state, ['SUCCESS', 'REFUND_SUCCESS'], true)) {
            return 'SUCCESS';
        }
        if (in_array($state, ['FAILED', 'CLOSED', 'ABNORMAL', 'REFUND_FAIL'], true)) {
            return 'FAILED';
        }
        if (($payload['return_code'] ?? '') === '01' && ($payload['result_code'] ?? '') === '01') {
            return 'SUCCESS';
        }
        if (($payload['return_code'] ?? '') === '02' || ($payload['result_code'] ?? '') === '02') {
            return 'FAILED';
        }

        return 'PROCESSING';
    }

    /**
     * @param  array<string,mixed>  $payload
     * @return array<string,mixed>
     */
    private function post(string $path, array $payload, int $timeout, bool $requireBusinessSuccess = true): array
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
        // 文档 2.4：return_code 只代表通信成功，业务结果必须再看 result_code。
        if ($requireBusinessSuccess && array_key_exists('result_code', $result) && (string) $result['result_code'] !== '01') {
            throw ValidationException::withMessages(['payment' => '扫呗支付失败：'.(string) ($result['return_msg'] ?? '业务处理失败')]);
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
