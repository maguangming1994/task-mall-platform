<?php

namespace Tests\Feature;

use App\Modules\Yunlaba\Services\YunlabaClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class YunlabaSignatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_callback_signature_accepts_documented_five_field_scheme(): void
    {
        $secret = 'verify-callback-secret';
        config()->set('services.yunlaba.app_secret', $secret);
        $client = app(YunlabaClient::class);

        $payload = [
            'body' => '{"order_id":"123","delivery_status":"accepted"}',
            'cmd' => 'order.DeliveryStateSync',
            'source' => '9139',
            'timestamp' => '1796473106',
            'version' => 'v1.0',
        ];
        $payload['sign'] = strtoupper(md5(
            'body='.$payload['body']
            .'&cmd='.$payload['cmd']
            .'&source='.$payload['source']
            .'&timestamp='.$payload['timestamp']
            .'&version='.$payload['version']
            .$secret
        ));

        $result = $client->callbackSignatureValidation($payload);
        $this->assertTrue($result['valid']);
        $this->assertSame('documented', $result['scheme']);

        // 回调额外携带 traceId 等字段时，五字段口径仍应通过。
        $payload['traceId'] = 'trace-abc';
        $this->assertTrue($client->callbackSignatureIsValid($payload));
    }

    public function test_callback_signature_also_accepts_all_field_scheme(): void
    {
        $secret = 'verify-callback-secret';
        config()->set('services.yunlaba.app_secret', $secret);
        $client = app(YunlabaClient::class);

        $payload = [
            'body' => '{"order_id":"123"}',
            'cmd' => 'order.DeliveryStateSync',
            'source' => '9139',
            'timestamp' => '1796473106',
            'version' => 'v1.0',
            'traceId' => 'trace-abc',
        ];
        $payload['sign'] = strtoupper(md5(
            'body='.$payload['body']
            .'&cmd='.$payload['cmd']
            .'&source='.$payload['source']
            .'&timestamp='.$payload['timestamp']
            .'&traceId='.$payload['traceId']
            .'&version='.$payload['version']
            .$secret
        ));

        $result = $client->callbackSignatureValidation($payload);
        $this->assertTrue($result['valid']);
        $this->assertSame('all', $result['scheme']);
    }

    public function test_callback_signature_rejects_tampered_payload(): void
    {
        $secret = 'verify-callback-secret';
        config()->set('services.yunlaba.app_secret', $secret);
        $client = app(YunlabaClient::class);

        $payload = [
            'body' => '{"order_id":"123"}',
            'cmd' => 'order.DeliveryStateSync',
            'source' => '9139',
            'timestamp' => '1796473106',
            'version' => 'v1.0',
            'sign' => strtoupper(md5('body={"order_id":"123"}'.'&cmd=order.DeliveryStateSync&source=9139&timestamp=1796473106&version=v1.0'.$secret)),
        ];
        $payload['source'] = '9999';

        $this->assertFalse($client->callbackSignatureIsValid($payload));
    }
}
