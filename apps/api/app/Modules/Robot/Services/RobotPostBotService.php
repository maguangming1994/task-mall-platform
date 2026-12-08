<?php

namespace App\Modules\Robot\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Campus\Models\Campus;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Community\Services\CommunityContentService;
use App\Modules\Robot\Models\RobotPostBot;
use App\Modules\Robot\Models\RobotPostBotLog;
use App\Modules\Robot\Models\RobotPostTemplate;
use Illuminate\Support\Str;
use Throwable;

class RobotPostBotService
{
    public function __construct(
        private readonly CommunityContentService $content,
        private readonly RobotPostAiService $ai,
    ) {}

    /**
     * 扫描启用中的发帖机器人，满足频率与时段时按内容来源发布一条帖子。
     *
     * @return array{posted: int, checked: int}
     */
    public function dispatchDue(?string $publicId = null, int $limit = 20): array
    {
        $query = RobotPostBot::query()->where('enabled', true)->orderBy('id');
        if (is_string($publicId) && $publicId !== '') {
            $query->where('public_id', $publicId);
        }

        $posted = 0;
        $checked = 0;
        foreach ($query->limit(max(1, $limit))->get() as $bot) {
            $checked++;
            if (! $this->due($bot)) {
                continue;
            }

            $postedToday = $bot->posted_date?->toDateString() === now()->toDateString() ? (int) $bot->posted_today : 0;
            $remaining = max(0, (int) $bot->posts_per_day - $postedToday);
            $batch = min(max(1, (int) $bot->posts_per_run), $remaining);
            for ($sequence = 1; $sequence <= $batch; $sequence++) {
                if ($this->publishOne($bot, null, $sequence) === null) {
                    break;
                }
                $posted++;
            }
        }

        return ['posted' => $posted, 'checked' => $checked];
    }

    /** 立即发布一条（后台手动触发），不受每日次数与时段限制。 */
    public function publishNow(RobotPostBot $bot, AdminUser $admin): CommunityPost
    {
        $post = $this->publishOne($bot, $admin);
        if ($post === null) {
            throw new \RuntimeException($bot->fresh()->last_error ?: '发帖失败，请检查机器人配置。');
        }

        return $post;
    }

    private function publishOne(RobotPostBot $bot, ?AdminUser $admin = null, ?int $sequence = null): ?CommunityPost
    {
        // 调用方传入管理员表示后台手动触发，否则为调度器自动触发；每次尝试都留痕，便于排查。
        $attempt = [
            'trigger' => $admin === null ? 'scheduled' : 'manual',
            'status' => 'failed',
            'content_source' => $bot->content_source,
            'title' => null,
            'community_post_id' => null,
            'error' => null,
            'context' => [],
        ];
        $post = null;

        try {
            $admin ??= $this->admin($bot);
            if ($admin === null) {
                $attempt['error'] = '缺少可用的管理员账号，无法以运营身份发布。';
                $bot->forceFill(['last_error' => $attempt['error']])->save();

                return null;
            }

            $content = $this->resolveContent($bot);
            if ($content === null) {
                $attempt['error'] = $bot->fresh()->last_error ?: '没有可用的内容来源，请检查帖子池或历史帖子条件。';

                return null;
            }
            $attempt['title'] = mb_substr($content['title'], 0, 200);

            try {
                $post = $this->content->createPostAsAdmin($admin, $this->author($bot), [
                    'title' => $content['title'],
                    'content' => $content['content'],
                    'category_code' => $bot->category_code,
                    'admin_note' => '发帖机器人「'.$bot->name.'」自动发布。',
                    'idempotency_key' => 'post-bot:'.$bot->public_id.':'.now()->format('YmdHi').':'.($sequence ?? (string) Str::ulid()),
                ]);
            } catch (Throwable $exception) {
                // 发布失败时释放模板占用，避免模板被永久消耗。
                if (! empty($content['template_id'])) {
                    RobotPostTemplate::query()->whereKey($content['template_id'])->update(['used_at' => null]);
                }
                $attempt['error'] = mb_substr($exception->getMessage(), 0, 2000);
                $attempt['context'] = ['exception' => get_class($exception)];
                $bot->forceFill(['last_error' => mb_substr($exception->getMessage(), 0, 500)])->save();

                return null;
            }

            // createPostAsAdmin 不写校区，机器人帖子必须落到目标学校，前台按校区展示才能命中。
            if ($post->campus_id !== $bot->campus_id) {
                $post->forceFill(['campus_id' => $bot->campus_id])->save();
            }

            // 发布成功后才消费帖子池模板；失败路径不会写 used_at，模板可继续重试。
            if (! empty($content['template_id'])) {
                RobotPostTemplate::query()->whereKey($content['template_id'])->update(['used_at' => now()]);
            }

            $today = now()->toDateString();
            $bot->forceFill([
                'posted_today' => $bot->posted_date?->toDateString() === $today ? $bot->posted_today + 1 : 1,
                'posted_date' => $today,
                'last_posted_at' => now(),
                'last_error' => null,
            ])->save();

            $attempt['status'] = 'success';
            $attempt['community_post_id'] = (int) $post->id;
            $attempt['error'] = null;

            return $post;
        } finally {
            $this->recordLog($bot, $attempt);
        }
    }

