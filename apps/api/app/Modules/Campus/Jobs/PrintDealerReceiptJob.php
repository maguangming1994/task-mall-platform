<?php

namespace App\Modules\Campus\Jobs;

use App\Modules\Campus\Models\DealerPurchaseOrder;
use App\Modules\Campus\Services\DealerReceiptPrintService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PrintDealerReceiptJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $backoff = 10;

    public function __construct(public int $orderId) {}

    public function handle(DealerReceiptPrintService $receipts): void
    {
        $order = DealerPurchaseOrder::query()->with(['items', 'dealer'])->find($this->orderId);
        if ($order === null) {
            return;
        }

        $receipts->printOrder($order);
    }
}
