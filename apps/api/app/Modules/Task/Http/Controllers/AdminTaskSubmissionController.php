<?php

namespace App\Modules\Task\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Talent\Models\TalentTaskCategory;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskClaim;
use App\Modules\Task\Models\TaskReviewReason;
use App\Modules\Task\Models\TaskRewardDelivery;
use App\Modules\Task\Models\TaskRiskCase;
use App\Modules\Task\Models\TaskSubmission;
use App\Modules\Task\Models\TaskVersion;
use App\Modules\Task\Services\AccountBatchService;
use App\Modules\Task\Services\TaskClaimService;
use App\Modules\Task\Services\TaskMaterialBatchService;
use App\Modules\Task\Services\TaskRewardDeliveryService;
use App\Modules\Task\Services\TaskSubmissionService;
use App\Modules\Task\Support\TaskClaimState;
use App\Modules\Upload\Models\UploadedFile;
use App\Modules\Upload\Services\ControlledUploadDiskResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use League\Flysystem\UnableToReadFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminTaskSubmissionController extends Controller
{
    public function rewardMonitor(Request $request, TaskRewardDeliveryService $service): JsonResponse
    {
        $data = $request->validate([
            'queue' => ['required', 'in:missing,due,pending,failed,delivered'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ]);
        $queue = $data['queue'];
        $query = match ($queue) {
            'missing' => $service->missingClaims(),
            'due' => $service->dueDeliveries(),
            default => TaskRewardDelivery::query()->where('status', $queue),
        };
        if ($queue !== 'missing') {
            $query->with(['claim' => fn ($claim) => $claim->withExists('frozenRiskCases')]);
        }
        $page = $query->orderBy('id', in_array($queue, ['missing', 'due']) ? 'asc' : 'desc')->paginate(20);
        $items = $page->getCollection()->map(function ($row) {
            $claim = $row instanceof TaskClaim ? $row : $row->claim;
            $item = [
                'claim_id' => $claim?->public_id,
                'task_title' => $claim?->task_snapshot['title'] ?? null,
                'created_at' => $row->created_at?->toIso8601String(),
            ];
            if ($row instanceof TaskClaim) {
                return $item + ['status' => 'missing'];
            }

            $blocked = match (true) {
                $row->status !== 'failed' => null,
                $claim?->status !== 'approved' => '领取记录未通过审核',
                $claim->frozen_risk_cases_exists => '奖励已冻结',
                default => null,
            };

            return $item + [
                'id' => $row->public_id,
                'asset_type' => $row->asset_type,
                'amount' => $row->amount,
                'can_retry' => $row->status === 'failed' && $blocked === null,
                'retry_blocked_reason' => $blocked,
                'status' => $row->status,
                'attempt_count' => $row->attempt_count,
                'last_error_code' => $row->last_error_code,
                'next_retry_at' => $row->next_retry_at?->toIso8601String(),
                'delivered_at' => $row->delivered_at?->toIso8601String(),
            ];
        });

        return ApiResponse::success(['items' => $items, 'total' => $page->total()]);
    }

    public function rewardDeliveries(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', 'in:pending,failed,delivered'],
        ]);
        $query = TaskRewardDelivery::query()->with('claim.user')->latest('id');
        if (isset($data['status'])) {
            $query->where('status', $data['status']);
        }
        $items = $query->get()->map(fn (TaskRewardDelivery $delivery) => [
            'id' => $delivery->public_id,
            'claim_id' => $delivery->claim?->public_id,
            'user_id' => $delivery->claim?->user?->public_id,
            'task_title' => $delivery->claim?->task_snapshot['title'] ?? null,
            'asset_type' => $delivery->asset_type,
            'amount' => $delivery->amount,
            'reward_snapshot' => $delivery->reward_snapshot ?? [],
            'status' => $delivery->status,
            'attempt_count' => $delivery->attempt_count,
            'last_error_code' => $delivery->last_error_code,
            'last_error_message' => $delivery->last_error_message,
            'last_attempted_at' => $delivery->last_attempted_at?->toIso8601String(),
            'next_retry_at' => $delivery->next_retry_at?->toIso8601String(),
            'delivered_at' => $delivery->delivered_at?->toIso8601String(),
        ]);

        return ApiResponse::success([
            'items' => $items,
            'pagination' => ['page' => 1, 'page_size' => $items->count(), 'total' => $items->count()],
        ]);
    }

    private function auditSubmissions(Request $request): Builder
    {
        $request->validate(['talent_only' => ['sometimes', 'boolean']]);
        if ($request->boolean('talent_only')) {
            return TaskSubmission::query()->whereHas('claim', fn ($claim) => $claim->where('task_snapshot->talent_only', true));
        }

        return TaskSubmission::query()->whereHas('claim', fn ($claim) => $claim
            ->where(fn ($q) => $q->where('task_snapshot->talent_only', false)->orWhereNull('task_snapshot->talent_only')));
    }

    public function auditQueue(Request $request): JsonResponse
    {
        $input = $request->validate([
            'queue' => ['required', 'in:pending,late,revision,frozen,history'],
            'keyword' => ['nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ]);
        $base = $this->auditSubmissions($request);
        $term = trim($input['keyword'] ?? '');
        if ($term !== '') {
            $like = '%'.$term.'%';
            $base->where(fn ($q) => $q->whereLike('public_id', $like)
                ->orWhereHas('claim', fn ($claim) => $claim->where(fn ($c) => $c
                    ->whereLike('public_id', $like)->orWhereLike('task_snapshot->title', $like)
                    ->orWhereHas('user', fn ($user) => $user->whereLike('public_id', $like)))));
        }
        $open = ['submitted', 'reviewing'];
        $pending = (clone $base)->whereIn('status', $open);
        $queues = [
            'pending' => $pending,
            'late' => (clone $pending)->where('review_due_at', '<=', now()),
            'revision' => (clone $pending)->whereNotNull('supersedes_submission_id'),
            'frozen' => (clone $pending)->whereHas('claim.frozenRiskCases'),
            'history' => (clone $base)->whereNotIn('status', $open),
        ];
        $counts = array_map(fn ($query) => $query->count(), $queues);
        $query = $queues[$input['queue']]->with(['claim.user', 'reviewer', 'supersededSubmission'])
            ->withExists(['claim as blocking_case' => fn ($claim) => $claim->whereHas('frozenRiskCases')]);
        if ($input['queue'] !== 'history') {
            $query->orderByRaw('case when review_due_at is null then 1 else 0 end')->orderBy('review_due_at');
        }
        $items = $query->latest('id')->forPage($input['page'] ?? 1, 10)->get()->map(fn ($row) => [
            'id' => $row->public_id,
            'user_id' => $row->claim?->user?->public_id,
            'task_title' => $row->claim?->task_snapshot['title'] ?? null,
            'submission_no' => $row->submission_no,
            'status' => $row->status,
            'submitted_at' => $row->submitted_at?->toIso8601String(),
            'review_due_at' => $row->review_due_at?->toIso8601String(),
            'review_lock_expires_at' => $row->review_lock_expires_at?->toIso8601String(),
            'reviewer' => $row->reviewer ? ['id' => $row->reviewer->public_id] : null,
            'blocking_case' => (bool) $row->blocking_case,
            'supersedes_submission_id' => $row->supersededSubmission?->public_id,
        ]);

        return ApiResponse::success(compact('items', 'counts'));
    }

    public function auditDetail(Request $request, string $submissionId, TaskSubmissionService $submissions, TaskClaimService $claims): JsonResponse
    {
        $row = $this->auditSubmissions($request)->where('public_id', $submissionId)->firstOrFail();
        $row->setAttribute('blocking_case', $row->claim->frozenRiskCases()->value('public_id'));
        $previous = $row->supersededSubmission;
        $claim = $row->claim;
        $latest = $claim->submissions()->latest('submission_no')->first();
        $appeal = $claim->appeals()->where('task_submission_id', $row->id)->latest('id')->first();

        return ApiResponse::success([
            'context' => [
                'supplier_review' => DB::table('supplier_task_projects')->where('task_version_id', $claim->task_version_id)
                    ->where('review_mode', 'double')->where('status', 'linked')->exists()
                    ? json_decode(DB::table('supplier_task_events')->where('submission_id', $row->id)->value('payload') ?? '{"decision":"pending"}', true) : null,
                'batch' => $claim->batch_ref ? app(AccountBatchService::class)
                    ->progress($claim->task_id, $claim->batch_ref)['items']->first() : null,
                'is_latest' => $latest?->id === $row->id,
                'completion_deadline_at' => $claim->completion_deadline_at?->toIso8601String(),
                'submissions_left' => max(0, (int) ($claim->task_snapshot['submission_limit'] ?? 3) - $claim->submission_count),
                'appeals_left' => max(0, (int) ($claim->task_snapshot['appeal_limit'] ?? 1) - $claim->appeal_count),
                'revision_window' => $claims->hasSubmissionWindow($claim),
                'workflow' => $claims->claimWorkflow($claim, $latest),
                'appeal' => $appeal ? [
                    'status' => $appeal->status,
                    'result_reason' => $appeal->result_reason,
                    'reviewed_at' => $appeal->reviewed_at?->toIso8601String(),
                ] : null,
            ],
            'current' => $this->presentForAdmin($row, $submissions),
            'previous' => $previous && $previous->task_claim_id === $row->task_claim_id
                ? $this->presentForAdmin($previous, $submissions) : null,
        ]);
    }

    public function index(Request $request, TaskSubmissionService $submissions): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', 'in:submitted,reviewing,approved,rejected,withdrawn,cancelled'],
            'execution_status' => ['sometimes', 'in:reserved,in_progress,ready_to_submit,under_review,revision_required,under_appeal,completed,abandoned,expired,terminated'],
            'review_status' => ['sometimes', 'in:unassigned,queued,reviewing,needs_revision,approved,rejected,voided'],
            'overdue' => ['sometimes', 'boolean'],
            'talent_only' => ['sometimes', 'boolean'],
        ]);
        $query = TaskSubmission::query()->with(['claim', 'reviewer'])
            ->addSelect(['supplier_stage' => DB::table('supplier_task_projects as p')
                ->join('task_claims as c', 'c.task_version_id', '=', 'p.task_version_id')
                ->whereColumn('c.id', 'task_submissions.task_claim_id')
                ->where('p.status', 'linked')->where('p.review_mode', 'double')
                ->selectRaw("COALESCE((SELECT e.action FROM supplier_task_events e WHERE e.project_id = p.id AND e.submission_id = task_submissions.id LIMIT 1), 'pending')")])
            ->addSelect(['blocking_case' => TaskRiskCase::query()->select('public_id')
                ->whereColumn('task_claim_id', 'task_submissions.task_claim_id')
                ->where('reward_frozen', true)
                ->latest('id')->limit(1)])
            ->latest('id');
        if (isset($data['status'])) {
            $query->where('status', $data['status']);
        }
        if (isset($data['execution_status'])) {
            $query->whereHas('claim', fn ($claim) => $claim->where('execution_status', $data['execution_status']));
        }
        if (isset($data['review_status'])) {
            $query->whereHas('claim', fn ($claim) => $claim->where('review_status', $data['review_status']));
        }
        if ($data['overdue'] ?? false) {
            $query->whereIn('status', ['submitted', 'reviewing'])->where('review_due_at', '<=', now());
        }
        // 达人任务审核页据此只展示达人专属任务（任务内容 talent_only=true）的提交记录
        if (array_key_exists('talent_only', $data)) {
            $query->whereHas('claim', function ($claim) use ($data) {
                if ($data['talent_only']) {
                    $claim->where('task_snapshot->talent_only', true);
                } else {
                    $claim->where(fn ($scope) => $scope->where('task_snapshot->talent_only', false)
                        ->orWhereNull('task_snapshot->talent_only'));
                }
            });
        }
        $items = $query->get()->map(fn (TaskSubmission $submission): array => $this->presentForAdmin($submission, $submissions));

        return ApiResponse::success(['items' => $items, 'pagination' => ['page' => 1, 'page_size' => $items->count(), 'total' => $items->count()]]);
    }

    /**
     * 后台审核相关接口的统一返回结构：在基础 present 之上补全任务快照上下文，
     * 确保 start-review / review / release / transfer 等单条响应与列表项字段一致
     * （前端审核弹窗依赖 task_steps、task_title 等字段，缺失会抛 TypeError）。
     *
     * @return array<string, mixed>
     */
    private function presentForAdmin(TaskSubmission $submission, TaskSubmissionService $submissions): array
    {
        // 单条动作接口（start-review / review / release / transfer）返回的是 fresh() 模型，
        // 未预加载 claim；这里显式加载以保证 task_snapshot / user_id 等上下文字段可用
        // （列表接口已在查询时 with(['claim']) 预加载，loadMissing 对其是 no-op）。
        $submission->loadMissing('claim.user');

        $snapshot = $submission->claim?->task_snapshot ?? [];
        $categoryCode = $snapshot['talent_category_code'] ?? null;

        return [
            ...$submissions->present($submission),
            'selected_account' => $snapshot['selected_account'] ?? null,
            'batch_ref' => $submission->claim?->batch_ref,
            'batch_position' => $submission->claim?->batchPosition(),
            'user_id' => $submission->claim?->user?->public_id,
            'task_type' => $snapshot['task_type'] ?? 'one_time',
            'task_title' => $snapshot['title'] ?? null,
            'blocking_case' => $submission->blocking_case,
            'supplier_stage' => $submission->supplier_stage,
            'task_steps' => $snapshot['steps'] ?? [],
            'talent_only' => (bool) ($snapshot['talent_only'] ?? false),
            'talent_category_code' => $categoryCode,
            'talent_category_name' => $categoryCode === null ? null : $this->talentCategoryName($categoryCode),
            'min_level_code' => $snapshot['min_level_code'] ?? null,
            'overdue' => $submission->review_due_at?->isPast() && in_array($submission->status, ['submitted', 'reviewing'], true),
        ];
    }

    private function ensureExportScope(Request $request, Task $task): void
    {
        $campusId = $request->attributes->get('campus_database_id');
        if (is_int($campusId)) {
            abort_unless((int) $task->campus_id === $campusId, 404);
        }
    }

    public function exportOptions(Request $request, Task $task): JsonResponse
    {
        $this->ensureExportScope($request, $task);
        $system = $this->orderSystemFields($task);

        return ApiResponse::success([
            'system_fields' => collect($system)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label])->values()->all(),
            'submission_fields' => $this->submissionExportFields($task),
            'default_fields' => array_keys($system),
            'file_ttl_days' => 7,
        ]);
    }

    public function exportOrders(Request $request, Task $task, AuditLogger $audit): StreamedResponse
    {
        $this->ensureExportScope($request, $task);
        $data = $request->validate([
            'fields' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'file_ttl_days' => ['sometimes', 'integer', 'min:1', 'max:30'],
        ]);
        /** @var AdminUser $admin */ $admin = $request->user();
        $system = $this->orderSystemFields($task);
        $labels = $system;
        foreach ($this->submissionExportFields($task) as $field) {
            $labels[$field['key']] = $field['label'];
        }
        $requested = trim((string) ($data['fields'] ?? ''));
        $selected = $requested === ''
            ? array_keys($system)
            : array_values(array_unique(array_filter(array_map('trim', explode(',', $requested)))));
        if ($selected === []) {
            $selected = array_keys($system);
        }
        $invalid = array_values(array_diff($selected, array_keys($labels)));
        if ($invalid !== []) {
            throw ValidationException::withMessages(['fields' => ['不支持的导出字段：'.implode('、', $invalid)]]);
        }
        $fileTtlDays = (int) ($data['file_ttl_days'] ?? 7);
        $query = TaskClaim::query()
            ->where('task_id', $task->id)
            ->whereHas('submissions')
            ->with(['user', 'latestSubmission.reviewer'])
            ->orderBy('id');
        $orderCount = (clone $query)->count();
        $audit->record($admin, 'task.orders.export', 'task', $task->public_id, null, [
            'order_count' => $orderCount,
            'fields' => $selected,
            'file_ttl_days' => $fileTtlDays,
        ], '导出任务订单。');
        $filename = 'task-orders-'.$task->public_id.'-'.now()->format('YmdHis').'.csv';
        $submissionStatusLabels = ['submitted' => '待审核', 'reviewing' => '审核中', 'approved' => '已通过', 'rejected' => '已驳回', 'withdrawn' => '已撤回', 'cancelled' => '后台取消'];
        $rewardStatusLabels = ['pending' => '待发放', 'issued' => '已发放', 'delivered' => '已发放', 'failed' => '发放失败', 'delivery_failed' => '发放失败', 'partially_delivered' => '部分发放', 'cancelled' => '已取消', 'skipped' => '无需发放'];

        return response()->streamDownload(function () use ($query, $task, $selected, $labels, $submissionStatusLabels, $rewardStatusLabels, $fileTtlDays): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, array_map(fn (string $key): string => $labels[$key], $selected));
            $query->chunk(500, function ($claims) use ($output, $task, $selected, $submissionStatusLabels, $rewardStatusLabels, $fileTtlDays): void {
                foreach ($claims as $claim) {
                    $row = [];
                    foreach ($selected as $key) {
                        $row[] = $this->safeCsv($this->orderExportValue($key, $claim, $claim->latestSubmission, $task, $submissionStatusLabels, $rewardStatusLabels, $fileTtlDays));
                    }
                    fputcsv($output, $row);
                }
            });
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function review(Request $request, TaskSubmission $taskSubmission, TaskSubmissionService $submissions, AuditLogger $audit): JsonResponse
    {
        // 驳回原因码必须命中启用中的原因字典，防止脏数据进入审核留痕
        $activeReasonCodes = TaskReviewReason::query()->where('status', 'active')->pluck('code')->all();
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'], 'reason_code' => ['sometimes', 'nullable', 'string', 'max:64', 'in:'.implode(',', $activeReasonCodes)],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'play_count' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000000'],
            'view_count' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000000'],
            'step_results' => ['sometimes', 'array', 'max:50'],
            'step_results.*.step_id' => ['required', 'string', 'max:80'],
            'step_results.*.decision' => ['required', 'in:approve,reject'],
            'step_results.*.reason_code' => ['sometimes', 'nullable', 'string', 'max:64', 'in:'.implode(',', $activeReasonCodes)],
            'step_results.*.note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        /** @var AdminUser $admin */ $admin = $request->user();
        $before = $submissions->present($taskSubmission);
        $reviewed = $submissions->review($admin, $taskSubmission, $data['decision'], $data['reason_code'] ?? null, $data['note'] ?? null, $this->key($request), $data['step_results'] ?? [], $data['play_count'] ?? null, $data['view_count'] ?? null);
        $after = $this->presentForAdmin($reviewed, $submissions);
        $audit->record($admin, 'task_submission.'.$data['decision'], 'task_submission', $taskSubmission->public_id, $before, $after, $data['note'] ?? null);

        return ApiResponse::success($after);
    }

    public function startReview(Request $request, TaskSubmission $taskSubmission, TaskSubmissionService $submissions, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $admin */ $admin = $request->user();
        $before = $submissions->present($taskSubmission);
        $started = $submissions->startReview($admin, $taskSubmission, $this->key($request));
        $after = $this->presentForAdmin($started, $submissions);
        $after['material_set'] = app(TaskMaterialBatchService::class)
            ->presentClaimSet($started->claim, true);
        $audit->record($admin, 'task_submission.start_review', 'task_submission', $taskSubmission->public_id, $before, $after);

        return ApiResponse::success($after);
    }

    public function releaseReview(Request $request, TaskSubmission $taskSubmission, TaskSubmissionService $submissions, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:2', 'max:500']]);
        /** @var AdminUser $admin */ $admin = $request->user();
        $before = $submissions->present($taskSubmission);
        $released = $submissions->releaseReview($admin, $taskSubmission, $data['reason'], $this->key($request));
        $after = $this->presentForAdmin($released, $submissions);
        $audit->record($admin, 'task_submission.release_review', 'task_submission', $taskSubmission->public_id, $before, $after, $data['reason']);

        return ApiResponse::success($after);
    }

    public function transferReview(Request $request, TaskSubmission $taskSubmission, TaskSubmissionService $submissions, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'target_admin_id' => ['required', 'string', 'size:26', 'exists:admin_users,public_id'],
            'reason' => ['required', 'string', 'min:2', 'max:500'],
        ]);
        /** @var AdminUser $admin */ $admin = $request->user();
        $target = AdminUser::query()->where('public_id', $data['target_admin_id'])->firstOrFail();
        $before = $submissions->present($taskSubmission);
        $transferred = $submissions->transferReview($admin, $taskSubmission, $target, $data['reason'], $this->key($request));
        $after = $this->presentForAdmin($transferred, $submissions);
        $audit->record($admin, 'task_submission.transfer_review', 'task_submission', $taskSubmission->public_id, $before, $after, $data['reason']);

        return ApiResponse::success($after);
    }

    public function reviewReasons(): JsonResponse
    {
        $items = TaskReviewReason::query()->where('status', 'active')->orderBy('sort_order')->orderBy('id')->get()->map(fn (TaskReviewReason $reason) => [
            'id' => $reason->public_id, 'code' => $reason->code, 'label' => $reason->label,
            'suggested_note' => $reason->suggested_note, 'sort_order' => $reason->sort_order,
        ]);

        $reviewers = AdminUser::query()->where('status', 'active')
            ->whereHas('roles.permissions', fn ($query) => $query->where('code', 'task.review'))
            ->orderBy('display_name')->get()->map(fn (AdminUser $admin) => [
                'id' => $admin->public_id, 'account' => $admin->account, 'display_name' => $admin->display_name,
            ])->values();

        return ApiResponse::success(['items' => $items, 'reviewers' => $reviewers]);
    }

    public function file(TaskSubmission $taskSubmission, UploadedFile $file, ControlledUploadDiskResolver $disks): StreamedResponse|JsonResponse
    {
        // Route binding may precede the admin's campus selection. Reapply the submission scope.
        abort_unless(TaskSubmission::query()->whereKey($taskSubmission->getKey())->exists(), 404);
        abort_unless(in_array($file->public_id, $taskSubmission->file_public_ids ?? [], true), 404);
        abort_unless($file->purpose === 'task_submission', 404);
        if ($file->status !== 'clean') {
            return ApiResponse::error('FILE_NOT_AVAILABLE', '凭证通过安全扫描后才可预览。', 409);
        }

        return $this->streamFile($file, $disks);
    }

    public function exportFile(TaskSubmission $taskSubmission, UploadedFile $file, ControlledUploadDiskResolver $disks): StreamedResponse
    {
        abort_unless(in_array($file->public_id, $taskSubmission->file_public_ids ?? [], true), 404);
        abort_unless($file->purpose === 'task_submission' && $file->status === 'clean', 404);

        return $this->streamFile($file, $disks);
    }

    public function retryReward(Request $request, TaskRewardDelivery $taskRewardDelivery, TaskRewardDeliveryService $rewards, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:1', 'max:500'],
            'expected_attempts' => ['sometimes', 'integer', 'min:0'],
        ]);
        /** @var AdminUser $admin */ $admin = $request->user();
        $before = $taskRewardDelivery->toArray();
        $retried = $rewards->manualRetry($taskRewardDelivery, $admin, $data['reason'], $this->key($request), $data['expected_attempts'] ?? null);
        $audit->record($admin, 'task_reward.retry', 'task_reward_delivery', $taskRewardDelivery->public_id, $before, $retried->toArray(), $data['reason']);

        return ApiResponse::success(['id' => $retried->public_id, 'status' => $retried->status, 'attempt_count' => $retried->attempt_count], 202);
    }

    /** @return array<string,string> */
    private function orderSystemFields(Task $task): array
    {
        $hasAccounts = TaskClaim::query()->where('task_id', $task->id)
            ->whereNotNull('task_snapshot->selected_account->handle')->exists();

        return [
            'system:order_id' => '订单号',
            'system:task_id' => '任务ID',
            'system:task_title' => '任务标题',
            'system:talent_category' => '达人任务类目',
            'system:play_count' => '播放量',
            'system:view_count' => '浏览量',
            'system:user_id' => '用户ID',
            'system:user_nickname' => '用户昵称',
            'system:claimed_at' => '领取时间',
            'system:deadline_at' => '完成截止时间',
            'system:execution_status' => '执行状态',
            'system:review_status' => '审核状态',
            'system:submission_count' => '提交次数',
            'system:last_submitted_at' => '最近提交时间',
            'system:last_submission_status' => '最近提交状态',
            'system:reviewer' => '审核员',
            'system:reward_status' => '奖励状态',
            'system:completed_at' => '完成时间',
            ...($hasAccounts ? [
                'system:batch_ref' => '领取批次号',
                'system:batch_position' => '批次内份号',
                'system:account_handle' => '平台账号',
                'system:account_nickname' => '平台昵称',
            ] : []),
        ];
    }

    /** @return array<int,array{key:string,label:string,type:string}> */
    private function submissionExportFields(Task $task): array
    {
        $fields = [['key' => 'submission:text', 'label' => '提交说明', 'type' => 'text']];
        $version = TaskVersion::query()
            ->where('task_id', $task->id)
            ->where('version_no', $task->published_version_no ?: $task->current_version_no)
            ->first();
        $steps = is_array($version?->content['steps'] ?? null) ? $version->content['steps'] : [];
        foreach ($steps as $index => $step) {
            if (! is_array($step)) {
                continue;
            }
            $id = trim((string) ($step['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $title = trim((string) ($step['title'] ?? '')) ?: '第 '.($index + 1).' 步';
            $inputType = (string) ($step['input_type'] ?? 'none');
            $kind = (string) ($step['kind'] ?? '');
            if (in_array($inputType, ['text', 'text_image'], true)) {
                $fields[] = ['key' => 'step:'.$id, 'label' => $title, 'type' => 'text'];
            }
            if ($kind === 'verification_image' || in_array($inputType, ['image', 'text_image'], true)) {
                $fields[] = ['key' => 'step_files:'.$id, 'label' => $title.'（截图/附件）', 'type' => 'file'];
            }
        }
        $fields[] = ['key' => 'submission:files', 'label' => '全部附件', 'type' => 'file'];

        return $fields;
    }

    /** @param array<string,string> $submissionStatusLabels @param array<string,string> $rewardStatusLabels */
    private function orderExportValue(string $key, TaskClaim $claim, ?TaskSubmission $submission, Task $task, array $submissionStatusLabels, array $rewardStatusLabels, int $fileTtlDays): string
    {
        $snapshot = $claim->task_snapshot ?? [];
        $content = $submission?->content_snapshot ?? [];

        return match (true) {
            $key === 'system:order_id' => (string) $claim->public_id,
            $key === 'system:batch_ref' => (string) $claim->batch_ref,
            $key === 'system:batch_position' => (string) $claim->batchPosition(),
            $key === 'system:account_handle' => (string) ($snapshot['selected_account']['handle'] ?? ''),
            $key === 'system:account_nickname' => (string) ($snapshot['selected_account']['nickname'] ?? ''),
            $key === 'system:task_id' => (string) $task->public_id,
            $key === 'system:task_title' => (string) ($snapshot['title'] ?? ''),
            $key === 'system:talent_category' => $this->talentCategoryName($snapshot['talent_category_code'] ?? null),
            $key === 'system:play_count' => (string) (int) ($submission?->play_count ?? 0),
            $key === 'system:view_count' => (string) (int) ($submission?->view_count ?? 0),
            $key === 'system:user_id' => (string) ($claim->user?->public_id ?? ''),
            $key === 'system:user_nickname' => (string) ($claim->user?->nickname ?? ''),
            $key === 'system:claimed_at' => $claim->created_at?->toDateTimeString() ?? '',
            $key === 'system:deadline_at' => $claim->completion_deadline_at?->toDateTimeString() ?? '',
            $key === 'system:execution_status' => TaskClaimState::executionLabel($claim->execution_status),
            $key === 'system:review_status' => (string) (TaskClaimState::reviewLabel($claim->review_status) ?? ''),
            $key === 'system:submission_count' => (string) ((int) $claim->submission_count),
            $key === 'system:last_submitted_at' => $submission?->submitted_at?->toDateTimeString() ?? '',
            $key === 'system:last_submission_status' => $submissionStatusLabels[$submission?->status] ?? (string) ($submission?->status ?? ''),
            $key === 'system:reviewer' => (string) ($submission?->reviewer?->display_name ?? ''),
            $key === 'system:reward_status' => $rewardStatusLabels[$claim->reward_status] ?? (string) ($claim->reward_status ?? ''),
            $key === 'system:completed_at' => $claim->approved_at?->toDateTimeString() ?? '',
            $key === 'submission:text' => (string) ($content['text'] ?? ''),
            $key === 'submission:files' => $this->signedEvidenceUrls($submission, $submission?->file_public_ids ?? [], $fileTtlDays),
            str_starts_with($key, 'step:') => $this->submissionStepValue($content, substr($key, 5)),
            str_starts_with($key, 'step_files:') => $this->signedEvidenceUrls($submission, $this->stepFileIds($content, substr($key, 11)), $fileTtlDays),
            default => '',
        };
    }

    /** @param array<string,mixed> $content */
    private function submissionStepValue(array $content, string $stepId): string
    {
        $steps = is_array($content['fields']['steps'] ?? null) ? $content['fields']['steps'] : [];
        $value = $steps[$stepId] ?? '';
        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        }

        return is_bool($value) ? ($value ? '是' : '否') : (string) $value;
    }

    /** @param array<string,mixed> $content @return array<int,string> */
    private function stepFileIds(array $content, string $stepId): array
    {
        $stepFiles = is_array($content['fields']['step_files'] ?? null) ? $content['fields']['step_files'] : [];
        $ids = $stepFiles[$stepId] ?? [];
        if (! is_array($ids)) {
            return [];
        }

        return array_values(array_filter($ids, fn ($id): bool => is_string($id) && $id !== ''));
    }

    /** @param array<int,string> $fileIds */
    private function signedEvidenceUrls(?TaskSubmission $submission, array $fileIds, int $fileTtlDays): string
    {
        if ($submission === null) {
            return '';
        }
        $urls = [];
        foreach (array_values(array_unique($fileIds)) as $fileId) {
            $urls[] = URL::temporarySignedRoute('admin.task-submission.evidence', now()->addDays($fileTtlDays), [
                'taskSubmission' => $submission->public_id,
                'file' => $fileId,
            ]);
        }

        return implode("\n", $urls);
    }

    private function streamFile(UploadedFile $file, ControlledUploadDiskResolver $disks): StreamedResponse|JsonResponse
    {
        // Open before sending headers so an unavailable object cannot become an empty 200 download.
        try {
            $stream = $disks->disk($file->disk)->readStream($file->quarantine_path);
        } catch (UnableToReadFile) {
            $stream = null;
        }
        if (! is_resource($stream)) {
            return ApiResponse::error('FILE_NOT_AVAILABLE', '暂时无法读取凭证，请稍后重试。', 503);
        }

        return response()->streamDownload(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, $file->original_name, [
            'Content-Type' => $file->detected_mime ?? $file->declared_mime,
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @var array<string,string>|null */
    private ?array $talentCategoryNames = null;

    private function talentCategoryName(?string $code): string
    {
        if ($code === null || $code === '') {
            return '';
        }
        $this->talentCategoryNames ??= TalentTaskCategory::query()->pluck('name', 'code')->all();

        return $this->talentCategoryNames[$code] ?? $code;
    }

    private function safeCsv(?string $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@]/', $value) ? "'".$value : $value;
    }

    private function key(Request $request): string
    {
        $key = (string) $request->header('Idempotency-Key');
        abort_unless(strlen($key) >= 12 && strlen($key) <= 128, 422, 'Idempotency-Key is required.');

        return $key;
    }
}
