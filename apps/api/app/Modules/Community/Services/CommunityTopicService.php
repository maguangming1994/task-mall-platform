<?php

namespace App\Modules\Community\Services;

use App\Models\User;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Community\Models\CommunityTopic;
use App\Modules\Upload\Models\UploadedFile;

class CommunityTopicService
{
    /** 读取当前生效话题：优先校区专属，其次全站话题。 */
    public function current(?int $campusId): ?array
    {
        $query = CommunityTopic::query()->active();
        if ($campusId !== null) {
            $query->where(fn ($query) => $query->whereNull('campus_id')->orWhere('campus_id', $campusId));
            $query->orderByRaw('CASE WHEN campus_id IS NULL THEN 1 ELSE 0 END');
        } else {
            $query->whereNull('campus_id');
        }
        $topic = $query->orderByDesc('sort_order')->orderByDesc('id')->first();

        return $topic === null ? null : $this->presentPublic($topic);
    }

    public function presentPublic(CommunityTopic $topic): array
    {
        $postQuery = CommunityPost::query()->where('topic_id', $topic->id)->where('status', 'published');
        $participantCount = (int) $topic->participant_base + (clone $postQuery)->count();
        $userIds = (clone $postQuery)->latest('id')->limit(30)->pluck('user_id')->unique()->values()->all();
        $users = User::query()->whereIn('id', $userIds)->get(['id', 'avatar_file_id']);
        $files = UploadedFile::query()
            ->whereIn('id', $users->pluck('avatar_file_id')->filter()->unique()->all())
            ->get()
            ->keyBy('id');

        $avatars = [];
        foreach ($userIds as $userId) {
            $user = $users->firstWhere('id', $userId);
            $file = $user === null ? null : $files->get($user->avatar_file_id);
            if ($file === null) {
                continue;
            }
            $avatars[] = rtrim((string) config('app.url'), '/').route('user-avatars.show', ['file' => $file], false);
            if (count($avatars) >= 3) {
                break;
            }
        }

        if ($avatars === []) {
            $avatars = array_values(array_filter($topic->avatars ?? [], fn ($url) => is_string($url) && trim($url) !== ''));
        }

        return [
            'id' => $topic->public_id,
            'title' => $topic->title,
            'cover_url' => $topic->cover_url,
            'tag_text' => $topic->tag_text ?: '今日话题',
            'subtitle' => $topic->subtitle,
            'category_code' => $topic->category_code,
            'category_label' => $topic->category_code !== null
                ? (CommunityPost::CATEGORIES[$topic->category_code] ?? null)
                : null,
            'participant_count' => $participantCount,
            'participant_text' => $this->participantText($participantCount),
            'avatars' => $avatars,
            'starts_at' => $topic->starts_at?->toIso8601String(),
            'ends_at' => $topic->ends_at?->toIso8601String(),
        ];
    }

    public function participantText(int $count): string
    {
        if ($count >= 10000) {
            return rtrim(rtrim(number_format($count / 10000, 1, '.', ''), '0'), '.').'万人在聊';
        }

        return $count.'人在聊';
    }
}
