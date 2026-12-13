<?php

namespace App\Modules\Circle\Services;

use App\Models\User;
use App\Modules\Circle\Models\Circle;
use App\Modules\Community\Models\CommunityPost;

class CirclePostHighlightService
{
    public function __construct(
        private readonly CircleModerationLogger $logger,
        private readonly CircleNotificationService $notifications,
    ) {}

    /**
     * @param  array{pinned?: bool, featured?: bool, pinned_days?: int|null, featured_days?: int|null, pin_order?: int|null}  $data
     */
    public function update(
        Circle $circle,
        CommunityPost $post,
        array $data,
        string $actorType,
        ?int $actorId,
        string $actorName,
    ): CommunityPost {
        $now = now();
        $before = $this->snapshot($post);
        $actions = [];

        if (array_key_exists('pinned', $data)) {
            if ((bool) $data['pinned']) {
                $wasActive = $this->isPinnedActive($post);
                if (! $wasActive) {
                    $post->circle_pinned_at = $now;
                }
                $days = array_key_exists('pinned_days', $data) && $data['pinned_days'] !== null
                    ? (int) $data['pinned_days']
                    : null;
                if ($days !== null) {
                    $post->circle_pinned_until = $days > 0 ? $now->copy()->addDays($days) : null;
                } elseif (! $wasActive) {
                    $defaultDays = (int) config('community.circle.pin_days', 7);
                    $post->circle_pinned_until = $defaultDays > 0 ? $now->copy()->addDays($defaultDays) : null;
                } elseif ($post->circle_pinned_until !== null && $post->circle_pinned_until->isPast()) {
                    $post->circle_pinned_until = null;
                }
                $actions[] = 'pin';
            } else {
                if ($post->circle_pinned_at !== null) {
                    $actions[] = 'unpin';
                }
                $post->circle_pinned_at = null;
                $post->circle_pinned_until = null;
                $post->circle_pin_order = 0;
            }
        }

        if (array_key_exists('featured', $data)) {
            if ((bool) $data['featured']) {
                $wasActive = $this->isFeaturedActive($post);
                if (! $wasActive) {
                    $post->circle_featured_at = $now;
                }
                $days = array_key_exists('featured_days', $data) && $data['featured_days'] !== null
                    ? (int) $data['featured_days']
                    : null;
                if ($days !== null) {
                    $post->circle_featured_until = $days > 0 ? $now->copy()->addDays($days) : null;
                } elseif (! $wasActive) {
                    $defaultDays = (int) config('community.circle.feature_days', 30);
                    $post->circle_featured_until = $defaultDays > 0 ? $now->copy()->addDays($defaultDays) : null;
                } elseif ($post->circle_featured_until !== null && $post->circle_featured_until->isPast()) {
                    $post->circle_featured_until = null;
                }
                $actions[] = 'feature';
            } else {
                if ($post->circle_featured_at !== null) {
                    $actions[] = 'unfeature';
                }
                $post->circle_featured_at = null;
                $post->circle_featured_until = null;
            }
        }

        if (array_key_exists('pin_order', $data) && $data['pin_order'] !== null) {
            $order = max(0, min(9999, (int) $data['pin_order']));
            if ((int) $post->circle_pin_order !== $order) {
                $actions[] = 'pin_order';
            }
            $post->circle_pin_order = $order;
        }

        if ($post->isDirty()) {
            $post->save();
        }

        if ($actions !== []) {
            $post->refresh();
            $after = $this->snapshot($post);
            foreach (array_unique($actions) as $action) {
                $this->logger->log($circle, $post, $actorType, $actorId, $actorName, $action, [
                    'before' => $before,
                    'after' => $after,
                ]);
            }

            // 仅圈主/管理员操作时通知作者；系统自动置顶不打扰，作者自己操作也不通知
            if (in_array($actorType, ['user', 'admin'], true) && $post->user_id !== null && $post->user_id !== $actorId) {
                $author = User::query()->find($post->user_id);
                if ($author !== null) {
                    $this->notifyHighlight($circle, $post, $author, $before, $after);
                }
            }
        }

        return $post;
    }

    /**
     * 只在置顶/精华状态真正发生切换时通知，重复设置或延长有效期不重复打扰。
     *
     * @param  array<string,mixed>  $before
     * @param  array<string,mixed>  $after
     */
    private function notifyHighlight(Circle $circle, CommunityPost $post, User $author, array $before, array $after): void
    {
        $title = (string) $post->title;
        $publicId = $post->public_id;
        // 用微秒级时间戳区分「取消后再次置顶/加精」这类真实状态切换，避免同一秒被去重
        $stamp = now()->format('YmdHisu');
        if (! $before['pinned'] && $after['pinned']) {
            $this->notifications->postHighlightChanged($circle, $author, 'circle_post_pinned', $publicId, $title, 'circle-pin:'.$circle->public_id.':'.$publicId.':'.$stamp);
        } elseif ($before['pinned'] && ! $after['pinned']) {
            $this->notifications->postHighlightChanged($circle, $author, 'circle_post_unpinned', $publicId, $title, 'circle-unpin:'.$circle->public_id.':'.$publicId.':'.$stamp);
        }
        if (! $before['featured'] && $after['featured']) {
            $this->notifications->postHighlightChanged($circle, $author, 'circle_post_featured', $publicId, $title, 'circle-feature:'.$circle->public_id.':'.$publicId.':'.$stamp);
        } elseif ($before['featured'] && ! $after['featured']) {
            $this->notifications->postHighlightChanged($circle, $author, 'circle_post_unfeatured', $publicId, $title, 'circle-unfeature:'.$circle->public_id.':'.$publicId.':'.$stamp);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(CommunityPost $post): array
    {
        return [
            'pinned' => $this->isPinnedActive($post),
            'pinned_at' => $post->circle_pinned_at?->toDateTimeString(),
            'pinned_until' => $post->circle_pinned_until?->toDateTimeString(),
            'featured' => $this->isFeaturedActive($post),
            'featured_at' => $post->circle_featured_at?->toDateTimeString(),
            'featured_until' => $post->circle_featured_until?->toDateTimeString(),
            'pin_order' => (int) ($post->circle_pin_order ?? 0),
        ];
    }

    private function isPinnedActive(CommunityPost $post): bool
    {
        return $post->circle_pinned_at !== null
            && ($post->circle_pinned_until === null || $post->circle_pinned_until->isFuture());
    }

    private function isFeaturedActive(CommunityPost $post): bool
    {
        return $post->circle_featured_at !== null
            && ($post->circle_featured_until === null || $post->circle_featured_until->isFuture());
    }
}
