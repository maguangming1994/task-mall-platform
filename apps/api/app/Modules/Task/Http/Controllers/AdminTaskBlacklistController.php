<?php

namespace App\Modules\Task\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Task\Models\TaskUserBlacklist;
use App\Modules\Task\Services\TaskBlacklistService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminTaskBlacklistController extends Controller
{
    public function index(Request $request, TaskBlacklistService $blacklists): JsonResponse
    {
        $data = $request->validate(['status' => ['sometimes', 'in:active,revoked,all']]);

        return ApiResponse::success($blacklists->list($data['status'] ?? 'active', $this->campusId($request)));
    }

    public function users(Request $request, TaskBlacklistService $blacklists): JsonResponse
    {
        $data = $request->validate(['keyword' => ['sometimes', 'nullable', 'string', 'max:100']]);

        return ApiResponse::success(['items' => $blacklists->userCandidates(
            trim((string) ($data['keyword'] ?? '')),
            $this->campusId($request),
        )]);
    }

    public function store(Request $request, TaskBlacklistService $blacklists, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'string', 'size:26', 'exists:users,public_id'],
            'reason' => ['required', 'string', 'min:2', 'max:500'],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after:now'],
        ]);
        /** @var AdminUser $admin */ $admin = $request->user();
        $user = User::query()->where('public_id', $data['user_id'])->firstOrFail();
        $campusId = $this->campusId($request);
        if ($campusId !== null && (int) $user->campus_id !== $campusId) {
            return ApiResponse::error('CAMPUS_SCOPE_DENIED', '当前账号无权限制其他校区的用户。', 403);
        }
        $entry = $blacklists->add($admin, $user, $data['reason'], empty($data['ends_at']) ? null : CarbonImmutable::parse($data['ends_at']));
        $presented = $blacklists->present($entry);
        $audit->record($admin, 'task_blacklist.add', 'task_user_blacklist', $entry->public_id, null, $presented, $data['reason']);

        return ApiResponse::success($presented, 201);
    }

    public function revoke(Request $request, TaskUserBlacklist $taskBlacklist, TaskBlacklistService $blacklists, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:2', 'max:500']]);
        /** @var AdminUser $admin */ $admin = $request->user();
        $campusId = $this->campusId($request);
        if ($campusId !== null && (int) ($taskBlacklist->user?->campus_id) !== $campusId) {
            return ApiResponse::error('CAMPUS_SCOPE_DENIED', '当前账号无权操作其他校区的黑名单。', 403);
        }
        $before = $blacklists->present($taskBlacklist);
        $entry = $blacklists->revoke($admin, $taskBlacklist, $data['reason']);
        $after = $blacklists->present($entry);
        $audit->record($admin, 'task_blacklist.revoke', 'task_user_blacklist', $entry->public_id, $before, $after, $data['reason']);

        return ApiResponse::success($after);
    }

    private function campusId(Request $request): ?int
    {
        $campusId = $request->attributes->get('campus_database_id');

        return is_int($campusId) ? $campusId : null;
    }
}
