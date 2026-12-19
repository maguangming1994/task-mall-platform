<?php

namespace App\Modules\Circle\Services;

use App\Models\User;
use App\Modules\Assets\Services\AssetLedgerService;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleCheckin;
use App\Modules\Community\Services\CommunityContentService;
use App\Modules\Settings\Services\SystemSettingService;
use App\Modules\Upload\Models\UploadedFile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 圈内学习打卡：每天一次，打卡发放积分，可选同步一条圈内动态。
 */
class CircleCheckinService
{
    public const SOURCE_CODE = 'circle_checkin';

    /** 默认打卡奖励积分（可在 points.source_reward_amounts.circle_checkin 覆盖） */
    public const DEFAULT_REWARD_POINTS = 15;

    public const CONTENT_MIN = 10;

    public const CONTENT_MAX = 300;

    public const MAX_IMAGES = 9;

    public function __construct(
        private readonly SystemSettingService $settings,
        private readonly AssetLedgerService $assets,
        private readonly CommunityContentService $community,
    ) {}

    public function rewardPoints(): int
    {
        $amounts = $this->settings->read('points.source_reward_amounts')['value'];

        return max(0, (int) (is_array($amounts) ? ($amounts['circle_checkin'] ?? self::DEFAULT_REWARD_POINTS) : self::DEFAULT_REWARD_POINTS));
    }

    /**
     * 打卡状态：今日是否已打、连续天数、累计天数、最近记录。
     *
     * @return array<string, mixed>
     */
    public function status(User $user, Circle $circle): array
    {
        $today = CarbonImmutable::today();
        $records = CircleCheckin::query()
            ->with('syncedPost:id,public_id,status')
            ->where('circle_id', $circle->id)
            ->where('user_id', $user->id)
            ->orderByDesc('checkin_date')
            ->limit(60)
            ->get();
        $todayRecord = $records->first(fn (CircleCheckin $item) => $item->checkin_date->isSameDay($today));
        // 打卡奖励每天只发一次：已在本圈或其它圈领过，本圈今天再打卡不再加积分。
        $rewardClaimed = $this->rewardedToday($user, $today);

        return [
            'today_checked' => $todayRecord !== null,
            'streak_days' => $this->streakDays($records, $today),
            'total_days' => CircleCheckin::query()
                ->where('circle_id', $circle->id)
                ->where('user_id', $user->id)
                ->count(),
            'reward_points' => $todayRecord?->reward_points ?? ($rewardClaimed ? 0 : $this->rewardPoints()),
            'daily_reward_claimed' => $rewardClaimed,
            'content_min_length' => self::CONTENT_MIN,
            'content_max_length' => self::CONTENT_MAX,
            'max_images' => self::MAX_IMAGES,
            'recent' => $records->take(10)->map(fn (CircleCheckin $item) => $this->present($item))->values(),
        ];
    }

