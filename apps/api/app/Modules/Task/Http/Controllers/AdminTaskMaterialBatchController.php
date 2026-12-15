<?php

namespace App\Modules\Task\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Task\Models\TaskMaterialAllocation;
use App\Modules\Task\Models\TaskMaterialAsset;
use App\Modules\Task\Models\TaskMaterialBatch;
use App\Modules\Task\Models\TaskMaterialSet;
use App\Modules\Task\Services\TaskMaterialBatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminTaskMaterialBatchController extends Controller
{
    public function index(TaskMaterialBatchService $materials): JsonResponse
    {
        $items = TaskMaterialBatch::query()->latest('id')->get()->map(fn (TaskMaterialBatch $batch) => $materials->present($batch))->values();

        return ApiResponse::success(['items' => $items]);
    }

    public function show(TaskMaterialBatch $taskMaterialBatch, TaskMaterialBatchService $materials): JsonResponse
    {
        return ApiResponse::success($materials->present($taskMaterialBatch, true));
    }

    public function store(Request $request, TaskMaterialBatchService $materials, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'slot_definitions' => ['required', 'array', 'min:1', 'max:9'],
            'slot_definitions.*.key' => ['required', 'string', 'max:40'],
            'slot_definitions.*.label' => ['required', 'string', 'max:20'],
            'release_policy' => ['sometimes', 'nullable', 'in:usage_based,always_release,always_void'],
        ]);
        /** @var AdminUser $admin */ $admin = $request->user();
        $batch = $materials->create($admin, $data['name'], $data['slot_definitions'], $data['release_policy'] ?? null);
        $presented = $materials->present($batch, true);
        $audit->record($admin, 'task.material_batch.create', 'task_material_batch', $batch->public_id, null, $presented);

        return ApiResponse::success($presented, 201);
    }

    public function appendSets(Request $request, TaskMaterialBatch $taskMaterialBatch, TaskMaterialBatchService $materials, AuditLogger $audit): JsonResponse
    {
        $request->validate([
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['required', 'array', 'min:1'],
            'files.*.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp'],
        ]);
        /** @var AdminUser $admin */ $admin = $request->user();
        $before = $materials->present($taskMaterialBatch);
        $created = $materials->appendSets($admin, $taskMaterialBatch, $request->file('files'));
        $after = $materials->present($taskMaterialBatch->fresh(), true);
        $audit->record($admin, 'task.material_batch.upload', 'task_material_batch', $taskMaterialBatch->public_id, $before, ['created_sets' => $created]);

        return ApiResponse::success($after, 201);
    }

    public function replaceAsset(Request $request, TaskMaterialBatch $taskMaterialBatch, TaskMaterialSet $materialSet, string $slotKey, TaskMaterialBatchService $materials, AuditLogger $audit): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp']]);
        /** @var AdminUser $admin */ $admin = $request->user();
        $asset = $materials->replaceAsset($admin, $taskMaterialBatch, $materialSet, $slotKey, $request->file('file'));
        $audit->record($admin, 'task.material_batch.replace', 'task_material_asset', $asset->public_id, null, ['slot_key' => $slotKey]);

        return ApiResponse::success($materials->present($taskMaterialBatch->fresh(), true));
    }

    public function deleteSet(TaskMaterialBatch $taskMaterialBatch, TaskMaterialSet $materialSet, TaskMaterialBatchService $materials, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $admin */ $admin = request()->user();
        $materials->deleteSet($taskMaterialBatch, $materialSet);
        $audit->record($admin, 'task.material_batch.delete_set', 'task_material_batch', $taskMaterialBatch->public_id, null, ['set_no' => $materialSet->set_no]);

        return ApiResponse::success($materials->present($taskMaterialBatch->fresh(), true));
    }

    public function reorderSet(TaskMaterialBatch $taskMaterialBatch, TaskMaterialSet $materialSet, TaskMaterialBatchService $materials): JsonResponse
    {
        $data = request()->validate([
            'slot_keys' => ['required', 'array', 'min:1', 'max:9'],
            'slot_keys.*' => ['string', 'max:40'],
        ]);
        $materials->reorderSet($taskMaterialBatch, $materialSet, $data['slot_keys']);

        return ApiResponse::success($materials->present($taskMaterialBatch->fresh(), true));
    }

    public function export(TaskMaterialBatch $taskMaterialBatch): StreamedResponse
    {
        $slots = collect($taskMaterialBatch->slot_definitions);
        $keys = $slots->pluck('key')->all();
        $filename = 'task-materials-'.$taskMaterialBatch->public_id.'.csv';

        return response()->streamDownload(function () use ($taskMaterialBatch, $slots, $keys): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['set_no', 'slot_status', ...$slots->pluck('label')->all(), 'claim_id', 'user_id', 'allocated_at', 'release_count', 'allocation_status', 'release_trigger']);
            $allocations = TaskMaterialAllocation::query()
                ->whereIn('task_material_set_id', $taskMaterialBatch->sets()->select('id'))
                ->get()
                ->keyBy('task_material_set_id');
            $taskMaterialBatch->sets()->with(['assets.media', 'claim', 'user'])->orderBy('set_no')->chunk(200, function ($sets) use ($output, $keys, $allocations): void {
                foreach ($sets as $set) {
                    $urls = $set->assets->keyBy('slot_key')->map(fn (TaskMaterialAsset $asset) => $asset->media?->deliveryUrl() ?? '')->all();
                    $allocation = $allocations[$set->id] ?? null;
                    fputcsv($output, [
                        $set->set_no,
                        $set->status,
                        ...collect($keys)->map(fn (string $key) => $this->safeCsv((string) ($urls[$key] ?? '')))->all(),
                        $set->claim?->public_id,
                        $set->user?->public_id,
                        $set->allocated_at?->toIso8601String(),
                        $set->release_count,
                        $allocation?->status,
                        $allocation?->release_trigger,
                    ]);
                }
            });
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function safeCsv(string $value): string
    {
        return preg_match('/^[=+\-@]/', $value) ? "'".$value : $value;
    }
}
