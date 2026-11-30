<?php

namespace App\Modules\Saobei\Services;

use App\Models\User;
use App\Modules\Payment\Models\Payment;
use App\Modules\Refund\Models\Refund;
use App\Modules\Saobei\Contracts\SaobeiPayGateway;

class LocalSaobeiPayGateway implements SaobeiPayGateway
{
    public function channel(): string
    {
        return 'saobei';
    }

    public function prepare(Payment $payment, User $user): array
    {
        abort_unless(app()->environment(['local', 'testing']), 503, 'Local Saobei gateway is disabled.');
        $prepay = 'local_saobei_'.strtolower($payment->payment_no);
        if ($payment->scene === 'h5-browser') {
            return ['kind' => 'saobei_h5', 'pay_url' => "https://pay.local.invalid/saobei/{$prepay}", 'sandbox' => true];
        }

        return [
            'kind' => $payment->scene === 'wechat-mini' ? 'saobei_mini' : 'saobei_jsapi',
            'appId' => 'local-saobei-app-id',
            'timeStamp' => (string) now()->timestamp,
            'nonceStr' => substr(hash('sha256', $payment->payment_no), 0, 24),
            'package' => 'prepay_id='.$prepay,
            'signType' => 'MD5',
            'paySign' => strtoupper(md5($payment->payment_no)),
            'sandbox' => true,
        ];
    }

    public function parseNotification(array $headers, string $body): array
    {
        abort_unless(app()->environment(['local', 'testing']), 403, 'Local Saobei gateway is disabled.');
        $payload = json_decode($body, true);
        abort_unless(is_array($payload) && isset($payload['payment_no']), 400, 'Invalid local Saobei notification.');
        $state = (string) ($payload['trade_state'] ?? 'SUCCESS');

        return [
            'provider' => 'saobei',
            'notification_id' => (string) ($payload['notification_id'] ?? hash('sha256', $body)),
            'event_type' => 'TRANSACTION',
            'trade_state' => $state,
            'payment_no' => (string) $payload['payment_no'],
            'provider_trade_no' => $payload['provider_trade_no'] ?? null,
            'cash_amount' => (int) ($payload['cash_amount'] ?? 0),
            'success_time' => $payload['success_time'] ?? now()->toIso8601String(),
            'raw_resource' => $payload,
        ];
    }

    public function query(Payment $payment): array
    {
        abort_unless(app()->environment(['local', 'testing']), 503, 'Local Saobei gateway is disabled.');

        return [
            'provider' => 'saobei',
            'notification_id' => 'query:'.$payment->payment_no,
            'event_type' => 'ACTIVE_QUERY',
            'trade_state' => 'NOTPAY',
            'payment_no' => $payment->payment_no,
        ];
    }

    public function close(Payment $payment): void
    {
        abort_unless(app()->environment(['local', 'testing']), 503, 'Local Saobei gateway is disabled.');
    }

    public function refund(Payment $payment, Refund $refund): array
    {
        abort_unless(app()->environment(['local', 'testing']), 503, 'Local Saobei gateway is disabled.');

        return ['status' => 'PROCESSING', 'refund_no' => 'local-saobei-refund-'.$refund->id];
    }

    public function queryRefund(Refund $refund): array
    {
        abort_unless(app()->environment(['local', 'testing']), 503, 'Local Saobei gateway is disabled.');

        return ['status' => 'SUCCESS'];
    }

    public function parseRefundNotification(array $headers, string $body): array
    {
        abort_unless(app()->environment(['local', 'testing']), 403, 'Local Saobei gateway is disabled.');
        $payload = json_decode($body, true);

        return ['provider' => 'saobei', 'refund_no' => (string) ($payload['out_refund_no'] ?? ''), 'status' => (string) ($payload['status'] ?? 'SUCCESS'), 'raw' => $payload];
    }
}
