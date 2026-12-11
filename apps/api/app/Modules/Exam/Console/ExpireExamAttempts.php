<?php

namespace App\Modules\Exam\Console;

use App\Modules\Exam\Services\ExamTakingService;
use Illuminate\Console\Command;

class ExpireExamAttempts extends Command
{
    protected $signature = 'exam:expire-attempts {--limit=500}';

    protected $description = 'Expire exam attempts whose exam time is over but never got submitted';

    public function handle(ExamTakingService $attempts): int
    {
        $this->info('Expired exam attempts: '.$attempts->expireStaleAttempts((int) $this->option('limit')));

        return self::SUCCESS;
    }
}
