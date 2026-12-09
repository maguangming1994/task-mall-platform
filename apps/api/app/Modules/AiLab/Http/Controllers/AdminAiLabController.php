<?php

namespace App\Modules\AiLab\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Models\AiLabAsset;
use App\Modules\AiLab\Models\AiLabQuota;
use App\Modules\AiLab\Models\AiLabReview;
use App\Modules\AiLab\Models\AiLabTask;
use App\Modules\AiLab\Models\AiLabTemplate;
use App\Modules\AiLab\Models\AiLabUsageLedger;
use App\Modules\AiLab\Services\AiLabCapabilityService;
use App\Modules\AiLab\Services\AiLabPresenter;
use App\Modules\AiLab\Services\AiLabReviewService;
use App\Modules\AiLab\Services\AiLabTaskService;
use App\Modules\AiLab\Services\AiLabTemplateService;
use App\Modules\AiLab\Services\AiLabUsageLedgerService;
use App\Modules\AiLab\Support\AiLabCapability;
use App\Modules\AiLab\Support\AiLabErrorCode;
use App\Modules\Audit\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminAiLabController extends Controller
{
    public function __construct(
        private readonly AiLabCapabilityService $capabilities,
        private readonly AiLabTaskService $tasks,
        private readonly AiLabTemplateService $templates,
        private readonly AiLabPresenter $presenter,
        private readonly AiLabReviewService $reviews,
        private readonly AiLabUsageLedgerService $ledger,
        private readonly AuditLogger $audit,
    ) {}

    public function capabilities(): JsonResponse
    {
        $ffmpeg = trim((string) @shell_exec('ffmpeg -version 2>&1'));

        return ApiResponse::success([
            'ffmpeg_available' => str_contains($ffmpeg, 'ffmpeg version'),
            'capabilities' => collect(AiLabCapability::all())
                ->map(fn (string $capability) => $this->capabilities->status($capability))
                ->all(),
        ]);
    }

    public function tasks(Request $request): JsonResponse
    {
        $paginator = $this->tasks->listForAdmin(
            $request->only([
                'capability', 'status', 'review_status', 'scope_type', 'store_id',
                'owner_user_id', 'keyword', 'date_from', 'date_to',
            ]),
            (int) $request->query('page_size', 20),
        );

        return ApiResponse::success([
            'items' => collect($paginator->items())
                ->map(fn (AiLabTask $task) => $this->presenter->task($task))
                ->all(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function task(string $task): JsonResponse
    {
        return ApiResponse::success($this->presenter->task($this->tasks->findForAdmin($task), true));
    }

    public function retry(Request $request, string $task): JsonResponse
    {
        $model = $this->tasks->findForAdmin($task);
        $newTask = $this->tasks->retryByAdmin($model, (int) $request->user()->id);
        $this->audit->record($request->user(), 'ai_lab.task.retry', 'ai_lab_task', $model->public_id, null, [
            'new_task' => $newTask->public_id,
        ]);

        return ApiResponse::success($this->presenter->task($newTask, true), 201, '已重新提交任务。');
    }

    public function cancel(Request $request, string $task): JsonResponse
    {
        $model = $this->tasks->findForAdmin($task);
        $model = $this->tasks->cancel($model, 'admin');
        $this->audit->record($request->user(), 'ai_lab.task.cancel', 'ai_lab_task', $model->public_id);

        return ApiResponse::success($this->presenter->task($model, true), 200, '任务已取消。');
    }

    public function templates(Request $request): JsonResponse
    {
        $query = AiLabTemplate::query();
        if ($request->filled('capability')) {
            $query->where('capability', (string) $request->query('capability'));
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        $page = max(1, (int) $request->query('page', 1));
        $pageSize = min(100, max(1, (int) $request->query('page_size', 20)));
        $total = (clone $query)->count();
        $items = $query->orderByDesc('sort_weight')->orderByDesc('id')
            ->forPage($page, $pageSize)
            ->get()
            ->map(fn (AiLabTemplate $template) => $this->templates->presentForAdmin($template));

        return ApiResponse::success([
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'page_size' => $pageSize,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $pageSize)),
            ],
        ]);
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'capability' => ['required', Rule::in(AiLabCapability::all())],
            'code' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/'],
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'system_prompt' => ['nullable', 'string', 'max:5000'],
            'prompt_template' => ['required', 'string', 'max:5000'],
            'negative_prompt' => ['nullable', 'string', 'max:1500'],
            'variables' => ['nullable', 'array'],
            'options' => ['nullable', 'array'],
            'status' => ['nullable', Rule::in(['draft', 'active', 'archived'])],
            'sort_weight' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        $exists = AiLabTemplate::query()
            ->where('capability', $data['capability'])
            ->where('code', $data['code'])
            ->exists();
        if ($exists) {
            throw new AiLabException(AiLabErrorCode::INVALID_INPUT, '同能力下模板 code 已存在。', 422);
        }

        $template = AiLabTemplate::query()->create($data + [
            'status' => $data['status'] ?? 'draft',
            'sort_weight' => $data['sort_weight'] ?? 0,
            'version' => 1,
            'created_by_admin_id' => (int) $request->user()->id,
        ]);

        $this->audit->record($request->user(), 'ai_lab.template.create', 'ai_lab_template', $template->public_id, null, $data);

        return ApiResponse::success($this->templates->presentForAdmin($template), 201, '模板已创建。');
    }

    public function updateTemplate(Request $request, string $template): JsonResponse
    {
        $model = AiLabTemplate::query()->where('public_id', $template)->first();
        if ($model === null) {
            throw new AiLabException(AiLabErrorCode::INVALID_INPUT, '模板不存在。', 404);
        }

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'system_prompt' => ['nullable', 'string', 'max:5000'],
            'prompt_template' => ['nullable', 'string', 'max:5000'],
            'negative_prompt' => ['nullable', 'string', 'max:1500'],
            'variables' => ['nullable', 'array'],
            'options' => ['nullable', 'array'],
            'status' => ['nullable', Rule::in(['draft', 'active', 'archived'])],
            'sort_weight' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        $before = $this->templates->presentForAdmin($model);
        $model->fill($data);
        $model->version += 1;
        $model->save();
        $this->audit->record($request->user(), 'ai_lab.template.update', 'ai_lab_template', $model->public_id, $before, $this->templates->presentForAdmin($model));

        return ApiResponse::success($this->templates->presentForAdmin($model), 200, '模板已更新。');
    }

    public function quotas(Request $request): JsonResponse
    {
        $query = AiLabQuota::query();
        if ($request->filled('scope_type')) {
            $query->where('scope_type', (string) $request->query('scope_type'));
        }
        if ($request->filled('scope_id')) {
            $query->where('scope_id', (int) $request->query('scope_id'));
        }
        if ($request->filled('capability')) {
            $query->where('capability', (string) $request->query('capability'));
        }
        if ($request->filled('period')) {
            $query->where('period', (string) $request->query('period'));
        }

        $page = max(1, (int) $request->query('page', 1));
        $pageSize = min(100, max(1, (int) $request->query('page_size', 20)));
        $total = (clone $query)->count();
        $items = $query->orderByDesc('id')
            ->forPage($page, $pageSize)
            ->get()
            ->map(fn (AiLabQuota $quota) => $this->presenter->quota($quota) + [
                'id' => $quota->public_id,
                'scope_type' => $quota->scope_type,
                'scope_id' => $quota->scope_id,
                'capability' => $quota->capability,
            ]);

        return ApiResponse::success([
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'page_size' => $pageSize,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $pageSize)),
            ],
        ]);
    }

    public function updateQuota(Request $request, string $quota): JsonResponse
    {
        $model = AiLabQuota::query()->where('public_id', $quota)->first();
        if ($model === null) {
            throw new AiLabException(AiLabErrorCode::INVALID_INPUT, '额度记录不存在。', 404);
        }

        $data = $request->validate([
            'monthly_limit' => ['required', 'integer', 'min:0', 'max:100000'],
            'bonus_units' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $before = $this->presenter->quota($model);
        $model->monthly_limit = (int) $data['monthly_limit'];
        $model->bonus_units = (int) ($data['bonus_units'] ?? $model->bonus_units);
        $model->version += 1;
        $model->save();

        $this->ledger->record(
            $model->scope_type,
            $model->scope_id,
            $model->capability,
            'adjust',
            0,
            'admin:quota:'.$model->public_id.':'.now()->format('YmdHis'),
            null,
            0,
            (int) $request->user()->id,
            $data['reason'] ?? '运营调整额度',
        );
        $this->audit->record($request->user(), 'ai_lab.quota.update', 'ai_lab_quota', $model->public_id, $before, $this->presenter->quota($model));

        return ApiResponse::success($this->presenter->quota($model), 200, '额度已更新。');
    }

    public function usage(Request $request): JsonResponse
    {
        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();

        $todayCost = (int) AiLabTask::query()->whereDate('finished_at', $today)->sum('actual_cost_micros');
        $monthCost = (int) AiLabTask::query()->whereDate('finished_at', '>=', $monthStart)->sum('actual_cost_micros');

        $byCapability = AiLabTask::query()
            ->whereDate('finished_at', '>=', $monthStart)
            ->selectRaw('capability, count(*) as tasks, sum(actual_cost_micros) as cost_micros')
            ->groupBy('capability')
            ->get()
            ->map(fn ($row) => [
                'capability' => $row->capability,
                'tasks' => (int) $row->tasks,
                'cost_micros' => (int) $row->cost_micros,
            ]);

        $query = AiLabUsageLedger::query();
        if ($request->filled('type')) {
            $query->where('type', (string) $request->query('type'));
        }
        $page = max(1, (int) $request->query('page', 1));
        $pageSize = min(100, max(1, (int) $request->query('page_size', 20)));
        $total = (clone $query)->count();
        $items = $query->orderByDesc('id')->forPage($page, $pageSize)->get()->map(fn (AiLabUsageLedger $entry) => [
            'id' => $entry->public_id,
            'scope_type' => $entry->scope_type,
            'scope_id' => $entry->scope_id,
            'capability' => $entry->capability,
            'type' => $entry->type,
            'units' => $entry->units,
            'cost_micros' => $entry->cost_micros,
            'reason' => $entry->reason,
            'created_at' => $entry->created_at?->toIso8601String(),
        ]);

        return ApiResponse::success([
            'summary' => [
                'today_cost_micros' => $todayCost,
                'month_cost_micros' => $monthCost,
                'by_capability' => $byCapability,
            ],
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'page_size' => $pageSize,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $pageSize)),
            ],
        ]);
    }

    public function reviews(Request $request): JsonResponse
    {
        $query = AiLabReview::query();
        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        } else {
            $query->whereIn('status', ['pending', 'approved', 'rejected']);
        }
        if ($request->filled('capability')) {
            $query->whereHas('task', fn ($q) => $q->where('capability', (string) $request->query('capability')));
        }

        $page = max(1, (int) $request->query('page', 1));
        $pageSize = min(100, max(1, (int) $request->query('page_size', 20)));
        $total = (clone $query)->count();
        $items = $query->orderByDesc('id')->forPage($page, $pageSize)->get()->map(function (AiLabReview $review) {
            $task = AiLabTask::query()->find($review->task_id);
            $asset = $review->asset_id !== null ? AiLabAsset::query()->find($review->asset_id) : null;

            return [
                'id' => $review->public_id,
                'status' => $review->status,
                'risk_level' => $review->risk_level,
                'rule_hits' => $review->rule_hits ?? [],
                'decision_reason' => $review->decision_reason,
                'reviewed_at' => $review->reviewed_at?->toIso8601String(),
                'created_at' => $review->created_at?->toIso8601String(),
                'task' => $task !== null ? $this->presenter->task($task) : null,
                'asset' => $asset !== null ? $this->presenter->asset($asset) : null,
            ];
        });

        return ApiResponse::success([
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'page_size' => $pageSize,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $pageSize)),
            ],
        ]);
    }

    public function decideReview(Request $request, string $review): JsonResponse
    {
        $model = AiLabReview::query()->where('public_id', $review)->first();
        if ($model === null) {
            throw new AiLabException(AiLabErrorCode::INVALID_INPUT, '审核记录不存在。', 404);
        }

        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'reason' => ['required_if:decision,reject', 'nullable', 'string', 'max:500'],
        ]);

        $before = ['status' => $model->status, 'reason' => $model->decision_reason];
        $this->reviews->decide($model, (int) $request->user()->id, $data['decision'], $data['reason'] ?? null);
        $this->audit->record($request->user(), 'ai_lab.review.decide', 'ai_lab_review', $model->public_id, $before, [
            'status' => $model->fresh()->status,
            'reason' => $data['reason'] ?? null,
        ]);

        return ApiResponse::success(['id' => $model->public_id, 'status' => $model->fresh()->status], 200, '审核已处理。');
    }
}
