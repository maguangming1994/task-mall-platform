<?php

namespace App\Modules\Operations\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DataScreenService
{
    private const TASK_CATEGORY_LABELS = [
        'onboarding' => '新手任务',
        'daily' => '日常任务',
        'community' => '社区任务',
        'commerce' => '商城任务',
        'research' => '调研任务',
        'campaign' => '活动任务',
        'errand' => '跑腿任务',
        'study' => '学习任务',
        'skill' => '技能服务',
        'lost_found' => '失物招领',
        'teamup' => '组队活动',
    ];

    public function data(?int $campusId, int $days = 7, bool $fresh = false): array
    {
        $days = in_array($days, [1, 7, 30], true) ? $days : 7;
        $cacheKey = sprintf('admin:data-screen:%s:%d', $campusId ?: 'all', $days);

        if ($fresh) {
            $data = $this->build($campusId, $days);
            Cache::put($cacheKey, $data, 60);

            return $data;
        }

        return Cache::remember($cacheKey, 60, fn () => $this->build($campusId, $days));
    }

    private function build(?int $campusId, int $days): array
    {
        $today = CarbonImmutable::today();
        $tomorrow = $today->addDay();
        $yesterday = $today->subDay();
        $rangeStart = $today->subDays($days - 1);

        $talentQuery = DB::table('talent_profiles')->where('status', 'active');
        if ($campusId) {
            $talentQuery->where('campus_id', $campusId);
        }
        $talentTotal = (clone $talentQuery)->count();
        $talentToday = (clone $talentQuery)->where('approved_at', '>=', $today)->where('approved_at', '<', $tomorrow)->count();
        $talentYesterday = (clone $talentQuery)->where('approved_at', '>=', $yesterday)->where('approved_at', '<', $today)->count();
        $talentBeforeToday = (clone $talentQuery)->where(function ($query) use ($today): void {
            $query->whereNull('approved_at')->orWhere('approved_at', '<', $today);
        })->count();

        $taskQuery = DB::table('tasks');
        if ($campusId) {
            $taskQuery->where('campus_id', $campusId);
        }
        $taskTotal = (clone $taskQuery)->count();
        $taskToday = (clone $taskQuery)->where('created_at', '>=', $today)->where('created_at', '<', $tomorrow)->count();
        $taskYesterday = (clone $taskQuery)->where('created_at', '>=', $yesterday)->where('created_at', '<', $today)->count();
        $taskBeforeToday = (clone $taskQuery)->where('created_at', '<', $today)->count();
        $taskPublished = (clone $taskQuery)->where('status', 'published')->count();
        $taskInProgress = (clone $taskQuery)->whereIn('status', ['published', 'scheduled', 'paused'])->count();
        $viewTotal = (int) (clone $taskQuery)->whereNotNull('published_version_no')->sum('view_count');

        $postQuery = DB::table('community_posts')->where('status', 'published');
        if ($campusId) {
            $postQuery->where('campus_id', $campusId);
        }
        $likeTotal = (int) (clone $postQuery)->sum('like_count');
        $commentTotal = (int) (clone $postQuery)->sum('comment_count');
        $likeToday = $this->communityEventCount('community_post_likes', $today, $tomorrow, $campusId);
        $likeYesterday = $this->communityEventCount('community_post_likes', $yesterday, $today, $campusId);
        $commentToday = $this->communityEventCount('community_comments', $today, $tomorrow, $campusId, true);
        $commentYesterday = $this->communityEventCount('community_comments', $yesterday, $today, $campusId, true);

        $claimQuery = DB::table('task_claims')->join('tasks', 'tasks.id', '=', 'task_claims.task_id');
        if ($campusId) {
            $claimQuery->where('tasks.campus_id', $campusId);
        }
        $claimedTotal = (clone $claimQuery)->count();
        $completedTotal = (clone $claimQuery)->whereNotNull('task_claims.approved_at')->count();
        $completedToday = (clone $claimQuery)->where('task_claims.approved_at', '>=', $today)->where('task_claims.approved_at', '<', $tomorrow)->count();
        $completedYesterday = (clone $claimQuery)->where('task_claims.approved_at', '>=', $yesterday)->where('task_claims.approved_at', '<', $today)->count();

        $talentDaily = DB::table('talent_profiles')
            ->where('status', 'active')
            ->when($campusId, fn ($query) => $query->where('campus_id', $campusId))
            ->where('approved_at', '>=', $rangeStart)
            ->where('approved_at', '<', $tomorrow)
            ->selectRaw('DATE(approved_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');
        $talentBase = DB::table('talent_profiles')
            ->where('status', 'active')
            ->when($campusId, fn ($query) => $query->where('campus_id', $campusId))
            ->where(function ($query) use ($rangeStart): void {
                $query->whereNull('approved_at')->orWhere('approved_at', '<', $rangeStart);
            })
            ->count();

        $publishedDaily = DB::table('tasks')
            ->when($campusId, fn ($query) => $query->where('campus_id', $campusId))
            ->where('published_at', '>=', $rangeStart)
            ->where('published_at', '<', $tomorrow)
            ->selectRaw('DATE(published_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');
        $completedDaily = DB::table('task_claims')
            ->join('tasks', 'tasks.id', '=', 'task_claims.task_id')
            ->when($campusId, fn ($query) => $query->where('tasks.campus_id', $campusId))
            ->where('task_claims.approved_at', '>=', $rangeStart)
            ->where('task_claims.approved_at', '<', $tomorrow)
            ->selectRaw('DATE(task_claims.approved_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');
        $likeDaily = DB::table('community_post_likes')
            ->join('community_posts', 'community_posts.id', '=', 'community_post_likes.community_post_id')
            ->where('community_posts.status', 'published')
            ->when($campusId, fn ($query) => $query->where('community_posts.campus_id', $campusId))
            ->where('community_post_likes.created_at', '>=', $rangeStart)
            ->where('community_post_likes.created_at', '<', $tomorrow)
            ->selectRaw('DATE(community_post_likes.created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');
        $commentDaily = DB::table('community_comments')
            ->join('community_posts', 'community_posts.id', '=', 'community_comments.community_post_id')
            ->where('community_comments.status', 'published')
            ->when($campusId, fn ($query) => $query->where('community_posts.campus_id', $campusId))
            ->where('community_comments.created_at', '>=', $rangeStart)
            ->where('community_comments.created_at', '<', $tomorrow)
            ->selectRaw('DATE(community_comments.created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $talentTrend = [];
        $taskTrend = [];
        $engagementTrend = [];
        $cumulativeTalents = $talentBase;
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = $today->subDays($i);
            $key = $date->toDateString();
            $label = $date->format('m-d');
            $newTalents = (int) ($talentDaily[$key] ?? 0);
            $cumulativeTalents += $newTalents;
            $talentTrend[] = ['date' => $label, 'total' => $cumulativeTalents, 'new' => $newTalents];
            $taskTrend[] = [
                'date' => $label,
                'published' => (int) ($publishedDaily[$key] ?? 0),
                'completed' => (int) ($completedDaily[$key] ?? 0),
            ];
            $engagementTrend[] = [
                'date' => $label,
                'likes' => (int) ($likeDaily[$key] ?? 0),
                'comments' => (int) ($commentDaily[$key] ?? 0),
            ];
        }

        if ($days === 1) {
            [$talentTrend, $taskTrend, $engagementTrend] = $this->todayTrends($campusId, $today);
        }

        $platformLabels = DB::table('talent_platforms')->pluck('name', 'code');
        $platformRows = DB::table('talent_profiles')
            ->where('status', 'active')
            ->when($campusId, fn ($query) => $query->where('campus_id', $campusId))
            ->selectRaw('primary_platform_code, COUNT(*) as total')
            ->groupBy('primary_platform_code')
            ->pluck('total', 'primary_platform_code')
            ->filter(fn ($count, $code) => $code !== null && $code !== '');
        $platformTotal = max((int) $platformRows->sum(), 1);
        $platforms = $platformRows
            ->map(fn ($count, $code) => [
                'code' => (string) $code,
                'label' => (string) ($platformLabels[$code] ?? $code),
                'count' => (int) $count,
                'ratio' => round((int) $count / $platformTotal * 100, 1),
            ])
            ->sortByDesc('count')
            ->take(5)
            ->values()
            ->all();

        $categoryRows = DB::table('tasks')
            ->join('task_versions', function ($join): void {
                $join->on('task_versions.task_id', '=', 'tasks.id')
                    ->on('task_versions.version_no', '=', 'tasks.published_version_no');
            })
            ->when($campusId, fn ($query) => $query->where('tasks.campus_id', $campusId))
            ->selectRaw("task_versions.content->>'category' as category, COUNT(*) as total")
            ->groupBy('category')
            ->pluck('total', 'category');
        $categoryTotal = max((int) $categoryRows->sum(), 1);
        $categories = $categoryRows
            ->map(fn ($count, $category) => [
                'category' => (string) ($category ?: 'other'),
                'label' => self::TASK_CATEGORY_LABELS[$category] ?? '其他',
                'count' => (int) $count,
                'ratio' => round((int) $count / $categoryTotal * 100, 1),
            ])
            ->sortByDesc('count')
            ->take(6)
            ->values()
            ->all();

        $campuses = $this->campusRanking($campusId);
        $talents = DB::table('talent_profiles')
            ->where('status', 'active')
            ->when($campusId, fn ($query) => $query->where('campus_id', $campusId))
            ->orderByDesc('follower_count')
            ->limit(5)
            ->get(['display_name', 'primary_platform_code', 'follower_count'])
            ->map(fn ($row) => [
                'name' => (string) $row->display_name,
                'platform' => (string) ($platformLabels[$row->primary_platform_code] ?? $row->primary_platform_code),
                'followers' => (int) $row->follower_count,
            ])
            ->all();

        return [
            'summary' => [
                'talents' => ['total' => $talentTotal, 'today' => $talentToday, 'change_pct' => $this->changePct($talentTotal, $talentBeforeToday)],
                'tasks' => ['total' => $taskTotal, 'today' => $taskToday, 'change_pct' => $this->changePct($taskTotal, $taskBeforeToday), 'published' => $taskPublished, 'in_progress' => $taskInProgress],
                'views' => ['total' => $viewTotal, 'today' => null, 'change_pct' => null],
                'likes' => ['total' => $likeTotal, 'today' => $likeToday, 'change_pct' => $this->changePct($likeToday, $likeYesterday)],
                'comments' => ['total' => $commentTotal, 'today' => $commentToday, 'change_pct' => $this->changePct($commentToday, $commentYesterday)],
                'completed' => ['total' => $completedTotal, 'today' => $completedToday, 'change_pct' => $this->changePct($completedToday, $completedYesterday), 'rate' => $claimedTotal > 0 ? round($completedTotal / $claimedTotal * 100, 1) : 0.0],
            ],
            'trends' => [
                'talents' => $talentTrend,
                'tasks' => $taskTrend,
                'engagement' => $engagementTrend,
            ],
            'distributions' => [
                'platforms' => $platforms,
                'categories' => $categories,
                'category_total' => (int) $categoryRows->sum(),
            ],
            'rankings' => [
                'campuses' => $campuses,
                'talents' => $talents,
            ],
            'feed' => $this->feed($campusId),
            'meta' => [
                'campus_id' => $campusId,
                'days' => $days,
                'generated_at' => now()->toIso8601String(),
                'views_today_supported' => false,
            ],
        ];
    }

