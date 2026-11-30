<?php

namespace Tests\Unit;

use App\Modules\Saobei\Services\SaobeiCbkClient;
use App\Modules\Saobei\Services\SaobeiPaymentSettingsService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;
use Tests\TestCase;

class SaobeiCbkClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(SaobeiPaymentSettingsService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('effective')->andReturn([
                'driver' => 'saobei',
                'inst_no' => 'INST001',
                'brand_no' => 'BRAND001',
                'terminal_key' => 'CBK-KEY',
                'platform_account_no' => 'PLATFORM',
                'timeout_seconds' => 5,
            ]);
        });
    }

    private function client(): SaobeiCbkClient
    {
        return app(SaobeiCbkClient::class);
    }

    /** 多收款方逐笔冻结，平台自留份额不产生划拨流水。 */
    public function test_split_freezes_each_receiver_and_skips_platform_share(): void
    {
        Http::fake(['mch.lcsw.cn/lcsw/account/open/dotrans' => Http::response(['return_code' => '01', 'return_msg' => 'OK'])]);

        $result = $this->client()->split([
            'out_order_no' => 'PLAN0001',
            'total_cents' => 1500,
            'items' => [
                ['account_no' => 'RUNNER', 'amount_cents' => 800, 'ratio_bps' => 8000, 'role' => 'runner'],
                ['account_no' => 'PLATFORM', 'amount_cents' => 200, 'ratio_bps' => 0, 'role' => 'platform'],
                ['account_no' => 'STORE', 'amount_cents' => 500, 'ratio_bps' => 5000, 'role' => 'store'],
            ],
        ]);

        $this->assertSame([0 => 'PLAN0001-1', 2 => 'PLAN0001-3'], $result['trade_nos']);
        Http::assertSentCount(2);
        Http::assertSent(function (Request $request): bool {
            $body = json_decode($request->body(), true);

            return $request->url() === 'https://mch.lcsw.cn/lcsw/account/open/dotrans'
                && $body['trans_type'] === '5'
                && $body['account_out'] === 'PLATFORM'
                && $body['account_in'] === 'RUNNER'
                && $body['amt'] === '800'
                && $body['trade_no'] === 'PLAN0001-1'
                && $body['inst_no'] === 'INST001'
                && ! empty($body['trace_no'])
                && ! empty($body['key_sign']);
        });
    }

    /** 第二笔冻结失败时，已冻结的第一笔必须撤销，不能留下孤儿冻结。 */
    public function test_split_undoes_frozen_trades_when_a_later_trade_fails(): void
    {
        Http::fake(function (Request $request) {
            $body = json_decode($request->body(), true);
            if (str_contains($request->url(), 'dotrans') && ($body['account_in'] ?? '') === 'STORE') {
                return Http::response(['return_code' => '99', 'return_msg' => '账户异常']);
            }

            return Http::response(['return_code' => '01', 'return_msg' => 'OK']);
        });

        try {
            $this->client()->split([
                'out_order_no' => 'PLAN0002',
                'total_cents' => 1300,
                'items' => [
                    ['account_no' => 'RUNNER', 'amount_cents' => 800, 'ratio_bps' => 8000, 'role' => 'runner'],
                    ['account_no' => 'STORE', 'amount_cents' => 500, 'ratio_bps' => 5000, 'role' => 'store'],
                ],
            ]);
            $this->fail('第二笔冻结失败应当抛出异常。');
        } catch (ValidationException) {
            // 预期异常。
        }

        Http::assertSent(function (Request $request): bool {
            $body = json_decode($request->body(), true);

            return str_contains($request->url(), 'account/open/business/finishOrder')
                && $body['trans_type'] === '2'
                && $body['trade_no'] === 'PLAN0002-1';
        });
    }

    /** 结算按冻结流水逐笔完结，退回按原分账流水退回，平台自留不退。 */
    public function test_finish_and_reverse_use_original_trade_numbers(): void
    {
        Http::fake(['*' => Http::response(['return_code' => '01', 'return_msg' => 'OK'])]);
        $client = $this->client();

        $client->finish('PLAN0003', [0 => 'T-RUNNER', 2 => 'T-STORE']);
        Http::assertSent(function (Request $request): bool {
            $body = json_decode($request->body(), true);

            return str_contains($request->url(), 'account/open/business/finishOrder')
                && $body['trans_type'] === '1'
                && $body['trade_no'] === 'T-STORE';
        });

        $client->reverse([
            'out_order_no' => 'PLAN0003',
            'refund_no' => 'RV1',
            'amount_cents' => 500,
            'trade_nos' => [0 => 'T-RUNNER'],
            'items' => [
                ['account_no' => 'RUNNER', 'amount_cents' => 400, 'index' => 0],
                ['account_no' => 'PLATFORM', 'amount_cents' => 100, 'index' => 1],
            ],
        ]);
        Http::assertSent(function (Request $request): bool {
            $body = json_decode($request->body(), true);

            return str_contains($request->url(), 'account/open/allocateRefund')
                && $body['sub_trade_no'] === 'T-RUNNER'
                && $body['allocate_amt'] === '400'
                && $body['trade_no'] === 'RV1-1';
        });
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'allocateRefund')
            && (json_decode($request->body(), true)['allocate_amt'] ?? '') === '100');
    }

    /** 开户走账户域名与 v2 路径，余额查询使用文档规定的小写路径。 */
    public function test_account_endpoints_match_document(): void
    {
        Http::fake(['*' => Http::response(['return_code' => '01', 'return_msg' => 'OK'])]);
        $client = $this->client();

        $client->createAccount(['identity_id' => 'ID-1', 'register_type' => '1']);
        $client->queryBalance('RUNNER');
        $client->addAccount(['account_no' => 'RUNNER', 'amt' => '100']);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://open-account.lcsw.cn/account/open/v2/createAccount');
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://mch.lcsw.cn/lcsw/account/open/querybalance');
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://mch.lcsw.cn/lcsw/account/open/doRecharge');
    }
}
