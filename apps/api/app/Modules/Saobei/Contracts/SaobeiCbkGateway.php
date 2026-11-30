<?php

namespace App\Modules\Saobei\Contracts;

interface SaobeiCbkGateway
{
    /** @return array<string,mixed> */
    public function queryBalance(string $accountNo): array;

    /**
     * 分账预下单（冻结待分账资金）。
     *
     * @param  array{out_order_no:string,total_cents:int,items:array<int,array{account_no:string,amount_cents:int,ratio_bps:int,role:string}>}  $plan
     * @return array<string,mixed> 成功时返回 trade_nos：分账项索引 => CBK 分账流水号，平台自留份额不产生流水。
     */
    public function split(array $plan): array;

    /**
     * 订单完结（解冻并划拨冻结资金）。
     *
     * @param  array<int,string>  $tradeNos  split 返回的各笔分账流水号；为空时按 out_order_no 整单完结。
     * @return array<string,mixed>
     */
    public function finish(string $orderNo, array $tradeNos = []): array;

    /**
     * 分账退回。
     *
     * @param  array{out_order_no:string,refund_no:string,amount_cents:int,trade_nos?:array<int|string,string>,items:array<int,array{account_no:string,amount_cents:int,index?:int}>}  $payload
     * @return array<string,mixed>
     */
    public function reverse(array $payload): array;

    /** @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function createAccount(array $payload): array;

    /** @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function addAccount(array $payload): array;
}
