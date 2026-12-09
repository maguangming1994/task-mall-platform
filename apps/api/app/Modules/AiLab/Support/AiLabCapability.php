<?php

namespace App\Modules\AiLab\Support;

final class AiLabCapability
{
    public const COPY = 'copy';

    public const IMAGE = 'image';

    public const VIDEO = 'video';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::COPY, self::IMAGE, self::VIDEO];
    }

    public static function label(string $capability): string
    {
        return match ($capability) {
            self::COPY => 'AI 文案',
            self::IMAGE => 'AI 图片',
            self::VIDEO => 'AI 视频',
            default => $capability,
        };
    }

    public static function isAsync(string $capability): bool
    {
        return in_array($capability, [self::IMAGE, self::VIDEO], true);
    }
}