    private function todayTrends(?int $campusId, CarbonImmutable $today): array
    {
        $tomorrow = $today->addDay();

        $talentTimes = DB::table('talent_profiles')
            ->where('status', 'active')
            ->when($campusId, fn ($query) => $query->where('campus_id', $campusId))
            ->where('approved_at', '>=', $today)
            ->where('approved_at', '<', $tomorrow)
            ->pluck('approved_at');
        $talentBase = DB::table('talent_profiles')
            ->where('status', 'active')
            ->when($campusId, fn ($query) => $query->where('campus_id', $campusId))
            ->where(function ($query) use ($today): void {
                $query->whereNull('approved_at')->orWhere('approved_at', '<', $today);
            })
            ->count();
        $publishedTimes = DB::table('tasks')
            ->when($campusId, fn ($query) => $query->where('campus_id', $campusId))
            ->where('published_at', '>=', $today)
            ->where('published_at', '<', $tomorrow)
            ->pluck('published_at');
        $completedTimes = DB::table('task_claims')
            ->join('tasks', 'tasks.id', '=', 'task_claims.task_id')
            ->when($campusId, fn ($query) => $query->where('tasks.campus_id', $campusId))
            ->where('task_claims.approved_at', '>=', $today)
            ->where('task_claims.approved_at', '<', $tomorrow)
            ->pluck('task_claims.approved_at');
        $likeTimes = DB::table('community_post_likes')
            ->join('community_posts', 'community_posts.id', '=', 'community_post_likes.community_post_id')
            ->where('community_posts.status', 'published')
            ->when($campusId, fn ($query) => $query->where('community_posts.campus_id', $campusId))
            ->where('community_post_likes.created_at', '>=', $today)
            ->where('community_post_likes.created_at', '<', $tomorrow)
            ->pluck('community_post_likes.created_at');
        $commentTimes = DB::table('community_comments')
            ->join('community_posts', 'community_posts.id', '=', 'community_comments.community_post_id')
            ->where('community_comments.status', 'published')
            ->where('community_posts.status', 'published')
            ->when($campusId, fn ($query) => $query->where('community_posts.campus_id', $campusId))
            ->where('community_comments.created_at', '>=', $today)
            ->where('community_comments.created_at', '<', $tomorrow)
            ->pluck('community_comments.created_at');

        $talentHours = $this->countByHour($talentTimes);
        $publishedHours = $this->countByHour($publishedTimes);
        $completedHours = $this->countByHour($completedTimes);
        $likeHours = $this->countByHour($likeTimes);
        $commentHours = $this->countByHour($commentTimes);

        $talentTrend = [];
        $taskTrend = [];
        $engagementTrend = [];
        $cumulativeTalents = $talentBase;
        $lastHour = min(23, (int) CarbonImmutable::now()->format('G'));
        for ($hour = 0; $hour <= $lastHour; $hour++) {
            $label = str_pad((string) $hour, 2, '0', STR_PAD_LEFT).':00';
            $newTalents = $talentHours[$hour];
            $cumulativeTalents += $newTalents;
            $talentTrend[] = ['date' => $label, 'total' => $cumulativeTalents, 'new' => $newTalents];
            $taskTrend[] = [
                'date' => $label,
                'published' => $publishedHours[$hour],
                'completed' => $completedHours[$hour],
            ];
            $engagementTrend[] = [
                'date' => $label,
                'likes' => $likeHours[$hour],
                'comments' => $commentHours[$hour],
            ];
        }

        return [$talentTrend, $taskTrend, $engagementTrend];
    }

