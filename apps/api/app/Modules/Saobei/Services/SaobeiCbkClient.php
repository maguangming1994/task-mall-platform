<?php

namespace App\Modules\Saobei\Services;

use App\Modules\Saobei\Contracts\SaobeiCbkGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * 扫呗 CBK 分账客户端（CBK分账V2版）。
 *
 * 文档：https://help.lcsw.cn/xrmpic/tisnldchblgxohfl/kx6s06m64gtaskv5
 *
 * - 资金/分账类接口走 https://mch.lcsw.cn/lcsw/，开户走 https://open-account.lcsw.cn/。
 * - 冻结：6.2 余额分账 account/open/dotrans，trans_type=5 分账订单预下单。
 * - 结算：6.12 订单完结 account/open/business/finishOrder，trans_type=1 解冻划拨、2 撤销。
 * - 退回：6.9 分账交易退回 account/open/allocateRefund，按原分账流水逐笔退回。
 * - dotrans 为单入账方划拨，多收款方在此逐笔冻结/完结，返回「分账项索引 => 分账流水号」供后续环节对齐。
 *
 * 真实商户参数未到位前统一通过 local 驱动走 LocalSaobeiCbkClient。
 */
class SaobeiCbkClient implements SaobeiCbkGateway
{
    private const BASE_URL = 'https://mch.lcsw.cn/lcsw/';

    private const ACCOUNT_BASE_URL = 'https://open-account.lcsw.cn/';

    public function __construct(private readonly SaobeiPaymentSettingsService $settings) {}

    public function queryBalance(string $accountNo): array
    {
        return $this->request('account/open/querybalance', [
            'api_ver' => '102',
            'account_no' => $accountNo,
        ]);
    }

    public function split(array $plan): array
    {
        $platformAccount = $this->platformAccountNo();
        $tradeNos = [];
        $responses = [];
        foreach ($plan['items'] as $index => $item) {
            // 平台自留份额不发生划拨，未绑定账户的分账项也不产生冻结流水。
            if ($item['account_no'] === '' || $item['account_no'] === $platformAccount) {
                continue;
            }
            $tradeNo = $this->tradeNo($plan['out_order_no'], (int) $index);
            try {
                $responses[] = $this->request('account/open/dotrans', [
                    'api_ver' => '100',
                    'account_out' => $platformAccount,
                    'account_in' => $item['account_no'],
                    'trans_type' => '5',
                    'amt' => (string) $item['amount_cents'],
                    'trade_no' => $tradeNo,
                ]);
                $tradeNos[$index] = $tradeNo;
            } catch (Throwable $exception) {
                // 已冻结的笔数逐笔撤销，避免中途失败留下孤儿冻结资金。
                $this->undo($tradeNos);
                throw $exception;
            }
        }

        return [
            'return_code' => '01',
            'split_no' => 'cbk-'.$plan['out_order_no'],
            'trade_nos' => $tradeNos,
            'responses' => $responses,
        ];
    }

    public function finish(string $orderNo, array $tradeNos = []): array
    {
        if ($tradeNos === []) {
            // 兼容重构前已冻结的计划：按外部订单号整单完结。
            return $this->request('account/open/business/finishOrder', [
                'api_ver' => '100',
                'out_trade_no' => $orderNo,
                'trans_type' => '1',
            ]);
        }
        $responses = [];
        foreach (array_values($tradeNos) as $tradeNo) {
            $responses[] = $this->request('account/open/business/finishOrder', [
                'api_ver' => '100',
                'trade_no' => $tradeNo,
                'trans_type' => '1',
            ]);
        }

        return ['return_code' => '01', 'finish_no' => 'cbk-finish-'.$orderNo, 'responses' => $responses];
    }

    public function reverse(array $payload): array
    {
        $tradeNos = $payload['trade_nos'] ?? [];
        $responses = [];
        foreach ($payload['items'] as $position => $item) {
            $index = $item['index'] ?? $position;
            $tradeNo = $tradeNos[$index] ?? null;
            if ($tradeNo === null) {
                // 平台自留份额没有分账流水，不需要退回。
                continue;
            }
            $responses[] = $this->request('account/open/allocateRefund', [
                'api_ver' => '100',
                'trade_no' => $payload['refund_no'].'-'.($position + 1),
                'sub_trade_no' => $tradeNo,
                'allocate_amt' => (string) $item['amount_cents'],
            ]);
        }

        return ['return_code' => '01', 'refund_no' => $payload['refund_no'], 'responses' => $responses];
    }

    public function createAccount(array $payload): array
    {
        return $this->request('account/open/v2/createAccount', [
            'api_ver' => '100',
            ...$payload,
        ], self::ACCOUNT_BASE_URL);
    }

    public function addAccount(array $payload): array
    {
        // 7.5 CBK 资金归集入金。
        return $this->request('account/open/doRecharge', [
            'api_ver' => '100',
            ...$payload,
        ]);
    }

    /** @param array<int|string,string> $tradeNos */
    private function undo(array $tradeNos): void
    {
        foreach ($tradeNos as $tradeNo) {
            try {
                $this->request('account/open/business/finishOrder', [
                    'api_ver' => '100',
                    'trade_no' => $tradeNo,
                    'trans_type' => '2',
                ]);
            } catch (Throwable) {
                // 撤销失败不覆盖原始异常，剩余流水由对账与人工介入处理。
            }
        }
    }

    private function tradeNo(string $orderNo, int $index): string
    {
        return substr($orderNo.'-'.($index + 1), 0, 32);
    }

    private function platformAccountNo(): string
    {
        $accountNo = trim((string) ($this->settings->effective()['platform_account_no'] ?? ''));
        if ($accountNo === '') {
            throw ValidationException::withMessages(['saobei' => '尚未配置平台 CBK 总户，无法发起分账。']);
        }

        return $accountNo;
    }

    /** @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function request(string $path, array $payload, string $baseUrl = self::BASE_URL): array
    {
        $configuration = $this->settings->effective();
        if (($configuration['driver'] ?? 'local') !== 'saobei') {
            throw ValidationException::withMessages(['saobei' => '扫呗分账通道尚未启用。']);
        }
        $body = [
            'inst_no' => (string) ($configuration['inst_no'] ?? ''),
            'brand_no' => (string) ($configuration['brand_no'] ?? ''),
            'trace_no' => (string) Str::ulid(),
            ...$payload,
        ];
        $body['key_sign'] = $this->sign($body, (string) ($configuration['terminal_key'] ?? ''));

        try {
            $response = Http::asJson()
                ->timeout((int) ($configuration['timeout_seconds'] ?? 15))
                ->post($baseUrl.$path, $body);
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['saobei' => '扫呗分账通道连接失败，请稍后重试。']);
        }
        $result = $response->json();
        if (! is_array($result)) {
            throw ValidationException::withMessages(['saobei' => '扫呗分账通道返回异常。']);
        }
        if (($result['return_code'] ?? '') !== '01') {
            throw ValidationException::withMessages([
                'saobei' => '扫呗分账失败：'.(string) ($result['return_msg'] ?? '未知错误'),
            ]);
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
            if ($value === null || $value === '') {
                continue;
            }
            $pairs[] = $key.'='.$value;
        }

        // CBK 文档 key_sign 说明提到「机构令牌名称为 key」，但签名公式与普通支付一致：
        // string2 = string1 + "&access_token=终端密钥"，终端密钥由商户中心获取。
        return md5(implode('&', $pairs).'&access_token='.$terminalKey);
    }
}
