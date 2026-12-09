<?php

namespace App\Modules\AiLab\Services;

use App\Modules\AiLab\Support\AiLabCapability;

class AiLabCostService
{
    /**
     * 预估成本（微元）。文案按 token 未知记 0，实际以 ai_call_logs 为准。
     *
     * @param  array<string, mixed>  $input
     */
    public function estimate(string $capability, array $input): int
    {
        return match ($capability) {
            AiLabCapability::IMAGE => (int) config('services.ai_lab.pricing.image_micros_per_image', 0),
            AiLabCapability::VIDEO => $this->videoCost($input),
            default => 0,
        };
    }

    /** @param array<string, mixed> $input */
    public function videoCost(array $input): int
    {
        $resolution = (string) ($input['resolution'] ?? '480P');
        $duration = (int) ($input['duration'] ?? 10);
        $perSecond = (int) config("services.ai_lab.pricing.video_micros_per_second.{$resolution}", 0);

        return max(0, $perSecond * $duration);
    }

    /** @param array<string, mixed> $usage */
    public function videoCostFromUsage(array $usage, array $input): int
    {
        $seconds = (int) ($usage['video_duration'] ?? $usage['output_video_duration'] ?? 0);
        if ($seconds <= 0) {
            return $this->videoCost($input);
        }

        $resolution = (string) ($usage['video_resolution'] ?? $input['resolution'] ?? '480P');
        $perSecond = (int) config("services.ai_lab.pricing.video_micros_per_second.{$resolution}", 0);

        return max(0, $perSecond * $seconds);
    }
}
