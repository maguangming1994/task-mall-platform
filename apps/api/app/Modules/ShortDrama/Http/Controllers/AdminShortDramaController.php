<?php

namespace App\Modules\ShortDrama\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\ShortDrama\Exceptions\ShortDramaException;
use App\Modules\ShortDrama\Models\ShortDramaJob;
use App\Modules\ShortDrama\Models\ShortDramaLedger;
use App\Modules\ShortDrama\Models\ShortDramaProject;
use App\Modules\ShortDrama\Models\ShortDramaProvider;
use App\Modules\ShortDrama\Models\ShortDramaReview;
use App\Modules\ShortDrama\Models\ShortDramaTenant;
use App\Modules\ShortDrama\Services\ShortDramaPresenter;
use App\Modules\ShortDrama\Services\ShortDramaProjectService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminShortDramaController extends Controller
{
    public function __construct(
        private readonly ShortDramaProjectService $projects,
        private readonly ShortDramaPresenter $presenter,
    ) {}

    public function dashboard(): JsonResponse
    {
        $projectStatuses = ShortDramaProject::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($count) => (int) $count);
        $jobStatuses = ShortDramaJob::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($count) => (int) $count);
        $tenantTotal = ShortDramaTenant::query()->count();
        $activeTenantTotal = ShortDramaTenant::query()->where('status', 'active')->count();
        $creditBalance = (int) ShortDramaTenant::query()->sum('credit_balance');
        $monthlyUsed = (int) ShortDramaTenant::query()->sum('monthly_used');
        $pendingReviews = ShortDramaReview::query()->where('status', 'pending')->count();
        $runningJobs = (int) ($jobStatuses['running'] ?? 0);
        $recentProjects = ShortDramaProject::query()->with('tenant')->latest('id')->limit(5)->get();
        $recentJobs = ShortDramaJob::query()->with(['project.tenant', 'tenant'])->latest('id')->limit(5)->get();

        return ApiResponse::success([
            'tenant_count' => $tenantTotal,
            'active_tenant_count' => $activeTenantTotal,
            'project_count' => (int) $projectStatuses->sum(),
            'completed_project_count' => (int) ($projectStatuses['completed'] ?? 0),
            'processing_project_count' => (int) ($projectStatuses['queued'] ?? 0) + (int) ($projectStatuses['generating'] ?? 0),
            'failed_project_count' => (int) ($projectStatuses['failed'] ?? 0),
            'today_project_count' => ShortDramaProject::query()->whereDate('created_at', today())->count(),
            'monthly_project_count' => ShortDramaProject::query()->where('created_at', '>=', now()->startOfMonth())->count(),
            'credit_balance' => $creditBalance,
            'monthly_used_credits' => $monthlyUsed,
            'monthly_credits' => (int) ShortDramaLedger::query()->where('type', 'settle')->where('created_at', '>=', now()->startOfMonth())->sum('credits'),
            'pending_review_count' => $pendingReviews,
            'running_job_count' => $runningJobs,
            'status_counts' => $projectStatuses,
            'recent_projects' => $recentProjects->map(fn (ShortDramaProject $project) => $this->presenter->project($project))->values()->all(),
            'recent_jobs' => $recentJobs->map(fn (ShortDramaJob $job) => $this->presenter->job($job))->values()->all(),
            'tenants' => [
                'total' => $tenantTotal,
                'active' => $activeTenantTotal,
                'credit_balance' => $creditBalance,
                'monthly_used' => $monthlyUsed,
            ],
            'projects' => ['total' => (int) $projectStatuses->sum(), 'by_status' => $projectStatuses],
            'jobs' => ['total' => (int) $jobStatuses->sum(), 'by_status' => $jobStatuses],
            'credits' => [
                'held' => (int) ShortDramaLedger::query()->where('type', 'hold')->where('status', 'held')->sum('credits'),
                'settled' => (int) ShortDramaLedger::query()->where('type', 'settle')->sum('credits'),
                'refunded' => (int) ShortDramaLedger::query()->where('type', 'refund')->sum('credits'),
            ],
            'pending_reviews' => $pendingReviews,
        ]);
    }

    public function tenants(Request $request): JsonResponse
    {
        $query = ShortDramaTenant::query()->with('parent')->withCount('projects');
        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }
        if ($request->filled('type')) {
            $query->where('type', (string) $request->query('type'));
        }
        if ($request->filled('keyword')) {
            $query->where('name', 'like', '%'.(string) $request->query('keyword').'%');
        }
        $paginator = $query->orderByDesc('id')->paginate($this->pageSize($request));

        return $this->paginated($paginator, fn (ShortDramaTenant $tenant) => $this->presenter->tenant($tenant));
    }

    public function storeTenant(Request $request): JsonResponse
    {
        $data = $request->validate($this->tenantRules());
        $data = $this->resolveTenantParent($data);
        $tenant = ShortDramaTenant::query()->create($data + ['status' => 'active', 'type' => 'tenant']);

        return ApiResponse::success($this->presenter->tenant($tenant->load('parent')), 201, '短剧租户已创建。');
    }

    public function updateTenant(Request $request, ShortDramaTenant $tenant): JsonResponse
    {
        $data = $request->validate($this->tenantRules(false));
        $data = $this->resolveTenantParent($data, $tenant);
        $tenant->update($data);

        return ApiResponse::success($this->presenter->tenant($tenant->fresh(['parent'])), 200, '短剧租户已更新。');
    }

    public function projects(Request $request): JsonResponse
    {
        $query = ShortDramaProject::query()->with('tenant');
        $this->filterByTenant($query, $request);
        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }
        if ($request->filled('keyword')) {
            $query->where('title', 'like', '%'.(string) $request->query('keyword').'%');
        }
        $paginator = $query->orderByDesc('id')->paginate($this->pageSize($request));

        return $this->paginated($paginator, fn (ShortDramaProject $project) => $this->presenter->project($project));
    }

    public function storeProject(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tenant_id' => ['required', 'string', 'exists:short_drama_tenants,public_id'],
            'title' => ['required', 'string', 'max:120'],
            'story' => ['required', 'string', 'max:50000'],
            'source_path' => ['nullable', 'string', 'max:500'],
            'source_name' => ['nullable', 'string', 'max:255'],
            'creation_type' => ['sometimes', 'string', 'max:40'],
            'target_platform' => ['sometimes', 'string', 'max:40'],
            'style' => ['sometimes', 'string', 'max:80'],
            'ratio' => ['sometimes', 'string', 'max:20'],
            'episodes' => ['required', 'integer', 'min:1', 'max:12'],
            'episode_duration' => ['sometimes', 'integer', 'min:1', 'max:600'],
            'voice_mode' => ['sometimes', 'string', 'max:40'],
            'video_model' => ['sometimes', 'string', 'max:100'],
            'subtitle_mode' => ['sometimes', 'string', 'max:40'],
            'spec' => ['nullable', 'array'],
        ]);
        $data += [
            'creation_type' => 'original',
            'target_platform' => 'douyin',
            'style' => 'realistic',
            'ratio' => '9:16',
            'episode_duration' => 60,
            'voice_mode' => 'auto',
            'video_model' => 'auto',
            'subtitle_mode' => 'burned_in',
            'spec' => [],
        ];
        $project = $this->projects->create($data, (int) $request->user()->id);

        return ApiResponse::success($this->presenter->project($project), 201, '短剧项目已创建并预扣积分。');
    }

    public function project(ShortDramaProject $project): JsonResponse
    {
        return ApiResponse::success($this->presenter->project(
            $project->load(['tenant', 'jobs', 'ledgers.job', 'latestReview']),
        ));
    }

    public function cancelProject(ShortDramaProject $project): JsonResponse
    {
        $project = $this->projects->cancel($project);

        return ApiResponse::success($this->presenter->project($project), 200, '短剧项目已取消。');
    }

    public function retryProject(ShortDramaProject $project): JsonResponse
    {
        $project = $this->projects->retry($project);

        return ApiResponse::success($this->presenter->project($project), 201, '短剧项目已重新预扣并排队。');
    }

    public function reviewProject(Request $request, ShortDramaProject $project): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected', 'approve', 'reject'])],
            'risk_level' => ['nullable', Rule::in(['low', 'medium', 'high'])],
            'note' => ['nullable', 'string', 'max:500', 'required_if:decision,rejected,reject'],
        ]);
        $decision = in_array($data['decision'], ['approved', 'approve'], true) ? 'approved' : 'rejected';
        $project = $this->projects->review(
            $project,
            (int) $request->user()->id,
            $decision,
            (string) ($data['risk_level'] ?? 'low'),
            $data['note'] ?? null,
        );

        return ApiResponse::success($this->presenter->project($project), 200, '短剧审核已完成。');
    }

    public function library(Request $request): JsonResponse
    {
        $query = ShortDramaProject::query()->with('tenant')->where('status', 'completed');
        $this->filterByTenant($query, $request);
        if ($request->filled('keyword')) {
            $query->where('title', 'like', '%'.(string) $request->query('keyword').'%');
        }
        $paginator = $query->orderByDesc('reviewed_at')->orderByDesc('id')->paginate($this->pageSize($request));

        return $this->paginated($paginator, fn (ShortDramaProject $project) => $this->presenter->project($project));
    }

    public function ledger(Request $request): JsonResponse
    {
        $query = ShortDramaLedger::query()->with(['tenant', 'project', 'job']);
        $this->filterByTenant($query, $request);
        if ($request->filled('project_id')) {
            $query->whereHas('project', fn ($q) => $q->where('public_id', (string) $request->query('project_id')));
        }
        if ($request->filled('type')) {
            $query->where('type', (string) $request->query('type'));
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }
        $summaryQuery = clone $query;
        $summary = [
            'total_income_credits' => 0,
            'total_consumed_credits' => (int) (clone $summaryQuery)->where('type', 'settle')->sum('credits'),
            'total_refunded_credits' => (int) (clone $summaryQuery)->where('type', 'refund')->sum('credits'),
            'pending_credits' => (int) (clone $summaryQuery)->where('type', 'hold')->where('status', 'held')->sum('credits'),
        ];
        $paginator = $query->orderByDesc('id')->paginate($this->pageSize($request));

        return $this->paginated(
            $paginator,
            fn (ShortDramaLedger $ledger) => $this->presenter->ledger($ledger),
            ['summary' => $summary],
        );
    }

    public function providers(Request $request): JsonResponse
    {
        $query = ShortDramaProvider::query()->with('tenant');
        $this->filterByTenant($query, $request);
        if ($request->filled('capability')) {
            $query->where('capability', (string) $request->query('capability'));
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }
        $paginator = $query->orderByDesc('priority')->orderByDesc('id')->paginate($this->pageSize($request));

        return $this->paginated($paginator, fn (ShortDramaProvider $provider) => $this->presenter->provider($provider));
    }

    public function storeProvider(Request $request): JsonResponse
    {
        $data = $request->validate($this->providerRules());
        $data = $this->resolveProviderTenant($data);
        $provider = ShortDramaProvider::query()->create($data + [
            'driver' => 'dashscope', 'vendor' => 'dashscope', 'status' => 'active', 'priority' => 0, 'config' => [],
        ]);

        return ApiResponse::success($this->presenter->provider($provider->load('tenant')), 201, '短剧供应商已创建。');
    }

    public function updateProvider(Request $request, ShortDramaProvider $provider): JsonResponse
    {
        $data = $request->validate($this->providerRules(false));
        $data = $this->resolveProviderTenant($data);
        $provider->update($data);

        return ApiResponse::success($this->presenter->provider($provider->fresh(['tenant'])), 200, '短剧供应商已更新。');
    }

    public function reviews(Request $request): JsonResponse
    {
        $query = ShortDramaReview::query()->with(['project.tenant', 'tenant']);
        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }
        if ($request->filled('risk_level')) {
            $query->where('risk_level', (string) $request->query('risk_level'));
        }
        $paginator = $query->orderByDesc('id')->paginate($this->pageSize($request));

        return $this->paginated($paginator, fn (ShortDramaReview $review) => $this->presenter->review($review));
    }

    public function jobs(Request $request): JsonResponse
    {
        $query = ShortDramaJob::query()->with(['project.tenant', 'tenant']);
        $this->filterByTenant($query, $request);
        if ($request->filled('project_id')) {
            $query->whereHas('project', fn ($q) => $q->where('public_id', (string) $request->query('project_id')));
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }
        $paginator = $query->orderByDesc('id')->paginate($this->pageSize($request));

        return $this->paginated($paginator, fn (ShortDramaJob $job) => $this->presenter->job($job));
    }

    public function cancelJob(ShortDramaJob $job): JsonResponse
    {
        $job = $this->projects->cancelJob($job);

        return ApiResponse::success($this->presenter->job($job), 200, '短剧任务已取消。');
    }

    public function storeSourceFile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:20480', 'mimes:txt,docx,pdf'],
        ]);
        $file = $data['file'];
        $disk = (string) config('services.short_drama.source_disk', 'local');
        $path = $file->store('short-drama/sources/'.now()->format('Y/m'), [
            'disk' => $disk,
            'visibility' => 'private',
        ]);
        if (! is_string($path) || $path === '') {
            throw new ShortDramaException('SOURCE_STORAGE_FAILED', '补充材料保存失败。', 500);
        }

        return ApiResponse::success([
            'source_path' => $path,
            'source_name' => $file->getClientOriginalName(),
            'size' => $file->getSize(),
            'mime_type' => $file->getMimeType(),
        ], 201, '补充材料已私有保存，创建项目时仍需填写完整故事。');
    }

    private function pageSize(Request $request): int
    {
        return min(100, max(1, (int) $request->query('page_size', 20)));
    }

    /** @param callable(mixed): array<string, mixed> $presenter */
    private function paginated(LengthAwarePaginator $paginator, callable $presenter, array $extra = []): JsonResponse
    {
        return ApiResponse::success(array_merge([
            'items' => collect($paginator->items())->map($presenter)->values()->all(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ], $extra));
    }

    private function filterByTenant($query, Request $request): void
    {
        if ($request->filled('tenant_id')) {
            $query->whereHas('tenant', fn ($q) => $q->where('public_id', (string) $request->query('tenant_id')));
        }
    }

    /** @return array<string, mixed> */
    private function tenantRules(bool $creating = true): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return [
            'parent_id' => ['nullable', 'string', 'exists:short_drama_tenants,public_id'],
            'name' => [$required, 'string', 'max:120'],
            'type' => ['sometimes', Rule::in(['agent', 'tenant', 'direct'])],
            'status' => ['sometimes', Rule::in(['active', 'disabled'])],
            'credit_balance' => ['sometimes', 'integer', 'min:0'],
            'monthly_quota' => ['sometimes', 'integer', 'min:0'],
            'monthly_used' => ['sometimes', 'integer', 'min:0'],
            'revenue_share' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'region' => ['nullable', 'string', 'max:120'],
        ];
    }

    /** @param array<string, mixed> $data */
    private function resolveTenantParent(array $data, ?ShortDramaTenant $tenant = null): array
    {
        if (array_key_exists('parent_id', $data)) {
            if ($data['parent_id'] === null) {
                $data['parent_id'] = null;
            } else {
                $parent = ShortDramaTenant::query()->where('public_id', $data['parent_id'])->firstOrFail();
                if ($tenant !== null && $parent->id === $tenant->id) {
                    throw new ShortDramaException('INVALID_TENANT_PARENT', '租户不能将自身设为上级。', 422);
                }
                $data['parent_id'] = $parent->id;
            }
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function providerRules(bool $creating = true): array
    {
        return [
            'tenant_id' => ['nullable', 'string', 'exists:short_drama_tenants,public_id'],
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:120'],
            'vendor' => ['sometimes', 'string', 'max:80'],
            'driver' => ['sometimes', Rule::in(['dashscope'])],
            'capability' => [$creating ? 'required' : 'sometimes', Rule::in(['text', 'image', 'video', 'voice'])],
            'model' => [$creating ? 'required' : 'sometimes', 'string', 'max:100'],
            'status' => ['sometimes', Rule::in(['active', 'disabled'])],
            'priority' => ['sometimes', 'integer', 'min:-10000', 'max:10000'],
            'config' => ['sometimes', 'array'],
        ];
    }

    /** @param array<string, mixed> $data */
    private function resolveProviderTenant(array $data): array
    {
        if (array_key_exists('tenant_id', $data)) {
            $data['tenant_id'] = $data['tenant_id'] === null
                ? null
                : ShortDramaTenant::query()->where('public_id', $data['tenant_id'])->value('id');
        }

        return $data;
    }
}
