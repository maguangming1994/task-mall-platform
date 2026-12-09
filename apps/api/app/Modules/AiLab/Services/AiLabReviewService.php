<?php

namespace App\Modules\AiLab\Services;

use App\Modules\AiLab\Models\AiLabAsset;
use App\Modules\AiLab\Models\AiLabReview;
use App\Modules\AiLab\Models\AiLabTask;
use App\Modules\AiLab\Support\AiLabReviewStatus;

class AiLabReviewService
{
    /** @param list<string> $ruleHits */
    public function createForTask(
        AiLabTask $task,
        ?AiLabAsset $asset,
        string $status,
        array $ruleHits = [],
        string $riskLevel = 'low',
    ): AiLabReview {
        $review = AiLabReview::query()->create([
            'task_id' => $task->id,
            'asset_id' => $asset?->id,
            'status' => $status,
            'risk_level' => $ruleHits !== [] ? 'high' : $riskLevel,
            'rule_hits' => $ruleHits,
            'reviewed_at' => $status === AiLabReviewStatus::PENDING ? null : now(),
        ]);

        $task->review_status = $status;
        $task->save();

        return $review;
    }

    public function decide(AiLabReview $review, int $adminId, string $decision, ?string $reason): void
    {
        $status = $decision === 'approve' ? AiLabReviewStatus::APPROVED : AiLabReviewStatus::REJECTED;
        $review->status = $status;
        $review->reviewer_admin_id = $adminId;
        $review->decision_reason = $reason;
        $review->reviewed_at = now();
        $review->save();

        $task = AiLabTask::query()->find($review->task_id);
        if ($task !== null) {
            $task->review_status = $status;
            $task->save();
        }

        if ($review->asset_id !== null) {
            $asset = AiLabAsset::query()->find($review->asset_id);
            if ($asset !== null) {
                $asset->review_status = $status;
                $asset->visibility = $status === AiLabReviewStatus::APPROVED ? 'public' : 'private';
                $asset->save();
            }
        }
    }
}
