<?php

namespace App\Modules\Circle\Services;

use App\Modules\Circle\Models\Circle;
use App\Modules\Community\Models\CommunityPost;

class CircleAutoPinService
{
    public function __construct(private readonly CirclePostHighlightService $highlights) {}

    /**
     * 圈子没有有效置顶时，自动置顶时间窗口内点赞达到阈值的最高赞帖子。
     *
     * @return array{scanned: int, pinned: int}
     */
    public function run(): array
    {
        if (! (bool) config('community.circle.auto_pin_enabled', true)) {
            return ['scanned' => 0, 'pinned' => 0];
        }

        $threshold = max(1, (int) config('community.circle.auto_pin_likes', 10));
        $windowDays = max(1, (int) config('community.circle.auto_pin_window_days', 7));
        $pinDays = max(0, (int) config('community.circle.auto_pin_days', 7));
        $scanned = 0;
        $pinned = 0;

        Circle::query()
            ->where('is_published', true)
            ->orderBy('id')
            ->chunkById(100, function ($circles) use ($threshold, $windowDays, $pinDays, &$scanned, &$pinned): void {
                foreach ($circles as $circle) {
                    $scanned++;
                    if ($this->hasActivePin($circle)) {
                        continue;
                    }
                    $candidate = $this->candidate($circle, $threshold, $windowDays);
                    if ($candidate === null) {
                        continue;
                    }
                    $this->highlights->update(
                        $circle,
                        $candidate,
                        ['pinned' => true, 'pinned_days' => $pinDays],
                        'system',
                        null,
                        '自动置顶',
                    );
                    $pinned++;
                }
            });

        return ['scanned' => $scanned, 'pinned' => $pinned];
    }

    private function hasActivePin(Circle $circle): bool
    {
        return CommunityPost::query()
            ->where('status', 'published')
            ->whereHas('circles', fn ($query) => $query->where('circles.id', $circle->id))
            ->whereNotNull('circle_pinned_at')
            ->where(function ($query): void {
                $query->whereNull('circle_pinned_until')->orWhere('circle_pinned_until', '>', now());
            })
            ->exists();
    }

    private function candidate(Circle $circle, int $threshold, int $windowDays): ?CommunityPost
    {
        return CommunityPost::query()
            ->where('status', 'published')
            ->where('like_count', '>=', $threshold)
            ->where('published_at', '>=', now()->subDays($windowDays))
            ->whereHas('circles', fn ($query) => $query->where('circles.id', $circle->id))
            ->orderByDesc('like_count')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->first();
    }
}