    /** 写一条发布尝试日志；写入失败绝不影响发帖主流程。 */
    private function recordLog(RobotPostBot $bot, array $attempt): void
    {
        try {
            RobotPostBotLog::query()->create([
                'robot_post_bot_id' => $bot->id,
                'trigger' => $attempt['trigger'] ?? 'scheduled',
                'status' => $attempt['status'] ?? 'failed',
                'content_source' => $attempt['content_source'] ?? null,
                'title' => $attempt['title'] ?? null,
                'community_post_id' => $attempt['community_post_id'] ?? null,
                'error' => $attempt['error'] ?? null,
                'context' => empty($attempt['context']) ? null : $attempt['context'],
            ]);
        } catch (Throwable) {
            // 忽略日志写入异常。
        }
    }

    /** @return array{title: string, content: string, template_id?: int}|null */
    private function resolveContent(RobotPostBot $bot): ?array
    {
        $content = match ($bot->content_source) {
            'pool' => $this->fromPool($bot),
            'history' => $this->fromHistory($bot),
            'ai' => $this->fromAi($bot),
            default => null,
        };

        if ($content !== null) {
            return $content;
        }
        if ($bot->last_error === null) {
            $bot->forceFill(['last_error' => '没有可用的内容来源，请检查帖子池或历史帖子条件。'])->save();
        }

        return null;
    }

    /** @return array{title: string, content: string, template_id?: int}|null */
    private function fromPool(RobotPostBot $bot): ?array
    {
        $template = RobotPostTemplate::query()
            ->where('robot_post_bot_id', $bot->id)
            ->where('enabled', true)
            ->orderByRaw('used_at IS NULL DESC')
            ->orderBy('used_at')
            ->orderBy('sort')
            ->orderBy('id')
            ->first();
        if ($template === null) {
            return null;
        }

        // 原子占用模板，避免并发轮询同时选中同一条；发布失败会在 publishOne 中释放。
        $claimed = RobotPostTemplate::query()
            ->whereKey($template->id)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);
        if ($claimed === 0) {
            return null;
        }

