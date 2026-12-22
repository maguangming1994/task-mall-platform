<?php

namespace App\Modules\Task\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Assets\Models\WalletWithdrawal;
use App\Modules\Circle\Models\CircleMember;
use App\Modules\Talent\Services\TalentDictionaryService;
use App\Modules\Talent\Services\TalentLevelService;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskClaim;
use App\Modules\Task\Models\TaskVersion;
use App\Modules\Task\Services\AccountBatchService;
use App\Modules\Task\Services\TaskClaimService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TaskHallController extends Controller
{
    public function index(Request $request, TaskClaimService $claims, TalentDictionaryService $dictionary, TalentLevelService $levels): JsonResponse
    {
        $filters = $request->validate([
            'keyword' => ['sometimes', 'string', 'max:100'], 'category' => ['sometimes', Task::CATEGORY_RULE],
            'participation_mode' => ['sometimes', 'in:claim_and_submit,claim_and_auto_verify,auto_enroll'],
            'reward_type' => ['sometimes', 'in:points,coupon,wallet_balance'], 'task_type' => ['sometimes', 'in:one_time,daily,weekly,monthly,milestone,repeatable'],
            'talent_category' => ['sometimes', 'nullable', 'string', 'max:24', Rule::in($dictionary->taskCategoryCodes())],
            'level_code' => ['sometimes', 'nullable', 'string', 'max:24', Rule::in($dictionary->levelCodes())],
            'sort' => ['sometimes', 'in:default,latest,reward'],
            'claimable_only' => ['sometimes', 'boolean'],
            'scope' => ['sometimes', 'in:talent'],
        ]);
        // 达人任务大厅：scope=talent 时返回达人专属任务，并附达人任务类目供筛选；默认大厅不含达人专属任务。
        $talentScope = ($filters['scope'] ?? null) === 'talent';
        $items = collect($claims->hall($filters, $request->user(), $talentScope))
            ->when($talentScope, fn ($collection) => $collection->filter(fn (array $task) => (bool) ($task['talent_only'] ?? false))->values())
            ->when(($filters['sort'] ?? null) === 'latest', fn ($collection) => $collection->sortByDesc(fn (array $task) => $task['published_at'] ?? null)->values())
            ->when(($filters['sort'] ?? null) === 'reward', fn ($collection) => $collection->sortByDesc(fn (array $task) => (int) collect($task['rewards'] ?? [])->max('points'))->values());

        return ApiResponse::success([
            'items' => $items->all(),
            'levels' => $levels->levelsPayload(),
            'task_categories' => $talentScope ? $dictionary->taskCategories() : [],
            'withdrawal_notices' => $this->withdrawalNotices(),
            'activity_feed' => $this->activityFeed(),
            'pagination' => ['page' => 1, 'page_size' => $items->count(), 'total' => $items->count()],
        ]);
    }

    public function show(Request $request, string $task, TaskClaimService $claims): JsonResponse
    {
        $task = Task::query()->withoutGlobalScope('campus_context')->where('public_id', $task)->firstOrFail();
        abort_if($task->status !== 'published', 404);
        // 圈内任务不进入学校任务大厅，仅当前圈子成员可通过圈子壳打开详情。
        if ($task->circle_id !== null) {
            $this->assertCircleTaskVisible($request, $task);
        }

        $user = $request->user();
        $presented = $claims->publicTask($task, true, $user);
        abort_if($presented['visibility'] !== 'public', 404);
        if ($presented['talent_only'] ?? false) {
            // 达人模块未开放，或当前达人已停用：达人专属任务完全不可见。
            abort_if(! ($presented['talent_module_enabled'] ?? true), 404);
            abort_if($claims->talentSuspended($user), 404);
        }

        return ApiResponse::success($presented);
    }

    public function claim(Request $request, string $task, TaskClaimService $claims): JsonResponse
    {
        // 手动解析任务：圈内任务不受校区可见范围限制，普通任务仍按校区口径校验。
        $model = Task::query()->withoutGlobalScope('campus_context')->where('public_id', $task)->first();
        abort_if($model === null, 404);
        if ($model->circle_id !== null) {
            $this->assertCircleTaskVisible($request, $model);
        } else {
            abort_unless(Task::query()->whereKey($model->id)->exists(), 404);
        }
        if ($request->has('accounts')) {
            $data = $request->validate(['accounts' => ['required', 'array', 'list', 'min:1', 'max:100'], 'accounts.*' => ['required', 'ulid', 'distinct']]);

            return ApiResponse::success(app(AccountBatchService::class)->claim($request->user(), $model, $data['accounts'], $this->key($request), $claims), 201);
        }
        $claim = $claims->claim($request->user(), $model, $this->key($request));

        return ApiResponse::success($claims->presentClaim($claim), 201);
    }

    /**
     * 圈内任务只对当前圈子成员可见：必须携带匹配的 X-Circle-Id 且为本圈活跃成员。
     */
    private function assertCircleTaskVisible(Request $request, Task $task): void
    {
        $user = $request->user();
        $circleId = $request->attributes->get('circle_database_id');
        abort_if(! $user instanceof User || ! is_int($circleId) || $circleId !== (int) $task->circle_id, 404);
        abort_unless(CircleMember::query()
            ->where('circle_id', $task->circle_id)
            ->where('user_id', $user->id)
            ->where('status', CircleMember::STATUS_ACTIVE)
            ->exists(), 404);
    }

    public function myClaims(Request $request, TaskClaimService $claims): JsonResponse
    {
        $group = $request->string('group')->toString();
        $query = TaskClaim::query()->where('user_id', $request->user()->id);
        if ($group !== '') {
            $statuses = match ($group) {
                // 分组互斥：终态只归属一个分组，避免同一任务同时出现在「进行中」和「未通过」。
                'in_progress' => ['claimed', 'withdrawn', 'submitted', 'reviewing', 'appealed', 'appeal_reviewing'],
                'to_submit' => ['claimed', 'withdrawn'],
                'reviewing' => ['submitted', 'reviewing', 'appealed', 'appeal_reviewing'],
                'rejected' => ['rejected'],
                'completed' => ['approved'],
                'ended' => ['cancelled', 'expired', 'appeal_rejected'],
                default => [],
            };
            $query->whereIn('status', $statuses);
        }
        $items = $query->latest('id')->get()->map(fn (TaskClaim $claim) => $claims->presentClaim($claim));

        return ApiResponse::success(['items' => $items, 'pagination' => ['page' => 1, 'page_size' => $items->count(), 'total' => $items->count()]]);
    }

    public function showClaim(Request $request, TaskClaim $taskClaim, TaskClaimService $claims): JsonResponse
    {
        abort_unless($taskClaim->user_id === $request->user()->id, 404);

        return ApiResponse::success($claims->presentClaim($taskClaim));
    }

    public function cancel(Request $request, TaskClaim $taskClaim, TaskClaimService $claims): JsonResponse
    {
        abort_unless($taskClaim->user_id === $request->user()->id, 404);
        $reason = $request->validate(['reason' => ['sometimes', 'string', 'max:500']])['reason'] ?? '用户主动取消未开始的任务。';
        $claim = $claims->cancel($request->user(), $taskClaim, $reason, $this->key($request));

        return ApiResponse::success($claims->presentClaim($claim));
    }

    /** 用户查看任务素材时打点，用于按使用情况决定素材是否可回收。 */
    public function markMaterialViewed(Request $request, TaskClaim $taskClaim, TaskClaimService $claims): JsonResponse
    {
        abort_unless($taskClaim->user_id === $request->user()->id, 404);
        $set = $claims->markMaterialViewed($request->user(), $taskClaim);

        return ApiResponse::success(['viewed_at' => $set['viewed_at'], 'material_set' => $set]);
    }

    private function key(Request $request): string
    {
        $key = (string) $request->header('Idempotency-Key');
        abort_unless(strlen($key) >= 12 && strlen($key) <= 128, 422, 'Idempotency-Key is required.');

        return $key;
    }

    /**
     * 任务大厅动态：真实的完成/审核通过事件 + 最新发布事件，按时间合并。
     *
     * @return array<int,array<string,mixed>>
     */
    private function activityFeed(): array
    {
        $events = [];

        TaskClaim::query()
            ->with(['task', 'user'])
            ->whereNotNull('approved_at')
            ->latest('approved_at')
            ->limit(8)
            ->get()
            ->each(function (TaskClaim $claim) use (&$events): void {
                $snapshot = is_array($claim->task_snapshot) ? $claim->task_snapshot : [];
                $rewards = collect($snapshot['rewards'] ?? []);
                $parts = $rewards->map(function (array $reward): ?string {
                    return match ($reward['type'] ?? '') {
                        'points' => (int) ($reward['points'] ?? 0).' 积分',
                        'wallet_balance' => '¥'.number_format(((int) ($reward['balance_amount'] ?? 0)) / 100, 2).' 余额',
                        'coupon' => ($reward['quantity'] ?? 1) > 1 ? '优惠券 ×'.(int) $reward['quantity'] : '优惠券',
                        default => null,
                    };
                })->filter()->values();
                $rewardText = $parts->isEmpty() ? '任务已完成' : '赚到 '.$parts->take(2)->implode(' + ').($parts->count() > 2 ? ' 等'.$parts->count().'项' : '');
                $events[] = [
                    'id' => 'claim-'.$claim->public_id,
                    'type' => 'completed',
                    'actor_masked' => $this->maskActor($claim->user?->nickname, $claim->user?->phone),
                    'action_text' => '完成',
                    'task_title' => (string) ($snapshot['title'] ?? '校园任务'),
                    'reward_text' => $rewardText,
                    'occurred_at' => $claim->approved_at?->toIso8601String(),
                ];
            });

        $publishedTitles = Task::query()
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->latest('published_at')
            ->limit(8)
            ->get()
            ->mapWithKeys(function (Task $task): array {
                $version = TaskVersion::query()->where('task_id', $task->id)->where('version_no', $task->published_version_no)->first();
                $actor = trim((string) ($version?->content['publisher_display_name'] ?? ''));

                return [$task->id => [
                    'title' => (string) ($version?->content['title'] ?? '新任务'),
                    'actor' => $actor !== '' ? $actor : '校园任务官',
                ]];
            });

        Task::query()
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->latest('published_at')
            ->limit(8)
            ->get()
            ->each(function (Task $task) use (&$events, $publishedTitles): void {
                $events[] = [
                    'id' => 'publish-'.$task->public_id,
                    'type' => 'published',
                    'actor_masked' => $publishedTitles[$task->id]['actor'] ?? '校园任务官',
                    'action_text' => '发布',
                    'task_title' => $publishedTitles[$task->id]['title'] ?? '新任务',
                    'reward_text' => '快去看看',
                    'occurred_at' => $task->published_at?->toIso8601String(),
                ];
            });

        return collect($events)
            ->filter(fn (array $event): bool => ! empty($event['occurred_at']))
            ->sortByDesc(fn (array $event) => $event['occurred_at'])
            ->take(10)
            ->values()
            ->all();
    }

    private function maskActor(?string $nickname, ?string $phone): string
    {
        $nickname = trim((string) $nickname);
        if (is_string($phone) && preg_match('/^(\d{3})\d+(\d{4})$/', $phone, $matches)) {
            return $matches[1].'****'.$matches[2];
        }

        return $nickname !== '' ? $nickname : '某位同学';
    }

    /** @return array<int,array<string,mixed>> */
    private function withdrawalNotices(): array
    {
        return WalletWithdrawal::query()
            ->with('user')
            ->whereNotNull('completed_at')
            ->whereNotIn('status', ['rejected', 'failed', 'cancelled'])
            ->latest('completed_at')
            ->limit(10)
            ->get()
            ->map(function (WalletWithdrawal $withdrawal): array {
                $phone = $withdrawal->user?->phone;
                $nickname = trim((string) $withdrawal->user?->nickname);
                $masked = is_string($phone) && preg_match('/^(\d{3})\d+(\d{4})$/', $phone, $matches)
                    ? $matches[1].'****'.$matches[2]
                    : ($nickname !== '' ? mb_substr($nickname, 0, 1).'***' : '某位用户');

                return [
                    'id' => $withdrawal->public_id,
                    'user_masked' => $masked,
                    'withdrawal_amount' => $withdrawal->requested_amount_cents,
                    'completed_at' => $withdrawal->completed_at?->toIso8601String(),
                ];
            })
            ->all();
    }
}