    private function countByHour(Collection $timestamps): array
    {
        $counts = array_fill(0, 24, 0);
        foreach ($timestamps as $timestamp) {
            if (empty($timestamp)) {
                continue;
            }
            $hour = (int) CarbonImmutable::parse($timestamp)->format('G');
            $counts[$hour]++;
        }

        return $counts;
    }

    private function communityEventCount(string $table, CarbonImmutable $from, CarbonImmutable $to, ?int $campusId, bool $publishedOnly = false): int
    {
        $query = DB::table($table)
            ->join('community_posts', 'community_posts.id', '=', "{$table}.community_post_id")
            ->where('community_posts.status', 'published')
            ->where("{$table}.created_at", '>=', $from)
            ->where("{$table}.created_at", '<', $to);
        if ($publishedOnly) {
            $query->where("{$table}.status", 'published');
        }
        if ($campusId) {
            $query->where('community_posts.campus_id', $campusId);
        }

        return $query->count();
    }

    private function campusRanking(?int $campusId): array
    {
        $campusNames = DB::table('campuses')->when($campusId, fn ($query) => $query->where('id', $campusId))->pluck('name', 'id');
        $campusDau = DB::table('user_devices')
            ->join('users', 'users.id', '=', 'user_devices.user_id')
            ->whereNull('user_devices.revoked_at')
            ->whereNotNull('users.campus_id')
            ->whereDate('user_devices.last_active_at', today())
            ->when($campusId, fn ($query) => $query->where('users.campus_id', $campusId))
            ->selectRaw('users.campus_id, COUNT(DISTINCT user_devices.user_id) as total')
            ->groupBy('users.campus_id')
            ->pluck('total', 'users.campus_id');
        $campusTasks = DB::table('tasks')
            ->whereNotNull('campus_id')
            ->whereIn('status', ['published', 'scheduled', 'paused'])
            ->when($campusId, fn ($query) => $query->where('campus_id', $campusId))
            ->selectRaw('campus_id, COUNT(*) as total')
            ->groupBy('campus_id')
            ->pluck('total', 'campus_id');

        return collect($campusNames)
            ->map(fn ($name, $id) => [
                'name' => (string) $name,
                'dau' => (int) ($campusDau[$id] ?? 0),
                'task_count' => (int) ($campusTasks[$id] ?? 0),
            ])
            ->sortByDesc(fn (array $row) => $row['dau'] * 100000 + $row['task_count'])
            ->take(5)
            ->values()
            ->all();
    }