    /**
     * 提交打卡：写入记录、发放积分，按需同步一条圈内动态。
     *
     * @param  array{content: string, image_file_ids?: array<int, string>, sync_to_circle?: bool}  $data
     * @return array<string, mixed>
     */
    public function submit(User $user, Circle $circle, array $data): array
    {
        $today = CarbonImmutable::today();
        $content = trim((string) $data['content']);
        if (mb_strlen($content) < self::CONTENT_MIN) {
            throw ValidationException::withMessages(['content' => '打卡内容至少 '.self::CONTENT_MIN.' 个字。']);
        }
        if (mb_strlen($content) > self::CONTENT_MAX) {
            throw ValidationException::withMessages(['content' => '打卡内容不能超过 '.self::CONTENT_MAX.' 个字。']);
        }
        if (CircleCheckin::query()
            ->where('circle_id', $circle->id)
            ->where('user_id', $user->id)
            ->whereDate('checkin_date', $today)
            ->exists()) {
            throw ValidationException::withMessages(['checkin' => '今天已经打过卡了，明天再来。']);
        }

        $imageIds = $this->validateImages($user, $data['image_file_ids'] ?? []);
        $reward = $this->rewardPoints();
        $syncToCircle = (bool) ($data['sync_to_circle'] ?? true);

        $record = DB::transaction(function () use ($user, $circle, $today, $content, $imageIds, $reward, $syncToCircle): CircleCheckin {
            // 奖励每天只发一次：先锁用户行，避免同时在多个圈子提交时各领一份积分。
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            $reward = $this->rewardedToday($user, $today) ? 0 : $reward;
            $record = CircleCheckin::query()->create([
                'circle_id' => $circle->id,
                'user_id' => $user->id,
                'checkin_date' => $today,
                'content' => $content,
                'image_file_ids' => $imageIds === [] ? null : $imageIds,
                'reward_points' => $reward,
            ]);

            if ($reward > 0) {
                $this->assets->grantPoints(
                    $user,
                    $reward,
                    self::SOURCE_CODE,
                    $record->public_id,
                    '圈内学习打卡奖励',
                    'circle-checkin:'.$record->public_id,
                );
            }

            if ($syncToCircle) {
                $post = $this->community->createPost($user, [
                    'title' => '学习打卡 · '.$today->format('n月j日'),
                    // 追加话题标签，既保留打卡语义，也满足社区正文最短长度规则
                    'content' => $content."\n\n#学习打卡 #备考日常",
                    'category_code' => 'experience',
                    'circle_id' => $circle->id,
                    'circle_ids' => [$circle->id],
                    'image_file_ids' => $imageIds,
                ], 'circle-checkin-'.$record->public_id);
                $record->forceFill(['synced_post_id' => $post->id])->save();
            }

            return $record;
        });

        $post = $record->syncedPost;

        return [
            'id' => $record->public_id,
            'checkin_date' => $record->checkin_date->toDateString(),
            'content' => $record->content,
            'reward_points' => (int) $record->reward_points,
            'streak_days' => $this->streakDays(
                CircleCheckin::query()
                    ->where('circle_id', $circle->id)
                    ->where('user_id', $user->id)
                    ->orderByDesc('checkin_date')
                    ->limit(60)
                    ->get(),
                $today,
            ),
            'post_id' => $post?->public_id,
            'post_status' => $post?->status,
        ];
    }

    /** 今天是否已经领过打卡奖励（跨圈子共享，按用户维度计一次）。 */
    private function rewardedToday(User $user, CarbonImmutable $today): bool
    {
        return CircleCheckin::query()
            ->where('user_id', $user->id)
            ->whereDate('checkin_date', $today)
            ->where('reward_points', '>', 0)
            ->exists();
    }

    /** @return array<string, mixed> */
    private function present(CircleCheckin $item): array
    {
        return [
            'id' => $item->public_id,
            'checkin_date' => $item->checkin_date->toDateString(),
            'content' => $item->content,
            'reward_points' => (int) $item->reward_points,
            'synced_post_id' => $item->syncedPost?->public_id,
            'synced_post_status' => $item->syncedPost?->status,
            'created_at' => $item->created_at?->toDateTimeString(),
        ];
    }

    /**
     * @param  Collection<int, CircleCheckin>  $records
     */
    private function streakDays($records, CarbonImmutable $today): int
    {
        $dates = $records
            ->map(fn (CircleCheckin $item) => $item->checkin_date->toDateString())
            ->flip();
        $cursor = $dates->has($today->toDateString()) ? $today : $today->subDay();
        $streak = 0;
        while ($dates->has($cursor->toDateString())) {
            $streak++;
            $cursor = $cursor->subDay();
        }

        return $streak;
    }

    /**
     * @param  array<int, string>  $imageIds
     * @return array<int, string>
     */
    private function validateImages(User $user, array $imageIds): array
    {
        $imageIds = array_values(array_unique(array_filter($imageIds)));
        if (count($imageIds) > self::MAX_IMAGES) {
            throw ValidationException::withMessages(['image_file_ids' => '打卡照片最多 '.self::MAX_IMAGES.' 张。']);
        }
        if ($imageIds === []) {
            return [];
        }

        $files = UploadedFile::query()->whereIn('public_id', $imageIds)->get();
        $invalid = $files->count() !== count($imageIds)
            || $files->contains(fn (UploadedFile $file) => $file->owner_user_id !== $user->id
                || $file->purpose !== 'community'
                || $file->status !== 'clean'
                || ! str_starts_with((string) $file->detected_mime, 'image/'));
        if ($invalid) {
            throw ValidationException::withMessages(['image_file_ids' => '打卡照片不存在、未通过安全扫描或不属于当前用户。']);
        }

        return $imageIds;
    }
}
