<?php

namespace App\Modules\Task\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskClaim;
use App\Modules\Task\Services\TaskClaimService;
use App\Modules\Task\Support\TaskClaimState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminTaskClaimController extends Controller
{
    private const CANCELLABLE_STATUSES = ['claimed', 'withdrawn', 'submitted', 'reviewing', 'rejected'];

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'task_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'status' => ['sometimes', 'in:claimed,withdrawn,submitted,reviewing,rejected,approved,cancelled,expired,appeal_rejected'],
            'keyword' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'page_size' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $query = TaskClaim::query()->with(['task', 'user', 'latestSubmission'])->latest('id');
        $campusId = $request->attributes->get('campus_context_strict') === true ? $request->attributes->get('campus_database_id') : null;
        if (is_int($campusId)) {
            $query->whereHas('task', fn ($task) => $task->where('campus_id', $campusId));
        }
        if (! empty($data['task_id'])) {
            $task = Task::query()->where('public_id', $data['task_id'])->firstOrFail();
            $query->where('task_id', $task->id);
        }
        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }
        if (! empty($data['keyword'])) {
            $keyword = trim((string) $data['keyword']);
            $query->whereHas('user', fn ($user) => $user->where('nickname', 'like', '%'.$keyword.'%')->orWhere('public_id', $keyword));
        }
        $page = (int) ($data['page'] ?? 1);
        $pageSize = (int) ($data['page_size'] ?? 50);
        $total = (clone $query)->count();
        $items = $query->forPage($page, $pageSize)->get()->map(fn (TaskClaim $claim) => $this->present($claim))->values();

        return ApiResponse::success([
            'items' => $items,
            'pagination' => ['page' => $page, 'page_size' => $pageSize, 'total' => $total, 'last_page' => (int) ceil($total / $pageSize)],
        ]);
    }

    public function cancel(Request $request, TaskClaim $taskClaim, TaskClaimService $claims, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:2', 'max:500']]);
        $this->ensureCampusAccess($request, $taskClaim);
        /** @var AdminUser $admin */ $admin = $request->user();
        $before = $this->present($taskClaim);
        $cancelled = $claims->cancelByAdmin($admin, $taskClaim, $data['reason'], $this->key($request));
        $after = $this->present($cancelled);
        $audit->record($admin, 'task_claim.admin_cancel', 'task_claim', $taskClaim->public_id, $before, $after, $data['reason']);

        return ApiResponse::success($after);
    }

    /** @return array<string,mixed> */
    private function present(TaskClaim $claim): array
    {
        $submission = $claim->latestSubmission;

        return [
            'id' => $claim->public_id,
            'task_id' => $claim->task?->public_id,
            'task_title' => $claim->task_snapshot['title'] ?? null,
            'user' => $claim->user === null ? null : ['id' => $claim->user->public_id, 'nickname' => $claim->user->nickname],
            'status' => $claim->status,
            'execution_status' => $claim->execution_status,
            'execution_status_label' => TaskClaimState::executionLabel((string) $claim->execution_status),
            'review_status' => $claim->review_status,
            'review_status_label' => TaskClaimState::reviewLabel($claim->review_status),
            'slot_status' => $claim->slot_status,
            'submission_count' => (int) $claim->submission_count,
            'cancel_count' => (int) $claim->cancel_count,
            'reward_status' => $claim->reward_status,
            'progress' => ['current' => (int) $claim->progress_current, 'target' => max(1, (int) $claim->progress_target)],
            'latest_submission' => $submission === null ? null : [
                'id' => $submission->public_id,
                'submission_no' => $submission->submission_no,
                'status' => $submission->status,
                'submitted_at' => $submission->submitted_at?->toIso8601String(),
            ],
            'completion_deadline_at' => $claim->completion_deadline_at?->toIso8601String(),
            'created_at' => $claim->created_at?->toIso8601String(),
            'cancellable' => in_array($claim->status, self::CANCELLABLE_STATUSES, true),
        ];
    }

    private function ensureCampusAccess(Request $request, TaskClaim $claim): void
    {
        $campusId = $request->attributes->get('campus_context_strict') === true ? $request->attributes->get('campus_database_id') : null;
        if (! is_int($campusId)) {
            return;
        }
        $claim->loadMissing('task');
        abort_unless($claim->task?->campus_id === $campusId, 404);
    }

    private function key(Request $request): string
    {
        $key = (string) $request->header('Idempotency-Key');
        abort_unless(strlen($key) >= 12 && strlen($key) <= 128, 422, 'Idempotency-Key is required.');

        return $key;
    }
}
