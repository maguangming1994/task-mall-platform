<?php

namespace App\Modules\Saobei\Services;

use App\Modules\Saobei\Contracts\SaobeiCbkGateway;

class LocalSaobeiCbkClient implements SaobeiCbkGateway
{
    public function queryBalance(string $accountNo): array
    {
        abort_unless(app()->environment(['local', 'testing']), 503, 'Local CBK client is disabled.');

        return ['return_code' => '01', 'return_msg' => 'OK', 'account_no' => $accountNo, 'balance' => '99999999'];
    }

    public function split(array $plan): array
    {
        abort_unless(app()->environment(['local', 'testing']), 503, 'Local CBK client is disabled.');

        // 与真实客户端一致：逐笔冻结，返回分账项索引 => 分账流水号。
        $tradeNos = [];
        foreach ($plan['items'] as $index => $item) {
            $tradeNos[$index] = 'local-'.$plan['out_order_no'].'-'.($index + 1);
        }

        return [
            'return_code' => '01',
            'return_msg' => 'OK',
            'split_no' => 'local-split-'.$plan['out_order_no'],
            'trade_nos' => $tradeNos,
        ];
    }

    public function finish(string $orderNo, array $tradeNos = []): array
    {
        abort_unless(app()->environment(['local', 'testing']), 503, 'Local CBK client is disabled.');

        return [
            'return_code' => '01',
            'return_msg' => 'OK',
            'finish_no' => 'local-finish-'.$orderNo,
            'finished_trade_nos' => array_values($tradeNos),
        ];
    }

    public function reverse(array $payload): array
    {
        abort_unless(app()->environment(['local', 'testing']), 503, 'Local CBK client is disabled.');

        return ['return_code' => '01', 'return_msg' => 'OK', 'refund_no' => 'local-reverse-'.$payload['refund_no']];
    }

    public function createAccount(array $payload): array
    {
        abort_unless(app()->environment(['local', 'testing']), 503, 'Local CBK client is disabled.');

        return ['return_code' => '01', 'return_msg' => 'OK', 'account_no' => 'local-cbk-'.substr(hash('sha256', json_encode($payload)), 0, 16)];
    }

    public function addAccount(array $payload): array
    {
        abort_unless(app()->environment(['local', 'testing']), 503, 'Local CBK client is disabled.');

        return ['return_code' => '01', 'return_msg' => 'OK'];
    }
}
