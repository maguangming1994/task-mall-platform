<?php

namespace App\Modules\Yunlaba\Jobs;

use App\Modules\Yunlaba\Services\YunlabaPushService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PushYunlabaRecordJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public readonly int $recordId) {}

    public function handle(YunlabaPushService $service): void
    {
        $service->dispatch($this->recordId);
    }
}
