<?php

namespace App\Modules\Task\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskClaim;
use App\Modules\Task\Models\TaskMaterialSet;
use App\Modules\Task\Services\TaskClaimService;
use App\Modules\Task\Support\TaskClaimState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminTaskClaimController extends Controller
{
    private const CANCELLABLE_STATUSES = ['claimed', 'withdrawn', 'submitted', 'reviewing', 'rejected'];

    public function index(Request $request): JsonResponse
    {
        $query = $this->filtered($request);
        $page = max(1, (int) $request->query('page', 1));
        $pageSize = min(100, max(1, (int) $request->query('page_size', 50)));
        $total = (clone $query)->count();
        $claims = $query->forPage($page, $pageSize)->get();
        $materialSets = $this->materialSets($claims->pluck('id')->all());
        $items = $claims
            ->map(fn (TaskClaim $claim) => $this->present($claim, $materialSets->get($claim->id)))
            ->values();

        return ApiResponse::success([
            'items' => $items,
            'pagination' => ['page' => $page, 'page_size' => $pageSize, 'total' => $total, 'last_page' => (int) ceil($total / $pageSize)],
        ]);
    }

    /** 导出「账号 ↔ 素材组 ↔ 提交」对照表，便于后台核对发放素材与提交材料。 */
    public function export(Request $request): StreamedResponse
    {
        $claims = $this->filtered($request)->limit(5000)->get();
        $materialSets = $this->materialSets($claims->pluck('id')->all());
        // 文件名用 ASCII：非 ASCII 名在 Content-Disposition 的保底字段里会被裁成「-20261225-.csv」。
        $filename = 'task-material-claims-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($claims, $materialSets): void {
            $handle = fopen('php://output', 'wb');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['领取ID', '任务', '用户昵称', '用户UID', '平台账号', '领取状态', '素材组号', '素材槽位数', '领取时间', '完成截止', '提交次数', '最近提交时间', '提交状态', '审核状态']);
            foreach ($claims as $claim) {
                $set = $materialSets->get($claim->id);
                $submission = $claim->latestSubmission;
                fputcsv($handle, [
                    $claim->public_id,
                    $claim->task_snapshot['title'] ?? ($claim->task?->title ?? ''),
                    $claim->user?->nickname ?? '',
                    $claim->user?->public_id ?? '',
                    $claim->task_snapshot['selected_account']['handle'] ?? '',
                    TaskClaimState::executionLabel((string) $claim->execution_status),
                    $set === null ? '' : (string) $set->set_no,
                    $set === null ? '' : (string) ($set->assets_count ?? 0),
                    $claim->created_at?->toDateTimeString() ?? '',
                    $claim->completion_deadline_at?->toDateTimeString() ?? '',
                    (string) $claim->submission_count,
                    $submission?->submitted_at?->toDateTimeString() ?? '',
                    $submission?->status ?? '',
                    $claim->review_status === null ? '' : TaskClaimState::reviewLabel($claim->review_status),
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** 复用列表与导出的筛选条件，避免两处逻辑漂移。 */
    private function filtered(Request $request): Builder
    {
        $data = $request->validate([
            'task_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'status' => ['sometimes', 'in:claimed,withdrawn,submitted,reviewing,rejected,approved,cancelled,expired,appeal_rejected'],
            'keyword' => ['sometimes', 'nullable', 'string', 'max:100'],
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

        return $query;
    }

    /** @param array<int,int> $claimIds @return \Illuminate\Support\Collection<int,TaskMaterialSet> */
    private function materialSets(array $claimIds): Collection
    {
        if ($claimIds === []) {
            return collect();
        }

        return TaskMaterialSet::query()->whereIn('allocated_task_claim_id', $claimIds)->withCount('assets')->get()->keyBy('allocated_task_claim_id');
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
    private function present(TaskClaim $claim, ?TaskMaterialSet $materialSet = null): array
    {
        $submission = $claim->latestSubmission;

        return [
            'id' => $claim->public_id,
            'task_id' => $claim->task?->public_id,
            'task_title' => $claim->task_snapshot['title'] ?? null,
            'user' => $claim->user === null ? null : ['id' => $claim->user->public_id, 'nickname' => $claim->user->nickname],
            // 多账号任务一号一份，后台核对时要同时看到「哪个平台账号」和「哪组素材」。
            'selected_account' => $claim->task_snapshot['selected_account'] ?? null,
            'material_set' => $materialSet === null ? null : ['id' => $materialSet->id, 'set_no' => (int) $materialSet->set_no, 'slot_count' => (int) ($materialSet->assets_count ?? 0)],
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
