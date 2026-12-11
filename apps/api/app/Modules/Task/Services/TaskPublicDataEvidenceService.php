<?php

namespace App\Modules\Task\Services;

use App\Modules\Task\Jobs\CollectTaskPublicData;
use App\Modules\Task\Jobs\RecognizeTaskPublicDataScreenshot;
use App\Modules\Task\Models\TaskClaim;
use App\Modules\Task\Models\TaskPublicDataEvidence;
use App\Modules\Task\Models\TaskSubmission;
use App\Modules\Task\Support\PublicDataMetric;
use App\Modules\Upload\Models\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class TaskPublicDataEvidenceService
{
    public function __construct(
        private readonly XiaohongshuPublicDataCollector $collector,
        private readonly TaskPublicScreenshotOcrService $ocr,
        private readonly TaskPublicDataCollectorGuard $collectorGuard,
        private readonly TaskPublicDataCollectorModeService $collectorMode,
    ) {}

    public function enabled(TaskClaim $claim): bool
    {
        return (bool) data_get($claim->task_snapshot, 'public_data_verification.enabled', false);
    }

    /** @return array{array<string,mixed>,array<int,string>} */
    public function prepareSubmission(TaskClaim $claim, array $content, array $fileIds): array
    {
        if (! $this->enabled($claim)) {
            unset($content['public_data']);

            return [$content, $fileIds];
        }
        $publicData = is_array($content['public_data'] ?? null) ? $content['public_data'] : [];
        $url = trim((string) ($publicData['url'] ?? ''));
        $screenshotId = trim((string) ($publicData['screenshot_file_id'] ?? ''));
        $errors = [];
        if ($url === '') {
            $errors['public_data.url'] = ['请填写小红书笔记长链接或短链接。'];
        } else {
            $this->collector->validateSubmissionUrl($url);
        }
        if (strlen($screenshotId) !== 26) {
            $errors['public_data.screenshot_file_id'] = ['请上传一张公开页面截图。'];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $content['public_data'] = ['url' => $url, 'screenshot_file_id' => $screenshotId];

        return [$content, array_values(array_unique([...$fileIds, $screenshotId]))];
    }

    public function createForSubmission(TaskSubmission $submission): TaskPublicDataEvidence
    {
        $publicData = $submission->content_snapshot['public_data'];
        $thresholds = $submission->claim?->task_snapshot['public_data_verification'] ?? [];

        return TaskPublicDataEvidence::query()->firstOrCreate(
            ['task_submission_id' => $submission->id],
            [
                'original_url' => $publicData['url'],
                'screenshot_file_id' => $publicData['screenshot_file_id'],
                'threshold_snapshot' => [
                    'relative_threshold_percent' => (float) ($thresholds['relative_threshold_percent'] ?? 20),
                    'absolute_threshold' => (int) ($thresholds['absolute_threshold'] ?? 10),
                ],
            ],
        );
    }

    public function dispatchForSubmission(TaskSubmission $submission): void
    {
        $evidence = $submission->publicDataEvidence()->first();
        if ($evidence === null) {
            return;
        }
        if (! $this->collectorMode->isLocalAgent()) {
            CollectTaskPublicData::dispatch($evidence->id);
        }
        RecognizeTaskPublicDataScreenshot::dispatch($evidence->id);
    }

    public function collectLink(int $evidenceId): void
    {
        $evidence = TaskPublicDataEvidence::query()->with('submission:id,user_id')->find($evidenceId);
        if ($evidence === null || in_array($evidence->link_status, ['succeeded', 'failed', 'unavailable'], true)) {
            return;
        }
        // 本地 Agent 模式下，任务留给 Agent 主动领取，线上队列不再访问小红书。
        if ($this->collectorMode->isLocalAgent()) {
            return;
        }
        if (! $this->collector->enabled()) {
            $evidence->update([
                'link_status' => 'unavailable', 'link_error' => '未启用公开链接采集服务。',
                'link_started_at' => now(), 'link_finished_at' => now(),
            ]);
            $this->compare($evidenceId);

            return;
        }
        $blockedReason = $this->collectorGuard->acquire((int) ($evidence->submission?->user_id ?? 0));
        if ($blockedReason !== null) {
            $evidence->update([
                'link_status' => 'failed', 'link_error' => $blockedReason,
                'link_started_at' => now(), 'link_finished_at' => now(),
            ]);
            $this->compare($evidenceId);

            return;
        }
        $evidence->update(['link_status' => 'running', 'link_error' => null, 'link_started_at' => now()]);
        try {
            $result = $this->collector->collect($evidence->original_url);
            $this->collectorGuard->recordSuccess();
        } catch (Throwable $exception) {
            $this->collectorGuard->recordFailure();
            $evidence->update([
                'link_status' => 'failed', 'link_error' => mb_substr($exception->getMessage(), 0, 500), 'link_finished_at' => now(),
            ]);
            $this->compare($evidenceId);

            return;
        }
        $evidence->update([
            'link_status' => 'succeeded', 'normalized_url' => $result['normalized_url'], 'note_id' => $result['note_id'],
            'link_metrics' => $result['metrics'], 'link_raw_metrics' => $result['raw_metrics'], 'link_finished_at' => now(),
        ]);
        $this->compare($evidenceId);
    }

    public function recognizeScreenshot(int $evidenceId): void
    {
        $evidence = TaskPublicDataEvidence::query()->find($evidenceId);
        if ($evidence === null || in_array($evidence->ocr_status, ['succeeded', 'failed', 'unavailable'], true)) {
            return;
        }
        if (! $this->ocr->enabled()) {
            $evidence->update([
                'ocr_status' => 'unavailable', 'ocr_error' => '未配置多模态 OCR 服务。',
                'ocr_started_at' => now(), 'ocr_finished_at' => now(),
            ]);
            $this->compare($evidenceId);

            return;
        }
        $evidence->update(['ocr_status' => 'running', 'ocr_error' => null, 'ocr_started_at' => now()]);
        try {
            $file = UploadedFile::query()->where('public_id', $evidence->screenshot_file_id)->firstOrFail();
            $result = $this->ocr->recognize($file);
            $evidence->update([
                'ocr_status' => 'succeeded', 'ocr_metrics' => $result['metrics'], 'ocr_raw_metrics' => $result['raw_metrics'],
                'ocr_text' => $result['text'], 'ocr_finished_at' => now(),
            ]);
        } catch (Throwable $exception) {
            $evidence->update([
                'ocr_status' => 'failed', 'ocr_error' => mb_substr($exception->getMessage(), 0, 500), 'ocr_finished_at' => now(),
            ]);
        }
        $this->compare($evidenceId);
    }

    public function compare(int $evidenceId): ?TaskPublicDataEvidence
    {
        return DB::transaction(function () use ($evidenceId): ?TaskPublicDataEvidence {
            $evidence = TaskPublicDataEvidence::query()->lockForUpdate()->find($evidenceId);
            if ($evidence === null) {
                return null;
            }
            $link = PublicDataMetric::normalize($evidence->link_metrics ?? []);
            $ocr = PublicDataMetric::normalize($evidence->ocr_metrics ?? []);
            $hasLink = $evidence->link_status === 'succeeded' && $link !== [];
            $hasOcr = $evidence->ocr_status === 'succeeded' && $ocr !== [];
            $linkTerminal = in_array($evidence->link_status, ['succeeded', 'failed', 'unavailable'], true);
            $ocrTerminal = in_array($evidence->ocr_status, ['succeeded', 'failed', 'unavailable'], true);
            $sourceState = match (true) {
                $hasLink && $hasOcr => 'dual_source',
                $hasLink => 'link_only',
                $hasOcr => 'ocr_only',
                $linkTerminal && $ocrTerminal => 'unavailable',
                default => 'pending',
            };
            $relativeThreshold = (float) ($evidence->threshold_snapshot['relative_threshold_percent'] ?? 20);
            $absoluteThreshold = (int) ($evidence->threshold_snapshot['absolute_threshold'] ?? 10);
            $comparisons = [];
            $warnings = 0;
            foreach (PublicDataMetric::KEYS as $metric) {
                $linkValue = $link[$metric] ?? null;
                $ocrValue = $ocr[$metric] ?? null;
                $dualValues = $sourceState === 'dual_source' && $linkValue !== null && $ocrValue !== null;
                $absolute = $dualValues ? abs($linkValue - $ocrValue) : null;
                $relative = null;
                $warning = false;
                if ($dualValues) {
                    $denominator = max(abs($linkValue), abs($ocrValue));
                    $relative = $denominator === 0 ? 0.0 : round($absolute / $denominator * 100, 2);
                    $warning = $relative >= $relativeThreshold && $absolute >= $absoluteThreshold;
                    $warnings += $warning ? 1 : 0;
                }
                $comparisons[$metric] = [
                    'link_value' => $linkValue, 'ocr_value' => $ocrValue,
                    'absolute_difference' => $absolute, 'relative_difference_percent' => $relative,
                    'status' => $dualValues ? 'compared' : 'missing_source', 'warning' => $warning,
                ];
            }
            $evidence->update([
                'source_state' => $sourceState, 'comparisons' => $comparisons, 'warning_count' => $warnings,
                'compared_at' => $linkTerminal && $ocrTerminal ? now() : null,
            ]);

            return $evidence->fresh();
        });
    }

    /** @return array<string,mixed>|null */
    public function presentForSubmission(TaskSubmission $submission): ?array
    {
        $submission->loadMissing('publicDataEvidence');
        $evidence = $submission->publicDataEvidence;

        return $evidence === null ? null : $this->present($evidence);
    }

    /** @return array<string,mixed> */
    public function present(TaskPublicDataEvidence $evidence): array
    {
        return [
            'id' => $evidence->public_id,
            'original_url' => $evidence->original_url,
            'normalized_url' => $evidence->normalized_url,
            'note_id' => $evidence->note_id,
            'screenshot_file_id' => $evidence->screenshot_file_id,
            'threshold_snapshot' => $evidence->threshold_snapshot,
            'link' => [
                'status' => $evidence->link_status,
                'metrics' => PublicDataMetric::withNulls($evidence->link_metrics),
                'raw_metrics' => $evidence->link_raw_metrics ?? [],
                'error' => $evidence->link_error,
                'started_at' => $evidence->link_started_at?->toIso8601String(),
                'finished_at' => $evidence->link_finished_at?->toIso8601String(),
            ],
            'ocr' => [
                'status' => $evidence->ocr_status,
                'metrics' => PublicDataMetric::withNulls($evidence->ocr_metrics),
                'raw_metrics' => $evidence->ocr_raw_metrics ?? [],
                'error' => $evidence->ocr_error,
                'started_at' => $evidence->ocr_started_at?->toIso8601String(),
                'finished_at' => $evidence->ocr_finished_at?->toIso8601String(),
            ],
            'ocr_text' => $evidence->ocr_text,
            'source_state' => $evidence->source_state,
            'comparisons' => $evidence->comparisons ?? [],
            'warning_count' => $evidence->warning_count,
            'compared_at' => $evidence->compared_at?->toIso8601String(),
            'created_at' => $evidence->created_at?->toIso8601String(),
        ];
    }
}
