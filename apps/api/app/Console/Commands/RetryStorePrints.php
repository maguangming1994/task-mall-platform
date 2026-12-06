<?php

namespace App\Console\Commands;

use App\Modules\Store\Services\StoreReceiptPrintService;
use Illuminate\Console\Command;

class RetryStorePrints extends Command
{
    protected $signature = 'store:retry-prints {--limit=50}';

    protected $description = 'Retry failed store receipt print jobs.';

    public function handle(StoreReceiptPrintService $receipts): int
    {
        $count = $receipts->retryFailed((int) $this->option('limit'));
        $this->info("Retried {$count} store receipt print jobs.");

        return self::SUCCESS;
    }
}