        return $this->fillVariables($bot, $template->title, $template->content) + ['template_id' => (int) $template->id];
    }

    /** @return array{title: string, content: string}|null */
    private function fromHistory(RobotPostBot $bot): ?array
    {
        $candidates = CommunityPost::query()
            ->where('campus_id', $bot->campus_id)
            ->where('category_code', $bot->category_code)
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now()->subDays(3))
            ->where('like_count', '>=', (int) $bot->history_min_likes)
            ->orderByDesc('like_count')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        foreach ($candidates as $post) {
            $published = CommunityPost::query()
                ->where('user_id', $this->author($bot)->id)
                ->where('title', $post->title)
                ->exists();
            if (! $published) {
                return $this->fillVariables($bot, $post->title, $post->content);
            }
        }

        return null;
    }

    /** @return array{title: string, content: string}|null */
    private function fromAi(RobotPostBot $bot): ?array
    {
        // 把该机器人作者最近发布过的标题带给 AI，并在本地再过滤一次，避免生成重复帖子。
        $recentTitles = CommunityPost::query()
            ->where('user_id', $this->author($bot)->id)
            ->orderByDesc('id')
            ->limit(50)
            ->pluck('title')
            ->all();

        try {
            $items = $this->ai->generate($bot, 3, $bot->ai_prompt, $recentTitles);
        } catch (Throwable $exception) {
            $bot->forceFill(['last_error' => mb_substr($exception->getMessage(), 0, 500)])->save();

            return null;
        }

        return $items[0] ?? null;
    }

    /** @return array{title: string, content: string} */
    private function fillVariables(RobotPostBot $bot, string $title, string $content): array
    {
        $campus = Campus::query()->find($bot->campus_id);
        $replace = [
            '${campus}' => (string) ($campus?->name ?? '校园'),
            '${date}' => now()->format('Y-m-d'),
            '${weekday}' => now()->locale('zh_CN')->isoFormat('dddd'),
            '${category}' => CommunityPost::CATEGORIES[$bot->category_code] ?? '',
        ];

        return ['title' => strtr($title, $replace), 'content' => strtr($content, $replace)];
    }

    private function author(RobotPostBot $bot): User
    {
        if ($bot->author_user_id !== null) {
            $author = User::query()->find($bot->author_user_id);
            if ($author !== null) {
                return $author;
            }
        }

        $campus = Campus::query()->find($bot->campus_id);
        $author = User::query()->create([
            'campus_id' => $bot->campus_id,
            'nickname' => ($campus?->name ?: '校园').'小助手',
            'status' => 'active',
            'is_bot' => true,
        ]);
        $bot->forceFill(['author_user_id' => $author->id])->save();

        return $author;
    }

    private function admin(RobotPostBot $bot): ?AdminUser
    {
        if ($bot->created_by_admin_id !== null) {
            $admin = AdminUser::query()->find($bot->created_by_admin_id);
            if ($admin !== null) {
                return $admin;
            }
        }

        return AdminUser::query()->where('status', 'active')->orderBy('id')->first();
    }

    private function due(RobotPostBot $bot): bool
    {
        if (! $this->activeToday($bot) || ! $this->inWindow($bot)) {
            return false;
        }
        $postedToday = $bot->posted_date?->toDateString() === now()->toDateString() ? $bot->posted_today : 0;
        if ($postedToday >= max(1, (int) $bot->posts_per_day)) {
            return false;
        }
        $minutes = max(1, (int) $bot->min_gap_minutes);
        if ($bot->last_posted_at !== null
            && $bot->last_posted_at->copy()->startOfMinute()->addMinutes($minutes)->gt(now()->startOfMinute())) {
            return false;
        }

        return true;
    }

    private function activeToday(RobotPostBot $bot): bool
    {
        $weekdays = collect($bot->active_weekdays ?? [])->map(fn (mixed $day): int => (int) $day)->all();
        if ($weekdays === []) {
            return true;
        }

        return in_array(now()->dayOfWeekIso, $weekdays, true);
    }

    private function inWindow(RobotPostBot $bot): bool
    {
        $start = $this->minutes($bot->active_start);
        $end = $this->minutes($bot->active_end);
        if ($start === null || $end === null || $start === $end) {
            return true;
        }
        $now = now()->hour * 60 + now()->minute;

        return $start < $end ? $now >= $start && $now < $end : $now >= $start || $now < $end;
    }

    private function minutes(?string $value): ?int
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', (string) $value, $matches) !== 1) {
            return null;
        }

        return (int) $matches[1] * 60 + (int) $matches[2];
    }

    /** 在下一次发布前刷新今日计数展示，避免跨天残留。 */
    public function present(RobotPostBot $bot): array
    {
        $today = now()->toDateString();
        $postedToday = $bot->posted_date?->toDateString() === $today ? $bot->posted_today : 0;
        $campus = Campus::query()->find($bot->campus_id);
        $templates = $bot->templates();

        return [
            'id' => $bot->public_id,
            'name' => $bot->name,
            'enabled' => $bot->enabled,
            'campus_id' => $campus?->public_id,
            'campus_name' => $campus?->name,
            'category_code' => $bot->category_code,
            'category_name' => CommunityPost::CATEGORIES[$bot->category_code] ?? $bot->category_code,
            'content_source' => $bot->content_source,
            'posts_per_day' => $bot->posts_per_day,
            'posts_per_run' => max(1, (int) $bot->posts_per_run),
            'posted_today' => $postedToday,
            'active_weekdays' => $bot->active_weekdays ?? [],
            'active_start' => $bot->active_start,
            'active_end' => $bot->active_end,
            'min_gap_minutes' => $bot->min_gap_minutes,
            'history_min_likes' => $bot->history_min_likes,
            'ai_prompt' => $bot->ai_prompt,
            'last_posted_at' => $bot->last_posted_at?->toIso8601String(),
            'last_error' => $bot->last_error,
            'templates_total' => (clone $templates)->count(),
            'templates_available' => (clone $templates)->where('enabled', true)->count(),
            'created_at' => $bot->created_at?->toIso8601String(),
            'updated_at' => $bot->updated_at?->toIso8601String(),
        ];
    }
}
