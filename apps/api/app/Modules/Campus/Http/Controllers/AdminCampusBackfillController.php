<?php

namespace App\Modules\Campus\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class AdminCampusBackfillController extends Controller
{
    public function index(): JsonResponse
    {
        $disk = Storage::disk('local');
        $items = collect($disk->files('backfill'))
            ->filter(fn (string $path): bool => str_ends_with($path, '-report.json'))
            ->map(function (string $path) use ($disk): array {
                $batch = basename($path, '-report.json');
                $report = json_decode((string) $disk->get($path), true);

                return $this->present(
                    $batch,
                    is_array($report) ? $report : [],
                    $disk->lastModified($path),
                    $disk->exists("backfill/{$batch}-rollback.json"),
                );
            })
            ->sortByDesc('generated_at')
            ->values()
            ->all();

        return ApiResponse::success(['items' => $items]);
    }

    public function show(string $batch): JsonResponse
    {
        abort_unless(preg_match('/^[0-9A-Za-z._-]{1,80}$/', $batch) === 1, 404);
        $disk = Storage::disk('local');
        $path = "backfill/{$batch}-report.json";
        abort_unless($disk->exists($path), 404, '回填报告不存在。');
        $report = json_decode((string) $disk->get($path), true);
        abort_unless(is_array($report), 422, '回填报告格式无效。');

        return ApiResponse::success($this->present(
            $batch,
            $report,
            $disk->lastModified($path),
            $disk->exists("backfill/{$batch}-rollback.json"),
        ));
    }

    /** @param array<string,mixed> $report */
    private function present(string $batch, array $report, int $modifiedAt, bool $rollbackAvailable): array
    {
        $meta = is_array($report['meta'] ?? null) ? $report['meta'] : [];

        return [
            'batch' => $batch,
            'dry_run' => (bool) ($meta['dry_run'] ?? false),
            'generated_at' => $meta['generated_at'] ?? date(DATE_ATOM, $modifiedAt),
            'only' => $meta['only'] ?? null,
            'rollback_available' => $rollbackAvailable,
            'users' => $report['users'] ?? null,
            'ugc' => $report['ugc'] ?? null,
            'tasks' => $report['tasks'] ?? null,
            'redundant' => $report['redundant'] ?? null,
            'validation' => $report['validation'] ?? ['passed' => true, 'failures' => []],
        ];
    }
}
