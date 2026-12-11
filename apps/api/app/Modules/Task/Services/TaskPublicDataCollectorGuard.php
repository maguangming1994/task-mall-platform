<?php

namespace App\Modules\Task\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class TaskPublicDataCollectorGuard
{
    private const RATE_GLOBAL = 'task-public-data:collector:rate:global';

    private const RATE_USER = 'task-public-data:collector:rate:user:';

    private const WINDOW_ATTEMPTS = 'task-public-data:collector:window:attempts';

    private const WINDOW_FAILURES = 'task-public-data:collector:window:failures';

    private const OPEN_UNTIL = 'task-public-data:collector:circuit:open_until';

    /**
     * 返回 null 表示允许采集；返回字符串表示本次采集被保护机制拦下。
     */
    public function acquire(int $userId): ?string
    {
        if ($this->isOpen()) {
            return '公开链接采集服务暂时熔断，请稍后重试或人工核验。';
        }
        $globalLimit = max(1, (int) config('services.task_public_data.collector.rate_limit_per_minute', 20));
        $userLimit = max(1, (int) config('services.task_public_data.collector.user_rate_limit_per_minute', 3));
        if (RateLimiter::tooManyAttempts(self::RATE_GLOBAL, $globalLimit)) {
            return '公开链接采集请求过于频繁，请稍后重试或人工核验。';
        }
        $userKey = self::RATE_USER.$userId;
        if (RateLimiter::tooManyAttempts($userKey, $userLimit)) {
            return '你的公开链接采集请求过于频繁，请稍后重试或人工核验。';
        }
        RateLimiter::hit(self::RATE_GLOBAL, 60);
        RateLimiter::hit($userKey, 60);
        $this->increment(self::WINDOW_ATTEMPTS, $this->windowSeconds());

        return null;
    }

    public function recordSuccess(): void
    {
        // 成功请求已经计入窗口 attempts，失败率由失败次数自然稀释。
    }

    public function recordFailure(): void
    {
        $attempts = $this->increment(self::WINDOW_FAILURES, $this->windowSeconds());
        $totalAttempts = max($attempts, $this->windowAttempts());
        $minimumAttempts = max(1, (int) config('services.task_public_data.collector.circuit_min_attempts', 5));
        $failureRate = min(1.0, max(0.01, (float) config('services.task_public_data.collector.circuit_failure_rate', 0.6)));
        if ($totalAttempts < $minimumAttempts || ($attempts / $totalAttempts) < $failureRate) {
            return;
        }
        $this->open($totalAttempts, $attempts);
    }

    public function isOpen(): bool
    {
        return (int) Cache::get(self::OPEN_UNTIL, 0) > time();
    }

    public function openRemainingSeconds(): int
    {
        return max(0, (int) Cache::get(self::OPEN_UNTIL, 0) - time());
    }

    private function open(int $attempts, int $failures): void
    {
        if ($this->isOpen()) {
            return;
        }
        $cooldown = max(1, (int) config('services.task_public_data.collector.circuit_cooldown_seconds', 300));
        Cache::put(self::OPEN_UNTIL, time() + $cooldown, $cooldown);
        Log::warning('task_public_data.collector_circuit_open', [
            'attempts' => $attempts,
            'failures' => $failures,
            'failure_rate' => round($failures / max(1, $attempts), 3),
            'cooldown_seconds' => $cooldown,
        ]);
    }

    private function windowAttempts(): int
    {
        return (int) Cache::get(self::WINDOW_ATTEMPTS, 0);
    }

    private function windowSeconds(): int
    {
        return max(1, (int) config('services.task_public_data.collector.circuit_window_seconds', 300));
    }

    private function increment(string $key, int $ttl): int
    {
        Cache::add($key, 0, $ttl);

        return (int) Cache::increment($key);
    }
}
