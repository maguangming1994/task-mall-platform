<?php

namespace Tests\Unit;

use App\Modules\Payment\Services\WechatPaymentSettingsService;
use App\Modules\Payment\Services\WechatPayV2Gateway;
use Mockery\MockInterface;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class WechatPayV2GatewayTest extends TestCase
{
    private const API_KEY = '12345678901234567890123456789012';

    /** @var array<string,mixed> */
    private array $configuration = [];

    /** @var array{string,string}|null */
    private static ?array $certificatePair = null;

    protected function setUp(): void
    {
        parent::setUp();
        [$privateKey, $certificate] = $this->certificatePair();
        $this->configuration = [
            'driver' => 'wechat',
            'api_version' => 'v2',
            'merchant_id' => '1524189611',
            'api_key' => self::API_KEY,
            'merchant_certificate' => $certificate,
            'merchant_private_key' => $privateKey,
            'notify_url' => 'https://example.test/api/v1/payment-notifications/wechat',
            'refund_notify_url' => 'https://example.test/api/v1/refund-notifications/wechat',
            'timeout_seconds' => 5,
            'mini_app_id' => 'wx1234567890abcdef',
            'official_account_app_id' => 'wx1234567890abcdef',
        ];
        $this->mock(WechatPaymentSettingsService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('effective')->andReturn($this->configuration);
        });
    }

    public function test_signed_payment_notification_is_parsed_as_success(): void
    {
        $data = $this->signed([
            'return_code' => 'SUCCESS',
            'result_code' => 'SUCCESS',
            'out_trade_no' => 'P20261204000001',
            'transaction_id' => '4200000000000000001',
            'total_fee' => '100',
            'time_end' => '20261204120000',
        ]);

        $trade = $this->gateway()->parseNotification([], $this->xml($data));

        $this->assertSame('SUCCESS', $trade['trade_state']);
        $this->assertSame('P20261204000001', $trade['payment_no']);
        $this->assertSame('4200000000000000001', $trade['provider_trade_no']);
        $this->assertSame(100, $trade['cash_amount']);
        $this->assertNotNull($trade['success_time']);
    }

    public function test_notification_with_wrong_signature_is_rejected(): void
    {
        $data = $this->signed([
            'return_code' => 'SUCCESS',
            'result_code' => 'SUCCESS',
            'out_trade_no' => 'P20261204000002',
            'transaction_id' => '4200000000000000002',
            'total_fee' => '100',
        ]);
        $data['sign'] = str_repeat('A', 32);

        $this->expectException(HttpException::class);
        $this->gateway()->parseNotification([], $this->xml($data));
    }

    public function test_refund_notification_req_info_is_decrypted(): void
    {
        $info = [
            'out_refund_no' => 'R20261204000001',
            'refund_id' => '5030000000000000001',
            'refund_status' => 'SUCCESS',
            'refund_fee' => '100',
            'total_fee' => '100',
            'success_time' => '2026-12-04 12:00:00',
        ];
        $cipher = openssl_encrypt($this->xml($info), 'aes-256-ecb', strtolower(md5(self::API_KEY)), OPENSSL_RAW_DATA);
        $data = $this->signed([
            'return_code' => 'SUCCESS',
            'appid' => $this->configuration['mini_app_id'],
            'mch_id' => $this->configuration['merchant_id'],
            'nonce_str' => 'abcdef1234567890',
            'req_info' => base64_encode((string) $cipher),
        ]);

        $refund = $this->gateway()->parseRefundNotification([], $this->xml($data));

        $this->assertSame('SUCCESS', $refund['refund_state']);
        $this->assertSame('R20261204000001', $refund['refund_no']);
        $this->assertSame('5030000000000000001', $refund['provider_refund_no']);
        $this->assertSame(100, $refund['refund_amount']);
        $this->assertNotNull($refund['success_time']);
    }

    private function gateway(): WechatPayV2Gateway
    {
        return new WechatPayV2Gateway(app(WechatPaymentSettingsService::class));
    }

    /** @param array<string,string> $data
     * @return array<string,string>
     */
    private function signed(array $data): array
    {
        $data['sign'] = $this->sign($data);

        return $data;
    }

    /** @param array<string,string> $data */
    private function sign(array $data): string
    {
        unset($data['sign']);
        $data = array_filter($data, fn ($value) => $value !== '' && $value !== null);
        ksort($data);
        $pairs = [];
        foreach ($data as $key => $value) {
            $pairs[] = $key.'='.$value;
        }

        return strtoupper(md5(implode('&', $pairs).'&key='.self::API_KEY));
    }

    /** @param array<string,string> $data */
    private function xml(array $data): string
    {
        $xml = '<xml>';
        foreach ($data as $key => $value) {
            $xml .= '<'.$key.'><![CDATA['.$value.']]></'.$key.'>';
        }

        return $xml.'</xml>';
    }

    /** @return array{string,string} */
    private function certificatePair(): array
    {
        if (self::$certificatePair !== null) {
            return self::$certificatePair;
        }
        $opensslConfig = dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'extras'.DIRECTORY_SEPARATOR.'ssl'.DIRECTORY_SEPARATOR.'openssl.cnf';
        $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        if (is_file($opensslConfig)) {
            $options['config'] = $opensslConfig;
        }
        $key = openssl_pkey_new($options);
        openssl_pkey_export($key, $privateKey, null, $options);
        $csr = openssl_csr_new(['commonName' => 'task-mall.test'], $key, [...$options, 'digest_alg' => 'sha256']);
        $certificate = openssl_csr_sign($csr, null, $key, 30, [...$options, 'digest_alg' => 'sha256']);
        openssl_x509_export($certificate, $certificatePem);

        return self::$certificatePair = [$privateKey, $certificatePem];
    }
}
