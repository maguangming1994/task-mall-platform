<?php

namespace App\Modules\Store\Jobs;

use App\Modules\Order\Models\Order;
use App\Modules\Store\Services\StoreReceiptPrintService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PrintStoreReceiptJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $backoff = 10;

    public function __construct(public int $orderId) {}

    public function handle(StoreReceiptPrintService $receipts): void
    {
        $order = Order::withoutGlobalScope('campus_context')->with(['items.store', 'user'])->find($this->orderId);
        if ($order === null) {
            return;
        }

        $receipts->printOrder($order);
    }
}
