<?php

namespace Tests\Feature;

use App\Modules\Task\Services\TaskPublicDataCollectorGuard;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TaskPublicDataCollectorGuardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config()->set('services.task_public_data.collector.rate_limit_per_minute', 100);
        config()->set('services.task_public_data.collector.user_rate_limit_per_minute', 100);
        config()->set('services.task_public_data.collector.circuit_min_attempts', 2);
        config()->set('services.task_public_data.collector.circuit_failure_rate', 0.6);
        config()->set('services.task_public_data.collector.circuit_window_seconds', 60);
        config()->set('services.task_public_data.collector.circuit_cooldown_seconds', 60);
    }

    public function test_global_rate_limit_blocks_new_attempts_for_the_minute(): void
    {
        config()->set('services.task_public_data.collector.rate_limit_per_minute', 1);
        $guard = app(TaskPublicDataCollectorGuard::class);

        $this->assertNull($guard->acquire(1));
        $this->assertStringContainsString('频繁', (string) $guard->acquire(2));
    }

    public function test_per_user_rate_limit_does_not_block_other_users(): void
    {
        config()->set('services.task_public_data.collector.user_rate_limit_per_minute', 1);
        $guard = app(TaskPublicDataCollectorGuard::class);

        $this->assertNull($guard->acquire(1));
        $this->assertStringContainsString('频繁', (string) $guard->acquire(1));
        $this->assertNull($guard->acquire(2));
    }

    public function test_circuit_opens_when_failure_rate_reaches_threshold(): void
    {
        $guard = app(TaskPublicDataCollectorGuard::class);

        $this->assertNull($guard->acquire(1));
        $guard->recordFailure();
        $this->assertFalse($guard->isOpen());

        $this->assertNull($guard->acquire(1));
        $guard->recordFailure();

        $this->assertTrue($guard->isOpen());
        $this->assertGreaterThan(0, $guard->openRemainingSeconds());
        $this->assertStringContainsString('熔断', (string) $guard->acquire(1));
    }

    public function test_successful_attempts_dilute_failure_rate(): void
    {
        $guard = app(TaskPublicDataCollectorGuard::class);

        $this->assertNull($guard->acquire(1));
        $guard->recordSuccess();
        $this->assertNull($guard->acquire(1));
        $guard->recordFailure();

        $this->assertFalse($guard->isOpen());
    }
}
