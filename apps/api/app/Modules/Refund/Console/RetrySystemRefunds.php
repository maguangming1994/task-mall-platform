<?php

namespace App\Modules\Refund\Console;

use App\Modules\Refund\Services\RefundService;

/**
 * 重试「非订单类支付」的系统自动退款（refunds:retry-system）。
 *
 * 只处理仍然停留在 pending_provider / failed 的外部渠道组件，
 * 已经在渠道处理中（processing）的退款由 refunds:sync-provider 负责查询终态。
 */
class RetrySystemRefunds
{
    public function __construct(private readonly RefundService $refunds) {}

    public function handle(int $limit = 50): int
    {
        return $this->refunds->retrySystemRefunds($limit);
    }
}
