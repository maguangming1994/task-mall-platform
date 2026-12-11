<?php

namespace App\Modules\Exam\Services;

use App\Models\User;
use App\Modules\Exam\Models\ExamQualification;
use App\Modules\Exam\Models\ExamRequirement;
use App\Modules\Operations\Services\ModuleGateService;
use Illuminate\Validation\ValidationException;

class ExamEligibilityService
{
    /** @var array<string, array<string, mixed>> */
    private array $memo = [];

    public function __construct(private readonly ModuleGateService $modules) {}

    /**
     * 判断用户是否具备某任务分类的接单资格。
     *
     * @return array{required: bool, passed: bool, requirement_id: ?string, title: ?string, message: ?string, course_title: ?string, lesson_count: int, paper_title: ?string, pass_score: ?int}
     */
    public function check(?User $user, string $category, ?int $campusId = null): array
    {
        $notRequired = [
            'required' => false, 'passed' => true, 'requirement_id' => null, 'title' => null, 'message' => null,
            'course_title' => null, 'lesson_count' => 0, 'paper_title' => null, 'pass_score' => null,
        ];
        if ($user === null || $category === '') {
            return $notRequired;
        }
        if (! $this->modules->effectiveForRequest(request(), 'module_exam')) {
            return $notRequired;
        }

        $key = $user->id.'|'.$category.'|'.($campusId ?? $user->campus_id ?? 'null');
        if (isset($this->memo[$key])) {
            return $this->memo[$key];
        }

        $requirement = ExamRequirement::query()
            ->with(['course', 'paper'])
            ->where('category', $category)
            ->where('status', ExamRequirement::STATUS_PUBLISHED)
            ->where(function ($query) use ($user, $campusId): void {
                $query->whereNull('campus_id');
                $campus = $campusId ?? $user->campus_id;
                if ($campus !== null) {
                    $query->orWhere('campus_id', $campus);
                }
            })
            ->orderByRaw('campus_id IS NULL')
            ->orderBy('id')
            ->first();

        if ($requirement === null) {
            return $this->memo[$key] = $notRequired;
        }

        $qualification = ExamQualification::query()
            ->where('user_id', $user->id)
            ->where('requirement_id', $requirement->id)
            ->first();
        $passed = $qualification !== null
            && $qualification->status === ExamQualification::STATUS_VALID
            && ($qualification->expires_at === null || $qualification->expires_at->isFuture());
        $courseTitle = $requirement->course?->title;

        return $this->memo[$key] = [
            'required' => true,
            'passed' => $passed,
            'requirement_id' => $requirement->public_id,
            'title' => $requirement->title,
            'course_title' => $courseTitle,
            'lesson_count' => (int) ($requirement->course->lesson_count ?? 0),
            'paper_title' => $requirement->paper?->title,
            'pass_score' => $requirement->paper?->pass_score,
            'message' => $passed
                ? null
                : ($courseTitle !== null
                    ? "需先学完课程包《{$courseTitle}》全部 ".(int) $requirement->course->lesson_count." 个课时，并通过「{$requirement->title}」考试后才能接单。"
                    : "该分类任务需先完成《{$requirement->title}》的学习并通过考试，合格后才能接单。"),
        ];
    }

    public function assertQualified(User $user, string $category, ?int $campusId = null): void
    {
        $result = $this->check($user, $category, $campusId);
        if ($result['required'] && ! $result['passed']) {
            throw ValidationException::withMessages(['exam' => [$result['message']]]);
        }
    }
}
