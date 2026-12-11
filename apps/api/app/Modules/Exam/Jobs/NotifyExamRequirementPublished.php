<?php

namespace App\Modules\Exam\Jobs;

use App\Models\User;
use App\Modules\Exam\Models\ExamQualification;
use App\Modules\Exam\Models\ExamRequirement;
use App\Modules\Notification\Services\NotificationBusinessEventService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * 新增/重新发布的培训考核规则需要主动通知覆盖范围内的用户，
 * 否则用户只能等到接单失败时才发现多了一道学习与考试门槛。
 * 规则可能覆盖整个平台，因此放到队列里分批写入，避免阻塞后台保存。
 */
class NotifyExamRequirementPublished implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public readonly int $requirementId) {}

    public function handle(NotificationBusinessEventService $events): void
    {
        $requirement = ExamRequirement::query()->with(['paper', 'course', 'materials'])->find($this->requirementId);
        if ($requirement === null || $requirement->status !== ExamRequirement::STATUS_PUBLISHED) {
            return;
        }

        $materialSummary = $requirement->course !== null
            ? '课程包《'.$requirement->course->title.'》全部 '.$requirement->materials->count().' 个课时'
            : $requirement->materials->count().' 份学习资料';
        $qualifiedUserIds = ExamQualification::query()
            ->where('requirement_id', $requirement->id)
            ->pluck('user_id')
            ->all();
        $variables = [
            'requirement_title' => $requirement->title,
            'requirement_id' => $requirement->public_id,
            'material_summary' => $materialSummary,
            'pass_score' => (string) ($requirement->paper?->pass_score ?? 60),
            'status_text' => '已生效',
            'review_note' => '请及时完成学习与考试，避免影响接单。',
            'occurred_at' => now()->format('Y-m-d H:i'),
        ];

        User::query()
            ->where('status', 'active')
            ->when($requirement->campus_id !== null, fn ($query) => $query->where('campus_id', $requirement->campus_id))
            ->when($qualifiedUserIds !== [], fn ($query) => $query->whereNotIn('id', $qualifiedUserIds))
            ->select('id', 'public_id')
            ->chunkById(200, function ($users) use ($events, $requirement, $variables): void {
                foreach ($users as $user) {
                    $events->record(
                        $user,
                        'exam_requirement_published',
                        $variables,
                        'exam-requirement:'.$requirement->public_id.':published',
                        ['requirement_id' => $requirement->public_id],
                    );
                }
            });
    }
}
