<?php

namespace App\Modules\Yunlaba\Jobs;

use App\Modules\Store\Models\Store;
use App\Modules\Yunlaba\Services\YunlabaPushService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SyncYunlabaStoreInfoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public readonly int $storeId) {}

    public function handle(YunlabaPushService $pushes): void
    {
        $store = Store::query()->withoutGlobalScope('campus_context')->find($this->storeId);
        if ($store === null) {
            return;
        }
        $pushes->syncStoreInfo($store);
    }
}
