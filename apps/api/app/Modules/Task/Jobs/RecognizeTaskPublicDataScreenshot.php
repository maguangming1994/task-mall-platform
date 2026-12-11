<?php

namespace App\Modules\Task\Jobs;

use App\Modules\Task\Services\TaskPublicDataEvidenceService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RecognizeTaskPublicDataScreenshot implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly int $evidenceId) {}

    public function handle(TaskPublicDataEvidenceService $evidences): void
    {
        $evidences->recognizeScreenshot($this->evidenceId);
    }
}
