<?php

namespace App\Modules\Task\Support;

class PublicDataMetric
{
    public const KEYS = ['like', 'comment', 'collect', 'share', 'play', 'view'];

    /** @return array<string,int|null> */
    public static function withNulls(?array $metrics): array
    {
        $normalized = self::normalize($metrics ?? []);

        return array_replace(array_fill_keys(self::KEYS, null), $normalized);
    }

    /** @return array<string,int> */
    public static function normalize(array $metrics): array
    {
        $normalized = [];
        foreach (self::KEYS as $key) {
            if (! array_key_exists($key, $metrics)) {
                continue;
            }
            $value = self::number($metrics[$key]);
            if ($value !== null) {
                $normalized[$key] = $value;
            }
        }

        return $normalized;
    }

    public static function number(mixed $value): ?int
    {
        if ($value === null || is_bool($value) || is_array($value) || is_object($value)) {
            return null;
        }
        $text = trim(str_replace([',', '，', ' '], '', (string) $value));
        if ($text === '' || ! preg_match('/^(?<number>\d+(?:\.\d+)?)(?<unit>亿|万|[wWkK])?/u', $text, $matches)) {
            return null;
        }
        $unit = $matches['unit'] ?? '';
        $multiplier = match ($unit) {
            '亿' => 100000000,
            '万', 'w', 'W' => 10000,
            'k', 'K' => 1000,
            default => 1,
        };

        return (int) round(((float) $matches['number']) * $multiplier);
    }
}
