<?php

namespace App\Modules\Task\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskClaim;
use App\Modules\Task\Services\DispatchAudience;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DispatchController
{
    public function preview(Request $request)
    {
        $data = $request->validate([
            'method' => ['required', 'in:groups,save,group,filter,random,smart'],
            'name' => ['required_if:method,group,save', 'string', 'max:60'],
            'ids' => ['required_if:method,save', 'array', 'min:1', 'max:200'],
            'ids.*' => ['ulid', 'distinct:ignore_case'],
            'school' => ['nullable', 'string', 'max:128'],
            'type' => ['nullable', 'string', 'max:64'],
            'level' => ['nullable', 'string', 'max:64'],
            'followers' => ['nullable', 'integer', 'min:0'],
            'talent_only' => ['boolean'],
            'limit' => ['integer', 'min:1', 'max:200'],
        ]);
        $method = $data['method'];
        $groups = DB::table('task_dispatch_groups')->where('admin_id', $request->user()->id);
        if ($method === 'groups') {
            return ApiResponse::success(['names' => $groups->orderBy('name')->pluck('name')]);
        }
        $query = DispatchAudience::candidates($data);
        if ($method === 'save') {
            $ids = array_map('strtoupper', array_values($data['ids']));
            if ($query->whereIn('users.public_id', $ids)->count() !== count($ids)) {
                throw ValidationException::withMessages(['ids' => ['存在不可用或超出权限范围的 UID。']]);
            }
            $saved = DB::table('task_dispatch_groups')->insertOrIgnore(['admin_id' => $request->user()->id, 'name' => $data['name'], 'uids' => json_encode($ids)]);
            if (! $saved) {
                throw ValidationException::withMessages(['name' => ['分组已存在，请换一个名称。']]);
            }

            return ApiResponse::success(['ids' => $ids]);
        }
        if ($method === 'group') {
            $query->whereIn('users.public_id', json_decode($groups->where('name', $data['name'])->value('uids') ?? '[]', true));
        } elseif ($method === 'random') {
            $query->inRandomOrder();
        } elseif ($method === 'smart') {
            // Smoothed rates reduce the impact of very small samples.
            $stats = TaskClaim::query()->select('user_id')->selectRaw("COUNT(*) AS attempts, SUM(CASE WHEN submission_count > 0 THEN 1 ELSE 0 END) AS submitted, SUM(CASE WHEN approved_at IS NOT NULL THEN 1 ELSE 0 END) AS passed, SUM(CASE WHEN cancelled_at IS NOT NULL OR status='expired' THEN 1 ELSE 0 END) AS missed")->groupBy('user_id');
            $query->leftJoinSub($stats, 'performance', 'performance.user_id', '=', 'users.id')
                ->orderByRaw('COALESCE((submitted+1.0)/(attempts+2)+(passed+1.0)/(submitted+2)+(attempts-missed+1.0)/(attempts+2),1.5) DESC');
        }
        $ids = $query->orderBy('users.id')->limit($method === 'group' ? 200 : ($data['limit'] ?? 200))->pluck('users.public_id');

        return ApiResponse::success(['ids' => $ids]);
    }

    public function replace(Request $request, Task $task)
    {
        $data = $request->validate(['from' => ['required', 'ulid'], 'to' => ['required', 'ulid']]);
        DB::transaction(function () use ($request, $task, $data) {
            $model = Task::query()->whereKey($task->id)->where('status', 'published')->lockForUpdate()->firstOrFail();
            $content = $model->versions()->where('version_no', $model->published_version_no)->firstOrFail()->content;
            abort_unless(($content['dispatch_accept'] ?? null) === 'confirm', 404);
            $old = DB::table('users')->where('public_id', $data['from'])->value('id');
            $new = DispatchAudience::candidates($content)->where('users.public_id', strtoupper($data['to']))->firstOrFail();
            $rows = DB::table('task_invitation_declines')->where('task_id', $task->id);
            if (! $old || in_array($new->public_id, $content['assignee_ids'], true) || (clone $rows)->where('replacement_id', $new->id)->exists()
                || TaskClaim::query()->where('task_id', $task->id)->where('user_id', $new->id)->exists()
                || ! $rows->where('user_id', $old)->whereNull('replacement_id')->update(['replacement_id' => $new->id, 'replaced_by' => $request->user()->id, 'replaced_at' => now()])) {
                throw ValidationException::withMessages(['to' => ['该邀请已处理，或目标用户已在名单中。']]);
            }
        });

        return ApiResponse::success(['replaced' => true]);
    }

    public function decline(Request $request, string $task)
    {
        $user = $request->user();
        DB::transaction(function () use ($user, $task) {
            $model = Task::query()->where('public_id', $task)->where('status', 'published')->lockForUpdate()->firstOrFail();
            $content = $model->versions()->where('version_no', $model->published_version_no)->firstOrFail()->content;
            abort_unless(($content['dispatch_accept'] ?? null) === 'confirm' && in_array($user->public_id, DispatchAudience::summary($model, $content)['assignee_ids'] ?? [], true), 404);
            if (TaskClaim::query()->where('task_id', $model->id)->where('user_id', $user->id)->exists()) {
                throw ValidationException::withMessages(['task' => ['已接单，不能再拒绝邀请。']]);
            }
            DB::table('task_invitation_declines')->insertOrIgnore(['task_id' => $model->id, 'user_id' => $user->id, 'declined_at' => now()]);
        });

        return ApiResponse::success(['declined' => true]);
    }
}
