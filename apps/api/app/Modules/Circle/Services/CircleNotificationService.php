<?php

namespace App\Modules\Circle\Services;

use App\Models\User;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleMember;
use App\Modules\Notification\Services\NotificationBusinessEventService;
use Illuminate\Database\Eloquent\Builder;

/**
 * 圈内内容扇出：新动态、新任务、新资料与公告提醒统一走这里。
 * 只发给本圈活跃成员，并排除操作者本人，避免自己给自己发通知。
 */
class CircleNotificationService
{
    public function __construct(private readonly NotificationBusinessEventService $events) {}

    public function joinReview(Circle $circle, User $target, int $id, string $state, string $reason = ''): void
    {
        $this->events->record($target, 'circle_join_'.$state, [
            'circle_name' => $circle->name, 'reason' => $reason,
        ], 'circle-join:'.$id.':'.$state, $this->meta($circle));
    }

    public function postPublished(Circle $circle, int $authorUserId, string $authorName, string $postPublicId, string $title): void
    {
        $this->fanOut(
            $circle,
            'circle_post_published',
            [
                'circle_name' => $circle->name,
                'author_name' => $authorName !== '' ? $authorName : '圈成员',
                'post_title' => $title,
                'post_id' => $postPublicId,
            ],
            'circle-post:'.$postPublicId,
            ['post_id' => $postPublicId],
            $authorUserId,
        );
    }

    public function taskPublished(Circle $circle, string $taskPublicId, string $title, ?int $operatorUserId = null): void
    {
        $this->fanOut(
            $circle,
            'circle_task_published',
            [
                'circle_name' => $circle->name,
                'task_title' => $title,
                'task_id' => $taskPublicId,
            ],
            'circle-task:'.$taskPublicId,
            ['task_id' => $taskPublicId],
            $operatorUserId,
        );
    }

    public function materialPublished(Circle $circle, int $uploaderUserId, string $materialPublicId, string $title): void
    {
        $this->fanOut(
            $circle,
            'circle_material_published',
            [
                'circle_name' => $circle->name,
                'material_title' => $title,
                'material_id' => $materialPublicId,
            ],
            'circle-material:'.$materialPublicId,
            ['material_id' => $materialPublicId],
            $uploaderUserId,
        );
    }

    /**
     * 公告更新：圈主台与后台改公告统一扇出，排除操作者本人。
     */
    public function announcementUpdated(Circle $circle, int $operatorUserId = 0): void
    {
        if ($circle->announcement === null) {
            return;
        }
        $this->fanOut(
            $circle,
            'circle_announcement_updated',
            [
                'circle_name' => $circle->name,
                'announcement' => mb_substr((string) $circle->announcement, 0, 80),
            ],
            'circle-announcement:'.$circle->public_id.':'.($circle->announcement_updated_at?->getTimestamp() ?? now()->getTimestamp()).':'.substr(md5((string) $circle->announcement), 0, 8),
            [],
            $operatorUserId,
        );
    }

    /**
     * 公告提醒：只提醒尚未阅读最新公告的成员，同一版公告重复提醒不会重复打扰。
     */
    public function remindAnnouncement(Circle $circle, int $operatorUserId): int
    {
        if ($circle->announcement === null) {
            return 0;
        }
        $excerpt = mb_substr((string) $circle->announcement, 0, 80);
        $version = $circle->announcement_updated_at?->getTimestamp() ?? 0;

        return $this->fanOut(
            $circle,
            'circle_announcement_reminded',
            [
                'circle_name' => $circle->name,
                'announcement' => $excerpt,
            ],
            'circle-announcement-remind:'.$circle->public_id.':'.$version,
            ['announcement_version' => $version],
            $operatorUserId,
            function ($query) use ($circle): void {
                $query->where(fn ($read) => $read
                    ->whereNull('announcement_read_at')
                    ->orWhere('announcement_read_at', '<', $circle->announcement_updated_at ?? now()->subYears(50)));
            },
        );
    }

    /**
     * 成员治理结果只通知被操作成员本人，不做圈内广播。
     */
    public function memberMuted(Circle $circle, User $target, string $untilText, ?string $reason): void
    {
        $this->events->record($target, 'circle_member_muted', [
            'circle_name' => $circle->name,
            'muted_until' => $untilText,
            'reason' => $reason !== null && $reason !== '' ? '，原因：'.$reason : '',
        ], 'circle-mute:'.$circle->public_id.':'.$target->public_id.':'.$untilText, $this->meta($circle));
    }

    public function memberUnmuted(Circle $circle, User $target, string $previousMutedUntil): void
    {
        $this->events->record($target, 'circle_member_unmuted', [
            'circle_name' => $circle->name,
        ], 'circle-unmute:'.$circle->public_id.':'.$target->public_id.':'.$previousMutedUntil, $this->meta($circle));
    }

    public function memberRoleChanged(Circle $circle, User $target, string $role): void
    {
        $roleName = match ($role) {
            CircleMember::ROLE_OWNER => '圈主',
            CircleMember::ROLE_ADMIN => '管理员',
            default => '普通成员',
        };
        $this->events->record($target, 'circle_member_role_changed', [
            'circle_name' => $circle->name,
            'role_name' => $roleName,
        ], 'circle-role:'.$circle->public_id.':'.$target->public_id.':'.$role.':'.now()->getTimestamp(), $this->meta($circle));
    }

    public function memberRemoved(Circle $circle, User $target, string $membershipStamp): void
    {
        $this->events->record($target, 'circle_member_removed', [
            'circle_name' => $circle->name,
        ], 'circle-removed:'.$circle->public_id.':'.$target->public_id.':'.$membershipStamp, $this->meta($circle));
    }

    /**
     * 动态置顶/加精结果通知作者本人。
     */
    public function postHighlightChanged(
        Circle $circle,
        User $author,
        string $scene,
        string $postPublicId,
        string $title,
        string $eventKey,
    ): void {
        $this->events->record($author, $scene, [
            'circle_name' => $circle->name,
            'post_title' => $title,
            'post_id' => $postPublicId,
        ], $eventKey, $this->meta($circle) + ['post_id' => $postPublicId]);
    }

    /** @return array<string,string> */
    private function meta(Circle $circle): array
    {
        return ['circle_id' => $circle->public_id, 'circle_name' => $circle->name];
    }

    /**
     * @param  array<string, string>  $variables
     * @param  array<string, mixed>  $data
     * @param  (callable(Builder<CircleMember>):void)|null  $filter
     */
    private function fanOut(
        Circle $circle,
        string $scene,
        array $variables,
        string $eventKey,
        array $data,
        ?int $excludeUserId,
        ?callable $filter = null,
    ): int {
        $count = 0;
        $payload = $variables + [
            'circle_id' => $circle->public_id,
            'occurred_at' => now()->format('Y-m-d H:i'),
        ];
        $meta = $data + ['circle_id' => $circle->public_id, 'circle_name' => $circle->name];

        $circle->activeMembers()
            ->select('id', 'user_id')
            ->when($excludeUserId !== null, fn ($query) => $query->where('user_id', '!=', $excludeUserId))
            ->when($filter !== null, fn ($query) => $filter($query))
            ->orderBy('id')
            ->chunk(200, function ($members) use ($scene, $payload, $eventKey, $meta, &$count): void {
                $users = User::query()->whereIn('id', $members->pluck('user_id')->all())->get();
                foreach ($users as $user) {
                    $this->events->record($user, $scene, $payload, $eventKey, $meta);
                    $count++;
                }
            });

        return $count;
    }
}
