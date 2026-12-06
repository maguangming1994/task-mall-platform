<?php

namespace App\Console\Commands;

use App\Modules\Yunlaba\Services\YunlabaDeliveryService;
use Illuminate\Console\Command;

class YunlabaReconcileDeliveries extends Command
{
    protected $signature = 'yunlaba:reconcile-deliveries {--hours=6} {--limit=200}';

    protected $description = '对账：将长时间无回调进展的进行中云喇叭配送单标记为超时，并输出告警日志。';

    public function handle(YunlabaDeliveryService $deliveries): int
    {
        $count = $deliveries->markStaleTimeout(
            max(1, (int) $this->option('hours')),
            max(1, (int) $this->option('limit')),
        );
        $this->info('Marked stale Yunlaba deliveries as timeout: '.$count);

        return self::SUCCESS;
    }
}
