<?php

namespace App\Modules\Task\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Models\User;
use App\Modules\Task\Models\TaskClaim;
use App\Modules\Task\Services\AccountBatchService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PlatformAccountController
{
    public function mine(Request $request)
    {
        $user = $request->user();
        $rows = DB::table('task_platform_accounts')->where('user_id', $user->id)->orderBy('id')->get();
        $used = TaskClaim::query()->where('user_id', $user->id)
            ->whereHas('task', fn ($q) => $q->where('public_id', $request->query('task')))
            ->where('cycle_key', $request->query('cycle'))->pluck('task_account_id');

        return ApiResponse::success(['items' => $rows->map(fn ($r) => $this->show($r) + ['used' => $used->contains($r->id)]), 'taken' => $used->count()]);
    }

    private function show(object $r): array
    {
        return ['id' => $r->public_id, 'platform' => $r->platform, 'handle' => $r->handle,
            'nickname' => $r->nickname, 'homepage' => $r->homepage, 'followers' => $r->followers,
            'status' => $r->status, 'note' => $r->note, 'challenge' => substr($r->public_id, -8)];
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($user->identityVerification?->status === 'verified', 422, '请先完成实名认证。');
        $data = $request->validate([
            'platform' => ['required', 'in:xiaohongshu,douyin,kuaishou,wechat_channels'],
            'handle' => ['required', 'regex:/^[a-zA-Z0-9_.-]{2,64}$/'],
            'nickname' => ['required', 'string', 'max:80'],
            'homepage' => ['required', 'url:https', 'max:500'],
            'followers' => ['required', 'integer', 'min:0', 'max:1000000000'],
        ]);
        $data['handle'] = strtolower($data['handle']);
        $id = (string) Str::ulid();
        if ($request->filled('revision')) {
            $revision = $request->validate(['revision' => ['required', 'ulid']])['revision'];
            // 新申请使用新的核验码，旧审核窗口不能处理重新提交的资料。
            $updated = DB::table('task_platform_accounts')
                ->where('public_id', $revision)->where('user_id', $user->id)->where('status', 'rejected')
                ->where('platform', $data['platform'])->where('handle', $data['handle'])
                ->update($data + ['public_id' => $id, 'status' => 'pending', 'note' => null,
                    'reviewer_id' => null, 'updated_at' => now()]);
            abort_unless($updated, 409, '申请状态已变化，请刷新后核对。');

            return ApiResponse::success(['id' => $id], 201);
        }
        $ok = DB::table('task_platform_accounts')->insertOrIgnore($data + [
            'user_id' => $user->id, 'public_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        abort_unless($ok, 422, '该平台账号已登记，请核对账号或联系管理员。');

        return ApiResponse::success(['id' => $id], 201);
    }

    private function scoped()
    {
        return DB::table('task_platform_accounts')->whereIn('user_id', User::query()->select('id'));
    }

    public function pending()
    {
        $items = $this->scoped()->where('status', 'pending')->orderBy('id')->limit(100)->get();

        return ApiResponse::success(['items' => $items->map(fn ($r) => $this->show($r))]);
    }

    public function review(Request $request, string $account)
    {
        $input = $request->validate(['status' => ['required', 'in:approved,rejected'], 'note' => ['required', 'string', 'max:300']]);
        $updated = $this->scoped()->where('public_id', $account)->where('status', 'pending')
            ->update($input + ['reviewer_id' => $request->user()->id, 'updated_at' => now()]);
        abort_unless($updated, 409, '账号状态已变更或不在当前权限范围。');

        return ApiResponse::success(['id' => $account]);
    }

    public function batch(Request $request, string $batch, AccountBatchService $service)
    {
        return ApiResponse::success($service->present($request->user(), $batch));
    }
}