    private function feed(?int $campusId): array
    {
        $items = collect();

        $talentRows = DB::table('talent_profiles')
            ->where('status', 'active')
            ->whereNotNull('approved_at')
            ->when($campusId, fn ($query) => $query->where('campus_id', $campusId))
            ->orderByDesc('approved_at')
            ->limit(3)
            ->get(['display_name', 'approved_at']);
        foreach ($talentRows as $row) {
            $items->push([
                'type' => 'talent',
                'label' => '入驻',
                'text' => '达人「'.$row->display_name.'」通过审核',
                'at' => CarbonImmutable::parse($row->approved_at)->toIso8601String(),
            ]);
        }

        $taskRows = DB::table('tasks')
            ->join('task_versions', function ($join): void {
                $join->on('task_versions.task_id', '=', 'tasks.id')
                    ->on('task_versions.version_no', '=', 'tasks.published_version_no');
            })
            ->whereNotNull('tasks.published_at')
            ->when($campusId, fn ($query) => $query->where('tasks.campus_id', $campusId))
            ->orderByDesc('tasks.published_at')
            ->limit(3)
            ->get([DB::raw("task_versions.content->>'title' as title"), 'tasks.published_at']);
        foreach ($taskRows as $row) {
            $items->push([
                'type' => 'task',
                'label' => '任务',
                'text' => '任务《'.($row->title ?: '未命名任务').'》已上架',
                'at' => CarbonImmutable::parse($row->published_at)->toIso8601String(),
            ]);
        }

        $claimRows = DB::table('task_claims')
            ->join('tasks', 'tasks.id', '=', 'task_claims.task_id')
            ->whereNotNull('task_claims.approved_at')
            ->when($campusId, fn ($query) => $query->where('tasks.campus_id', $campusId))
            ->orderByDesc('task_claims.approved_at')
            ->limit(3)
            ->get([DB::raw("task_claims.task_snapshot->>'title' as title"), 'task_claims.approved_at']);
        foreach ($claimRows as $row) {
            $items->push([
                'type' => 'completed',
                'label' => '完成',
                'text' => '任务《'.($row->title ?: '任务').'》完成验收',
                'at' => CarbonImmutable::parse($row->approved_at)->toIso8601String(),
            ]);
        }

        $likeRows = DB::table('community_post_likes')
            ->join('community_posts', 'community_posts.id', '=', 'community_post_likes.community_post_id')
            ->where('community_posts.status', 'published')
            ->when($campusId, fn ($query) => $query->where('community_posts.campus_id', $campusId))
            ->orderByDesc('community_post_likes.created_at')
            ->limit(3)
            ->get(['community_posts.title', 'community_post_likes.created_at']);
        foreach ($likeRows as $row) {
            $items->push([
                'type' => 'like',
                'label' => '点赞',
                'text' => '《'.$row->title.'》获得新的点赞',
                'at' => CarbonImmutable::parse($row->created_at)->toIso8601String(),
            ]);
        }

        $commentRows = DB::table('community_comments')
            ->join('community_posts', 'community_posts.id', '=', 'community_comments.community_post_id')
            ->where('community_comments.status', 'published')
            ->where('community_posts.status', 'published')
            ->when($campusId, fn ($query) => $query->where('community_posts.campus_id', $campusId))
            ->orderByDesc('community_comments.created_at')
            ->limit(3)
            ->get(['community_posts.title', 'community_comments.created_at']);
        foreach ($commentRows as $row) {
            $items->push([
                'type' => 'comment',
                'label' => '评论',
                'text' => '《'.$row->title.'》收到新的评论',
                'at' => CarbonImmutable::parse($row->created_at)->toIso8601String(),
            ]);
        }

        return $items->sortByDesc('at')->take(8)->values()->all();
    }

    private function changePct(int|float $current, int|float $previous): float
    {
        if ($previous <= 0) {
            return $current > 0 ? 100.0 : 0.0;
        }

        return round(($current - $previous) / $previous * 100, 1);
    }
}
