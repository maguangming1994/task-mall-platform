<?php

namespace App\Console\Commands;

use App\Modules\Campus\Services\DealerReceiptPrintService;
use Illuminate\Console\Command;

class RetryDealerPrints extends Command
{
    protected $signature = 'dealer:retry-prints {--limit=50}';

    protected $description = 'Retry failed dealer receipt print jobs.';

    public function handle(DealerReceiptPrintService $receipts): int
    {
        $count = $receipts->retryFailed((int) $this->option('limit'));
        $this->info("Retried {$count} dealer receipt print jobs.");

        return self::SUCCESS;
    }
}
