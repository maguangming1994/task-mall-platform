<?php

namespace Tests\Unit;

use App\Models\User;
use App\Modules\Auth\Services\WechatProviderSettingsService;
use App\Modules\Payment\Models\Payment;
use App\Modules\Refund\Models\Refund;
use App\Modules\Saobei\Services\SaobeiPaymentSettingsService;
use App\Modules\Saobei\Services\SaobeiPayV3Gateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SaobeiPayV3GatewayTest extends TestCase
{
    private const TERMINAL_KEY = 'TEST-TERMINAL-KEY';

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(SaobeiPaymentSettingsService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('effective')->andReturn([
                'driver' => 'saobei',
                'inst_no' => 'INST001',
                'merchant_no' => 'MERCHANT001',
                'terminal_id' => 'TERMINAL01',
                'terminal_key' => self::TERMINAL_KEY,
                'notify_url' => 'https://example.test/api/v1/payment-notifications/saobei',
                'refund_notify_url' => 'https://example.test/api/v1/refund-notifications/saobei',
                'timeout_seconds' => 5,
            ]);
        });
        $this->mock(WechatProviderSettingsService::class);
    }

    public function test_signed_notification_is_parsed_as_success(): void
    {
        $payload = $this->signedPayload([
            'return_code' => '01',
            'result_code' => '01',
            'pay_trace' => 'P20261204120000ABCD',
            'out_trade_no' => 'SB20261204001',
            'total_fee' => '100',
        ]);

        $trade = $this->gateway()->parseNotification([], (string) json_encode($payload));

        $this->assertSame('SUCCESS', $trade['trade_state']);
        $this->assertSame('P20261204120000ABCD', $trade['payment_no']);
        $this->assertSame('SB20261204001', $trade['provider_trade_no']);
        $this->assertSame(100, $trade['cash_amount']);
    }

    public function test_notification_without_signature_is_rejected(): void
    {
        $this->expectException(HttpException::class);

        $this->gateway()->parseNotification([], (string) json_encode([
            'return_code' => '01',
            'result_code' => '01',
            'pay_trace' => 'P20261204120000ABCD',
            'total_fee' => '100',
        ]));
    }

    public function test_notification_with_invalid_signature_is_rejected(): void
    {
        $this->expectException(HttpException::class);

        $this->gateway()->parseNotification([], (string) json_encode([
            'return_code' => '01',
            'result_code' => '01',
            'pay_trace' => 'P20261204120000ABCD',
            'total_fee' => '100',
            'key_sign' => 'invalid',
        ]));
    }

    public function test_business_failure_is_not_treated_as_paid(): void
    {
        $payload = $this->signedPayload([
            'return_code' => '01',
            'result_code' => '02',
            'pay_trace' => 'P20261204120000ABCD',
            'out_trade_no' => 'SB20261204001',
            'total_fee' => '100',
        ]);

        $trade = $this->gateway()->parseNotification([], (string) json_encode($payload));

        $this->assertSame('PAYERROR', $trade['trade_state']);
    }

    public function test_prepare_reuses_payment_created_at_as_terminal_time(): void
    {
        Http::fake([
            'pay.lcsw.cn/lcsw/pay/open/wappay' => Http::response([
                'return_code' => '01',
                'result_code' => '01',
                'pay_url' => 'https://pay.test/cashier/1',
            ]),
        ]);

        $payment = new Payment([
            'payment_no' => 'P20261204120000ABCD',
            'scene' => 'h5-browser',
            'cash_amount' => 100,
            'status' => 'pending',
        ]);
        $payment->created_at = Carbon::parse('2026-12-04 12:00:00');

        $result = $this->gateway()->prepare($payment, new User());

        $this->assertSame('https://pay.test/cashier/1', $result['pay_url']);
        Http::assertSent(fn (Request $request): bool => $request['terminal_time'] === '20261204120000'
            && $request['terminal_trace'] === 'P20261204120000ABCD'
            && filled($request['key_sign']));
    }

    public function test_refund_result_is_normalized_for_refund_service(): void
    {
        Http::fake([
            'pay.lcsw.cn/lcsw/pay/open/refund' => Http::response([
                'return_code' => '01',
                'result_code' => '01',
                'out_refund_no' => 'SB-REFUND-001',
            ]),
        ]);

        $payment = new Payment([
            'payment_no' => 'P20261204120000ABCD',
            'scene' => 'wechat-mini',
            'cash_amount' => 100,
            'status' => 'succeeded',
        ]);
        $payment->created_at = Carbon::parse('2026-12-04 12:00:00');
        $refund = new Refund(['refund_no' => 'R20261204120100', 'refund_external_amount' => 100]);
        $refund->created_at = Carbon::parse('2026-12-04 12:01:00');

        $result = $this->gateway()->refund($payment, $refund);

        $this->assertSame('PROCESSING', $result['refund_state']);
        $this->assertSame('R20261204120100', $result['refund_no']);
        $this->assertSame('SB-REFUND-001', $result['provider_refund_no']);
        $this->assertSame(100, $result['refund_amount']);
        $this->assertNotEmpty($result['notification_id']);
        $this->assertSame('saobei', $result['provider']);
    }

    public function test_refund_business_failure_is_rejected(): void
    {
        Http::fake([
            'pay.lcsw.cn/lcsw/pay/open/refund' => Http::response([
                'return_code' => '01',
                'result_code' => '02',
                'return_msg' => '退款失败',
            ]),
        ]);

        $payment = new Payment([
            'payment_no' => 'P20261204120000ABCD',
            'scene' => 'wechat-mini',
            'cash_amount' => 100,
            'status' => 'succeeded',
        ]);
        $payment->created_at = Carbon::parse('2026-12-04 12:00:00');
        $refund = new Refund(['refund_no' => 'R20261204120100', 'refund_external_amount' => 100]);
        $refund->created_at = Carbon::parse('2026-12-04 12:01:00');

        $this->expectException(ValidationException::class);

        $this->gateway()->refund($payment, $refund);
    }

    public function test_active_query_event_changes_when_trade_state_changes(): void
    {
        Http::fakeSequence()
            ->push(['return_code' => '01', 'result_code' => '01', 'trade_state' => 'NOTPAY'])
            ->push(['return_code' => '01', 'result_code' => '01', 'trade_state' => 'SUCCESS', 'total_fee' => '100']);

        $payment = new Payment([
            'payment_no' => 'P20261204120000ABCD',
            'scene' => 'wechat-mini',
            'cash_amount' => 100,
            'status' => 'pending',
        ]);
        $payment->created_at = Carbon::parse('2026-12-04 12:00:00');

        $first = $this->gateway()->query($payment);
        $second = $this->gateway()->query($payment);

        $this->assertSame('NOTPAY', $first['trade_state']);
        $this->assertSame('SUCCESS', $second['trade_state']);
        $this->assertNotSame($first['notification_id'], $second['notification_id']);
    }

    private function gateway(): SaobeiPayV3Gateway
    {
        return app(SaobeiPayV3Gateway::class);
    }

    /**
     * @param  array<string,mixed>  $payload
     * @return array<string,mixed>
     */
    private function signedPayload(array $payload): array
    {
        $payload['key_sign'] = $this->sign($payload);

        return $payload;
    }

    /** @param array<string,mixed> $payload */
    private function sign(array $payload): string
    {
        unset($payload['key_sign']);
        ksort($payload);
        $pairs = [];
        foreach ($payload as $key => $value) {
            if ($value === null || is_array($value)) {
                continue;
            }
            $pairs[] = $key.'='.$value;
        }

        return md5(implode('&', $pairs).'&access_token='.self::TERMINAL_KEY);
    }
}