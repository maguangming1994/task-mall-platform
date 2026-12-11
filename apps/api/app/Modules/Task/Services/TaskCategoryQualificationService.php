<?php

namespace App\Modules\Task\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseLesson;
use App\Modules\Exam\Models\ExamPaper;
use App\Modules\Exam\Models\ExamRequirement;
use App\Modules\Exam\Services\ExamAdminService;
use Illuminate\Validation\ValidationException;

/**
 * 任务分类的接单门槛配置：可选关联课程包与试题。
 * 未关联的分类不受影响；关联后该分类的任务必须先学完课程并通过考试才能领取。
 */
class TaskCategoryQualificationService
{
    public function __construct(private readonly ExamAdminService $exams) {}

    /** @return array<string,string> */
    public static function categories(): array
    {
        return ExamAdminService::CATEGORIES;
    }

    /** @return array{items: array<int,array<string,mixed>>} */
    public function index(?int $campusId): array
    {
        $requirements = ExamRequirement::query()
            ->with(['paper', 'course'])
            ->withCount(['materials', 'validQualifications'])
            ->whereIn('category', array_keys(self::categories()))
            ->where(function ($query) use ($campusId): void {
                // 平台规则（campus_id 为空）对所有校区生效，校区管理员可见但不可删除。
                $query->whereNull('campus_id');
                if ($campusId !== null) {
                    $query->orWhere('campus_id', $campusId);
                }
            })
            // 校区规则覆盖平台规则：按分类取最后一条，因此平台规则先排、校区规则后排。
            ->orderByRaw('campus_id IS NULL DESC')
            ->orderBy('id')
            ->get()
            ->keyBy('category');

        $items = collect(self::categories())->map(function (string $label, string $category) use ($requirements): array {
            $requirement = $requirements->get($category);

            return [
                'category' => $category,
                'label' => $label,
                'requirement' => $requirement === null ? null : [
                    'id' => $requirement->public_id,
                    'title' => $requirement->title,
                    'status' => $requirement->status,
                    'scope' => $requirement->campus_id === null ? 'platform' : 'campus',
                    'course' => $requirement->course === null ? null : [
                        'id' => $requirement->course->public_id,
                        'title' => $requirement->course->title,
                        'lesson_count' => $requirement->course->lesson_count,
                        'status' => $requirement->course->status,
                    ],
                    'paper' => $requirement->paper === null ? null : [
                        'id' => $requirement->paper->public_id,
                        'title' => $requirement->paper->title,
                        'pass_score' => $requirement->paper->pass_score,
                        'question_count' => $requirement->paper->questions()->count(),
                        'status' => $requirement->paper->status,
                    ],
                    'material_count' => (int) $requirement->materials_count,
                    'qualified_count' => (int) $requirement->valid_qualifications_count,
                    'validity_days' => $requirement->validity_days,
                    'updated_at' => $requirement->updated_at?->toIso8601String(),
                ],
            ];
        })->values();

        return ['items' => $items->all()];
    }

    /** @return array{courses: array<int,array<string,mixed>>, papers: array<int,array<string,mixed>>} */
    public function options(string $keyword = ''): array
    {
        $courses = Course::query()
            ->where('status', Course::STATUS_PUBLISHED)
            ->where('lesson_count', '>', 0)
            ->when($keyword !== '', fn ($query) => $query->where('title', 'like', '%'.$keyword.'%'))
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (Course $course): array => [
                'id' => $course->public_id,
                'title' => $course->title,
                'lesson_count' => $course->lesson_count,
                'cover' => $course->cover,
            ])
            ->values();

        $papers = ExamPaper::query()
            ->withCount('questions')
            ->where('status', ExamPaper::STATUS_PUBLISHED)
            ->when($keyword !== '', fn ($query) => $query->where('title', 'like', '%'.$keyword.'%'))
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (ExamPaper $paper): array => [
                'id' => $paper->public_id,
                'title' => $paper->title,
                'pass_score' => $paper->pass_score,
                'question_count' => (int) $paper->questions_count,
            ])
            ->values();

        return ['courses' => $courses->all(), 'papers' => $papers->all()];
    }

    /** @return array<string,mixed> */
    public function save(AdminUser $admin, string $category, ?int $campusId, string $courseId, string $paperId, ?int $validityDays): array
    {
        $categories = self::categories();
        if (! isset($categories[$category])) {
            throw ValidationException::withMessages(['category' => ['不支持的任务分类。']]);
        }
        $course = Course::query()->where('public_id', $courseId)->first();
        if ($course === null || $course->status !== Course::STATUS_PUBLISHED) {
            throw ValidationException::withMessages(['course_id' => ['请选择已发布的课程包。']]);
        }
        $lessons = CourseLesson::query()
            ->whereHas('chapter', fn ($query) => $query->where('course_id', $course->id))
            ->orderBy('chapter_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        if ($lessons->isEmpty()) {
            throw ValidationException::withMessages(['course_id' => ['该课程包还没有课时，无法作为学习资料。']]);
        }
        $paper = ExamPaper::query()->where('public_id', $paperId)->first();
        if ($paper === null) {
            throw ValidationException::withMessages(['paper_id' => ['选择的试卷不存在。']]);
        }
        if ($paper->status !== ExamPaper::STATUS_PUBLISHED) {
            throw ValidationException::withMessages(['paper_id' => ['请选择已发布的试卷作为考试题。']]);
        }

        $existing = ExamRequirement::query()->where('category', $category)->where('campus_id', $campusId)->first();
        // 复用已有课时资料，避免管理员调整配置时清空用户的学习进度。
        $existingMaterials = $existing === null
            ? collect()
            : $existing->materials()->whereNotNull('course_lesson_id')->get()->keyBy('course_lesson_id');
        $data = [
            'category' => $category,
            'campus_id' => $campusId,
            'title' => $categories[$category].'接单培训',
            'description' => '完成课程包《'.$course->title.'》全部课时学习并通过考试后方可领取该分类任务。',
            'paper_id' => $paper->public_id,
            'course_id' => $course->public_id,
            'material_mode' => ExamRequirement::MATERIAL_MODE_COURSE,
            'require_materials' => true,
            'validity_days' => $validityDays,
            'status' => ExamRequirement::STATUS_PUBLISHED,
            'sort_order' => (int) ($existing?->sort_order ?? 0),
            'materials' => $lessons->map(fn ($lesson): array => array_filter([
                'id' => $existingMaterials->get($lesson->id)?->public_id,
                'type' => 'course_lesson',
                'course_lesson_id' => $lesson->id,
            ], fn ($value) => $value !== null))->all(),
        ];

        if ($existing === null) {
            $this->exams->storeRequirement($admin, $data);
        } else {
            $this->exams->updateRequirement($existing, $data);
        }

        return $this->item($category, $campusId);
    }

    public function delete(string $category, ?int $campusId): void
    {
        $requirement = ExamRequirement::query()->where('category', $category)->where('campus_id', $campusId)->first();
        if ($requirement !== null) {
            $this->exams->destroyRequirement($requirement);
        }
    }

    /** @return array<string,mixed> */
    private function item(string $category, ?int $campusId): array
    {
        foreach ($this->index($campusId)['items'] as $item) {
            if ($item['category'] === $category) {
                return $item;
            }
        }

        return ['category' => $category, 'label' => self::categories()[$category] ?? $category, 'requirement' => null];
    }
}
