<?php

namespace App\Modules\Task\Services;

use App\Models\User;
use App\Modules\Identity\Models\UserIdentityVerification;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskClaim;
use App\Modules\Task\Models\TaskVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountBatchService
{
    public static function rules(): array
    {
        return [
            'batch_platform' => ['nullable', 'in:xiaohongshu,douyin,kuaishou,wechat_channels'],
            'batch_limit' => ['required_with:batch_platform', 'nullable', 'integer', 'min:1', 'max:100'],
            'batch_followers' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
        ];
    }

    public static function steps(array $data): array
    {
        $steps = $data['steps'] ?? [];
        if (empty($data['batch_platform'])) {
            return $steps;
        }
        foreach ($steps as $step) {
            if ($step['required'] && in_array($step['input_type'], ['image', 'text_image'], true)) {
                return $steps;
            }
        }
        if (count($steps) >= 20 || in_array('account_proof', array_column($steps, 'id'), true)) {
            throw ValidationException::withMessages(['steps' => ['请设置一个必填截图步骤。']]);
        }
        $steps[] = ['id' => 'account_proof', 'title' => '上传本账号作品截图', 'kind' => 'verification_image',
            'description' => '请确保截图中可辨认当前账号和作品。', 'input_type' => 'image', 'required' => true, 'min_files' => 1, 'max_files' => 3];

        return $steps;
    }

    public static function config(array $data): array
    {
        if (empty($data['batch_platform'])) {
            return [];
        }
        if (empty($data['material_batch_id']) || ($data['participation_mode'] ?? 'claim_and_submit') !== 'claim_and_submit') {
            throw ValidationException::withMessages(['batch_platform' => ['多账号任务必须绑定独立素材组，并采用人工交单。']]);
        }

        return ['platform' => $data['batch_platform'], 'limit' => (int) $data['batch_limit'], 'followers' => (int) ($data['batch_followers'] ?? 0)];
    }

    public function claim(User $user, Task $task, array $accounts, string $key, TaskClaimService $claims): array
    {
        return DB::transaction(function () use ($user, $task, $accounts, $key, $claims) {
            $task = Task::query()->withoutGlobalScope('campus_context')->lockForUpdate()->findOrFail($task->id);
            $hash = hash('sha256', "batch:{$task->id}:{$user->id}:".$key);
            $existing = DB::table('task_claim_batches')->where('request_hash', $hash)->first();
            if ($existing) {
                abort_unless(json_decode($existing->accounts, true) === $accounts, 409, '本次请求的账号已变化，请重新确认。');

                return $this->present($user, $existing->public_id);
            }
            $version = TaskVersion::query()->where('task_id', $task->id)->where('version_no', $task->published_version_no)->firstOrFail();
            $rule = $version->content['account_batch'] ?? [];
            // latestOfMany 的聚合子查询不能在 PostgreSQL 上直接使用 FOR UPDATE。
            $identity = UserIdentityVerification::query()
                ->where('user_id', $user->id)->latest('id')->lockForUpdate()->first();
            abort_unless(! empty($rule['platform']) && $identity?->status === 'verified', 422, '请确认已实名且任务允许批量领取。');
            $rows = DB::table('task_platform_accounts')->where('user_id', $user->id)
                ->whereIn('public_id', $accounts)->where('status', 'approved')
                ->where('platform', $rule['platform'])->where('followers', '>=', $rule['followers'])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('public_id');
            abort_unless($rows->count() === count($accounts) && count($accounts) <= $rule['limit'], 422, '账号重复、未审核或不符合领取要求。');
            $remaining = app(TaskMaterialBatchService::class)->availableCount($version);
            abort_if($remaining === null || $remaining < count($accounts), 422, '独立素材组不足，请减少领取份数。');
            $ref = (string) Str::ulid();
            DB::table('task_claim_batches')->insert([
                'public_id' => $ref, 'task_id' => $task->id, 'user_id' => $user->id,
                'request_hash' => $hash, 'accounts' => json_encode($accounts), 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (array_values($accounts) as $index => $id) {
                $row = $rows[$id];
                $claims->claim($user, $task, $ref.'-'.$id, 'user', $row, $ref, $index + 1);
            }

            return $this->present($user, $ref);
        });
    }

    public function progress(int $taskId, ?string $batch = null, ?string $before = null): array
    {
        $query = DB::table('task_claim_batches')->where('task_id', $taskId);
        if ($batch !== null) {
            $query->where('public_id', $batch);
        }
        if ($before !== null) {
            $cursor = (clone $query)->where('public_id', $before)->value('id');
            abort_if($cursor === null, 404);
            $query->where('id', '<', $cursor);
        }
        $page = $query->orderByDesc('id')->limit(6)->get(['public_id', 'created_at']);
        $refs = $page->take(5);
        $rows = TaskClaim::query()->where('task_id', $taskId)->whereIn('batch_ref', $refs->pluck('public_id'))
            ->orderBy('id')->get();
        $materials = DB::table('task_material_allocations')->whereIn('task_claim_id', $rows->modelKeys())
            ->pluck('status', 'task_claim_id');
        $groups = $rows->groupBy('batch_ref');

        return [
            'next' => $page->count() > 5 ? $refs->last()->public_id : null,
            'items' => $refs->map(function ($ref) use ($groups, $materials) {
                $orders = $groups->get($ref->public_id, collect())->map(function ($row) use ($materials) {
                    $account = $row->task_snapshot['selected_account'];
                    $status = match ($row->status) {
                        'claimed' => '待交单', 'submitted' => '待审核', 'reviewing' => '审核中',
                        'approved' => '已通过', 'rejected' => '已驳回', 'withdrawn' => '已撤回',
                        'appealed' => '申诉中', 'appeal_rejected' => '申诉未通过',
                        'cancelled' => '已取消', 'expired' => '已超时', default => '待核对',
                    };
                    $material = match ($materials->get($row->id)) {
                        'released' => '素材已回收', 'void' => '素材已作废', 'allocated' => '素材已分配',
                        default => '素材待核对',
                    };
                    $reward = $row->slot_status === 'released' ? '名额已释放' : match ($row->reward_status) {
                        'delivered' => '奖励已发放', 'delivery_failed' => '发放失败', 'partially_delivered' => '部分发放',
                        default => $row->status === 'approved' ? '待发放' : '待结算',
                    };

                    return ['id' => $row->public_id, 'handle' => $account['handle'], 'nickname' => $account['nickname'],
                        'status' => $status, 'submissions' => $row->submission_count, 'material' => $material, 'reward' => $reward];
                });

                return ['id' => $ref->public_id, 'created_at' => CarbonImmutable::parse($ref->created_at)->toIso8601String(),
                    'orders' => $orders->values()];
            })->values(),
        ];
    }

    public function present(User $user, string $ref): array
    {
        $items = TaskClaim::query()->where('user_id', $user->id)->where('batch_ref', $ref)->orderBy('id')->get();
        abort_if($items->isEmpty(), 404);
        $claims = app(TaskClaimService::class);

        return ['id' => $ref, 'items' => $items->map(fn ($row) => [
            'can_submit' => in_array($row->status, ['claimed', 'withdrawn', 'rejected'], true) && $claims->hasSubmissionWindow($row),
            'id' => $row->public_id, 'account' => $row->task_snapshot['selected_account'],
            'status' => $row->status, 'reward_status' => $row->reward_status,
            'title' => $row->task_snapshot['title'], 'deadline' => $row->completion_deadline_at,
        ])];
    }
}
