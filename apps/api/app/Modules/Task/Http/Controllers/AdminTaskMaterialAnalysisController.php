<?php

namespace App\Modules\Task\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Ai\Models\AiCallLog;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Task\Models\TaskMaterialAnalysisImage;
use App\Modules\Task\Models\TaskMaterialAnalysisJob;
use App\Modules\Task\Services\TaskMaterialAnalysisService;
use App\Modules\Task\Services\TaskMaterialBatchService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminTaskMaterialAnalysisController extends Controller
{
    public function index(TaskMaterialAnalysisService $analysis): JsonResponse
    {
        $items = TaskMaterialAnalysisJob::query()->latest('id')->limit(50)->get()
            ->map(fn (TaskMaterialAnalysisJob $job): array => $analysis->present($job, false))->values();

        return ApiResponse::success(['items' => $items]);
    }

    /**
     * AI token 用量统计：按素材分析任务（job）聚合，方便核算每个任务的成本。
     * 数据来自 ai_call_logs（scene = material_classify，subject_id = 任务 public_id）。
     */
    public function usage(): JsonResponse
    {
        $base = AiCallLog::query()->where('scene', 'material_classify')->where('subject_type', 'task_material_analysis_job');
        $rows = (clone $base)
            ->selectRaw('subject_id, COUNT(*) as calls, COALESCE(SUM(prompt_tokens),0) as prompt_tokens, COALESCE(SUM(completion_tokens),0) as completion_tokens, COALESCE(SUM(cost_micros),0) as cost_micros, COALESCE(AVG(latency_ms),0) as avg_latency_ms, MAX(created_at) as last_at')
            ->groupBy('subject_id')->orderByDesc('last_at')->limit(50)->get();
        $jobs = TaskMaterialAnalysisJob::query()->whereIn('public_id', $rows->pluck('subject_id')->filter())->get()->keyBy('public_id');

        $items = $rows->map(function (AiCallLog $row) use ($jobs): array {
            $job = $jobs->get((string) $row->subject_id);

            return [
                'job_id' => $row->subject_id,
                'job_name' => $job?->name ?? '（已删除任务）',
                'job_status' => $job?->status,
                'image_count' => $job?->images()->count(),
                'calls' => (int) $row->calls,
                'prompt_tokens' => (int) $row->prompt_tokens,
                'completion_tokens' => (int) $row->completion_tokens,
                'total_tokens' => (int) $row->prompt_tokens + (int) $row->completion_tokens,
                'cost_yuan' => round(((int) $row->cost_micros) / 1000000, 4),
                'avg_latency_ms' => (int) $row->avg_latency_ms,
                'last_at' => $row->last_at ? CarbonImmutable::parse((string) $row->last_at)->toIso8601String() : null,
            ];
        })->values();

        $totals = (clone $base)->selectRaw('COUNT(*) as calls, COALESCE(SUM(prompt_tokens),0) as prompt_tokens, COALESCE(SUM(completion_tokens),0) as completion_tokens, COALESCE(SUM(cost_micros),0) as cost_micros')->first();

        return ApiResponse::success([
            'totals' => [
                'calls' => (int) $totals->calls,
                'prompt_tokens' => (int) $totals->prompt_tokens,
                'completion_tokens' => (int) $totals->completion_tokens,
                'total_tokens' => (int) $totals->prompt_tokens + (int) $totals->completion_tokens,
                'cost_yuan' => round(((int) $totals->cost_micros) / 1000000, 4),
            ],
            'items' => $items,
        ]);
    }

    public function show(TaskMaterialAnalysisJob $materialAnalysisJob, TaskMaterialAnalysisService $analysis): JsonResponse
    {
        return ApiResponse::success($analysis->present($materialAnalysisJob));
    }

    public function store(Request $request, TaskMaterialAnalysisService $analysis, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'in:upload,zip,netdisk'],
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'files' => ['required_if:mode,upload', 'array', 'min:1', 'max:200'],
            'files.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp,bmp'],
            'file' => ['required_if:mode,zip', 'file', 'max:102400', 'mimes:zip'],
            'source_url' => ['required_if:mode,netdisk', 'string', 'max:500'],
            'extract_code' => ['sometimes', 'nullable', 'string', 'max:20'],
        ]);
        /** @var AdminUser $admin */ $admin = $request->user();

        $result = match ($data['mode']) {
            'upload' => $analysis->createFromUpload($admin, $data['name'], $request->file('files')),
            'zip' => $analysis->createFromZip($admin, $data['name'], $request->file('file')),
            'netdisk' => $analysis->createFromNetdisk($admin, $data['name'], $data['source_url'], $data['extract_code'] ?? null),
        };

        $presented = ['job' => $analysis->present($result['job']), 'duplicates' => $result['duplicates'], 'skipped' => $result['skipped']];
        $audit->record($admin, 'task.material_analysis.create', 'task_material_analysis_job', $result['job']->public_id, null, [
            'mode' => $data['mode'], 'total_images' => $result['job']->total_images, 'duplicates' => $result['duplicates'],
        ]);

        return ApiResponse::success($presented, 201);
    }

    public function classify(TaskMaterialAnalysisJob $materialAnalysisJob, TaskMaterialAnalysisService $analysis): JsonResponse
    {
        /** @var AdminUser $admin */ $admin = request()->user();
        $job = $analysis->classifyNext($materialAnalysisJob, $admin);

        return ApiResponse::success($analysis->present($job));
    }

    public function updateImage(Request $request, TaskMaterialAnalysisJob $materialAnalysisJob, TaskMaterialAnalysisImage $materialAnalysisImage, TaskMaterialAnalysisService $analysis): JsonResponse
    {
        $data = $request->validate(['label' => ['present', 'nullable', 'string', 'max:20']]);
        $analysis->updateLabel($materialAnalysisJob, $materialAnalysisImage, $data['label']);

        return ApiResponse::success($analysis->present($materialAnalysisJob->fresh()));
    }

    public function apply(Request $request, TaskMaterialAnalysisJob $materialAnalysisJob, TaskMaterialAnalysisService $analysis, TaskMaterialBatchService $batches, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'release_policy' => ['sometimes', 'nullable', 'in:usage_based,always_release,always_void'],
            'slots' => ['required', 'array', 'min:1', 'max:9'],
            'slots.*.label' => ['required', 'string', 'max:20'],
            'slots.*.source_label' => ['sometimes', 'nullable', 'string', 'max:20'],
        ]);
        /** @var AdminUser $admin */ $admin = $request->user();
        $batch = $analysis->apply(
            $admin,
            $materialAnalysisJob,
            $data['name'],
            $data['release_policy'] ?? 'usage_based',
            $data['slots'],
        );
        $audit->record($admin, 'task.material_analysis.apply', 'task_material_batch', $batch->public_id, null, [
            'job' => $materialAnalysisJob->public_id, 'set_count' => $batch->set_count,
        ]);

        return ApiResponse::success([
            'job' => $analysis->present($materialAnalysisJob->fresh(), false),
            'batch' => $batches->present($batch, true),
        ], 201);
    }
}
