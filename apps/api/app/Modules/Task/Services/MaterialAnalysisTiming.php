<?php

namespace App\Modules\Task\Services;

use Throwable;

/**
 * 素材链路逐步计时。
 *
 * 每次重跑前调用 runStart() 重置起点，各阶段用 mark() 记录"本步耗时 + 距本次起点累计耗时"，
 * 统一追加写入 storage/logs/material-analysis-timing.log，便于定位卡在哪一步。
 * 计时日志只服务排障，写入失败时静默忽略，不影响业务流程。
 */
final class MaterialAnalysisTiming
{
    private static ?float $runStartedAt = null;

    /** @param array<string,mixed> $context */
    public static function runStart(array $context = []): float
    {
        self::$runStartedAt = microtime(true);
        self::mark('RUN 开始', self::$runStartedAt, $context);

        return self::$runStartedAt;
    }

    /** @param array<string,mixed> $context */
    public static function mark(string $stage, float $startedAt, array $context = []): void
    {
        $now = microtime(true);
        $runBase = self::$runStartedAt ?? $now;
        $line = sprintf(
            "[%s] 累计%10.1fms | 本步%9.1fms | 内存%5.1fMB | %s | %s\n",
            date('H:i:s.v'),
            ($now - $runBase) * 1000,
            ($now - $startedAt) * 1000,
            memory_get_usage(true) / 1048576,
            mb_str_pad($stage, 18, ' '),
            json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );

        try {
            @file_put_contents(storage_path('logs/material-analysis-timing.log'), $line, FILE_APPEND | LOCK_EX);
        } catch (Throwable) {
            // 计时日志不参与业务，忽略写入异常。
        }
    }
}
