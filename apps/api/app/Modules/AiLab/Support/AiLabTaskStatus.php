<?php

namespace App\Modules\AiLab\Support;

final class AiLabTaskStatus
{
    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const FINALIZING = 'finalizing';

    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    public const CANCELED = 'canceled';

    /** @return list<string> */
    public static function active(): array
    {
        return [self::QUEUED, self::RUNNING, self::FINALIZING];
    }

    public static function isTerminal(string $status): bool
    {
        return in_array($status, [self::SUCCEEDED, self::FAILED, self::CANCELED], true);
    }
}
