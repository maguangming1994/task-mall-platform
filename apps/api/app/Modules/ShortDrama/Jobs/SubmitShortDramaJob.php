<?php

namespace App\Modules\ShortDrama\Jobs;

use App\Modules\ShortDrama\Services\ShortDramaProjectService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SubmitShortDramaJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public readonly int $jobId) {}

    public function handle(ShortDramaProjectService $projects): void
    {
        $projects->submit($this->jobId);
    }
}
