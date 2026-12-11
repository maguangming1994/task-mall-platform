<?php

namespace App\Modules\Exam\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseLesson;
use App\Modules\Exam\Jobs\NotifyExamRequirementPublished;
use App\Modules\Exam\Models\ExamAttempt;
use App\Modules\Exam\Models\ExamMaterial;
use App\Modules\Exam\Models\ExamPaper;
use App\Modules\Exam\Models\ExamPaperQuestion;
use App\Modules\Exam\Models\ExamQualification;
use App\Modules\Exam\Models\ExamQuestion;
use App\Modules\Exam\Models\ExamRequirement;
use App\Modules\Notification\Services\NotificationBusinessEventService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExamAdminService
{
    public function __construct(private readonly NotificationBusinessEventService $events) {}

    /** @var array<string, string> */
    public const CATEGORIES = [
        'onboarding' => '新手',
        'daily' => '日常',
        'community' => '社区',
        'commerce' => '二手闲置',
        'research' => '问卷调研',
        'campaign' => '活动',
        'errand' => '跑腿代办',
        'study' => '学习助力',
        'skill' => '技能服务',
        'lost_found' => '失物招领',
        'teamup' => '组队拼单',
    ];

    /** @return array<string, mixed> */
    public function meta(): array
    {
        return [
            'categories' => collect(self::CATEGORIES)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values(),
            'question_types' => [
                ['value' => ExamQuestion::TYPE_SINGLE, 'label' => '单选题'],
                ['value' => ExamQuestion::TYPE_JUDGE, 'label' => '判断题'],
                ['value' => ExamQuestion::TYPE_FILL, 'label' => '填空题'],
            ],
            'material_modes' => [
                ['value' => ExamRequirement::MATERIAL_MODE_COURSE, 'label' => '课程课时（检测播放/浏览进度）'],
                ['value' => ExamRequirement::MATERIAL_MODE_CUSTOM, 'label' => '后台图文资料'],
                ['value' => ExamRequirement::MATERIAL_MODE_MIXED, 'label' => '课程课时 + 图文资料'],
            ],
            'counts' => [
                'questions' => ExamQuestion::query()->count(),
                'papers' => ExamPaper::query()->count(),
                'requirements' => ExamRequirement::query()->count(),
            ],
        ];
    }

    /** @param array<string, mixed> $filters @return array<string, mixed> */
    public function questions(array $filters): array
    {
        $query = ExamQuestion::query()->latest('id');
        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['category'])) {
            $query->where('category', $filters['category']);
        }
        if (! empty($filters['keyword'])) {
            $query->where('stem', 'like', '%'.$filters['keyword'].'%');
        }
        $total = (clone $query)->count();
        $page = max(1, (int) ($filters['page'] ?? 1));
        $size = min(100, max(1, (int) ($filters['page_size'] ?? 20)));
        $items = $query->forPage($page, $size)->get()->map(fn (ExamQuestion $question) => $this->presentQuestion($question))->values();

        return [
            'items' => $items,
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total],
        ];
    }

    /** @param array<string, mixed> $data */
    public function storeQuestion(AdminUser $admin, array $data): ExamQuestion
    {
        $question = new ExamQuestion;
        $this->fillQuestion($question, $data);
        $question->created_by_admin_id = $admin->id;
        $question->save();

        return $question->fresh();
    }

    /** @param array<string, mixed> $data */
    public function updateQuestion(ExamQuestion $question, array $data): ExamQuestion
    {
        $this->fillQuestion($question, $data);
        $contentChanged = $question->isDirty(['type', 'stem', 'options', 'answer']);
        $question->save();

        // 题干或答案被修改后，旧资格不再代表当前题库内容，需要用户重新考试。
        if ($contentChanged) {
            $this->invalidateQualificationsForQuestion($question);
        }

        return $question->fresh();
    }

    public function destroyQuestion(ExamQuestion $question): void
    {
        // 先查引用再删除存在竞态：并发把题目加入试卷会留下引用已删题目的空壳组卷，
        // 因此放进事务并对题目行加锁，让组卷与该删除互斥。
        DB::transaction(function () use ($question): void {
            $locked = ExamQuestion::query()->whereKey($question->getKey())->lockForUpdate()->first();
            if ($locked === null) {
                throw ValidationException::withMessages(['question' => ['该试题已被删除。']]);
            }
            if (ExamPaperQuestion::query()->where('question_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['question' => ['该试题已被试卷引用，请先从试卷中移除。']]);
            }
            $locked->delete();
        });
    }

    /** @param array<string, mixed> $filters @return array<string, mixed> */
    public function papers(array $filters): array
    {
        $query = ExamPaper::query()->withCount('questions')->latest('id');
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['keyword'])) {
            $query->where('title', 'like', '%'.$filters['keyword'].'%');
        }
        $items = $query->get()->map(fn (ExamPaper $paper) => $this->presentPaperSummary($paper))->values();

        return ['items' => $items];
    }

    /** @param array<string, mixed> $data */
    public function storePaper(AdminUser $admin, array $data): ExamPaper
    {
        return DB::transaction(function () use ($admin, $data): ExamPaper {
            $paper = ExamPaper::query()->create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'pass_score' => (int) $data['pass_score'],
                'max_attempts' => (int) $data['max_attempts'],
                'duration_minutes' => (int) $data['duration_minutes'],
                'status' => $data['status'] ?? ExamPaper::STATUS_DRAFT,
                'created_by_admin_id' => $admin->id,
            ]);
            $this->syncPaperQuestions($paper, $data['questions'] ?? []);

            return $paper->fresh(['questions.question']);
        });
    }

    /** @param array<string, mixed> $data */
    public function updatePaper(ExamPaper $paper, array $data): ExamPaper
    {
        return DB::transaction(function () use ($paper, $data): ExamPaper {
            $status = $data['status'] ?? $paper->status;
            // 试卷下线后考核规则将无法出题，必须先解除已发布规则的绑定。
            if ($paper->status === ExamPaper::STATUS_PUBLISHED && $status !== ExamPaper::STATUS_PUBLISHED) {
                $this->assertPaperNotReferenced($paper);
            }
            $before = [
                'pass_score' => (int) $paper->pass_score,
                'questions' => $this->paperQuestionSignature($paper),
            ];
            $paper->fill([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'pass_score' => (int) $data['pass_score'],
                'max_attempts' => (int) $data['max_attempts'],
                'duration_minutes' => (int) $data['duration_minutes'],
                'status' => $status,
            ])->save();
            $this->syncPaperQuestions($paper, $data['questions'] ?? []);

            $after = [
                'pass_score' => (int) $paper->fresh()->pass_score,
                'questions' => $this->paperQuestionSignature($paper),
            ];
            // 已发布试卷的题目、分值或及格线变化后，旧资格必须重新考试才能获得。
            if ($paper->status === ExamPaper::STATUS_PUBLISHED && $before !== $after) {
                $this->invalidateQualificationsForPaper($paper);
            }

            return $paper->fresh(['questions.question']);
        });
    }

    public function destroyPaper(ExamPaper $paper): void
    {
        if ($paper->requirements()->exists()) {
            throw ValidationException::withMessages(['paper' => ['该试卷已被考核规则引用，请先解除绑定。']]);
        }
        $paper->delete();
    }

    private function assertPaperNotReferenced(ExamPaper $paper): void
    {
        if (ExamRequirement::query()->where('paper_id', $paper->id)->where('status', ExamRequirement::STATUS_PUBLISHED)->exists()) {
            throw ValidationException::withMessages(['paper' => ['该试卷正被已发布的考核规则使用，请先解除关联或停用规则。']]);
        }
    }

    /** @return array<string, mixed> */
    public function presentPaper(ExamPaper $paper): array
    {
        $paper->load(['questions.question']);

        return [
            ...$this->presentPaperSummary($paper),
            'questions' => $paper->questions->map(fn (ExamPaperQuestion $item): array => [
                'id' => $item->question?->public_id,
                'score' => $item->score,
                'sort_order' => $item->sort_order,
                'question' => $item->question ? $this->presentQuestion($item->question) : null,
            ])->values(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, int>|null  $campusScopeIds
     * @return array<string, mixed>
     */
    public function requirements(array $filters, ?array $campusScopeIds = null): array
    {
        $query = ExamRequirement::query()->with(['paper', 'course', 'materials'])->withCount('validQualifications')->latest('id');
        if ($campusScopeIds !== null) {
            // 全平台规则对所有校区可见，校区管理员另外能看到本校区规则。
            $query->where(fn ($builder) => $builder->whereNull('campus_id')->orWhereIn('campus_id', $campusScopeIds));
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['category'])) {
            $query->where('category', $filters['category']);
        }
        $items = $query->get()->map(fn (ExamRequirement $requirement) => $this->presentRequirementSummary($requirement))->values();

        return ['items' => $items];
    }

    /** @return array<string, mixed> */
    public function presentRequirement(ExamRequirement $requirement): array
    {
        $requirement->load(['paper', 'course', 'materials']);

        return [
            ...$this->presentRequirementSummary($requirement),
            'materials' => $requirement->materials->map(fn (ExamMaterial $material): array => [
                'id' => $material->public_id,
                'type' => $material->type,
                'course_lesson_id' => $material->course_lesson_id,
                'title' => $material->title,
                'content' => $material->content,
                'media_url' => $material->media_url,
                'cover_url' => $material->cover_url,
                'duration_seconds' => $material->duration_seconds,
                'sort_order' => $material->sort_order,
            ])->values(),
        ];
    }

    /** @param array<string, mixed> $data */
    public function storeRequirement(AdminUser $admin, array $data): ExamRequirement
    {
        return DB::transaction(function () use ($admin, $data): ExamRequirement {
            $this->assertRequirementUnique($data['category'], $data['campus_id'] ?? null);
            $paper = $this->resolvePaper($data['paper_id']);
            $course = $this->resolveCourse($data['course_id'] ?? null);
            $mode = $data['material_mode'] ?? ExamRequirement::MATERIAL_MODE_COURSE;
            $materials = $this->courseBoundMaterials(null, $course, $mode, $data['materials'] ?? []);
            $this->assertRequirementConsistency($data, $paper, $materials);

            $requirement = ExamRequirement::query()->create([
                'category' => $data['category'],
                'campus_id' => $data['campus_id'] ?? null,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'paper_id' => $paper->id,
                'course_id' => $course?->id,
                'material_mode' => $mode,
                'require_materials' => (bool) ($data['require_materials'] ?? true),
                'validity_days' => $data['validity_days'] ?? null,
                'status' => $data['status'] ?? ExamRequirement::STATUS_DRAFT,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'created_by_admin_id' => $admin->id,
            ]);
            $this->syncMaterials($requirement, $materials);
            $this->notifyRequirementPublishedIfNeeded($requirement, null);

            return $requirement->fresh(['paper', 'materials']);
        });
    }

    /** @param array<string, mixed> $data */
    public function updateRequirement(ExamRequirement $requirement, array $data): ExamRequirement
    {
        return DB::transaction(function () use ($requirement, $data): ExamRequirement {
            $this->assertRequirementUnique($data['category'], $data['campus_id'] ?? null, $requirement->id);
            $paper = $this->resolvePaper($data['paper_id']);
            // 未显式提交 course_id 时沿用原有课程包，保证课时资料仍按课程包全部课时补齐。
            $course = array_key_exists('course_id', $data)
                ? $this->resolveCourse($data['course_id'])
                : ($requirement->course_id !== null ? Course::query()->find($requirement->course_id) : null);
            $mode = $data['material_mode'] ?? $requirement->material_mode;
            $materials = $this->courseBoundMaterials($requirement, $course, $mode, $data['materials'] ?? []);
            $this->assertRequirementConsistency($data, $paper, $materials);

            $previous = [
                'paper_id' => $requirement->paper_id,
                'course_id' => $requirement->course_id,
                'lessons' => $this->lessonMaterialIds($requirement),
                'materials' => $this->materialFingerprint($requirement),
                'category' => $requirement->category,
                'campus_id' => $requirement->campus_id,
                'require_materials' => (bool) $requirement->require_materials,
                'status' => $requirement->status,
            ];

            $requirement->fill([
                'category' => $data['category'],
                'campus_id' => $data['campus_id'] ?? null,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'paper_id' => $paper->id,
                'course_id' => array_key_exists('course_id', $data) ? $course?->id : $requirement->course_id,
                'material_mode' => $mode,
                'require_materials' => (bool) ($data['require_materials'] ?? true),
                'validity_days' => $data['validity_days'] ?? null,
                'status' => $data['status'] ?? $requirement->status,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
            ])->save();
            $this->syncMaterials($requirement, $materials);
            $this->invalidateQualificationsOnContentChange($requirement, $previous);
            $this->revokeQualificationsOnUnpublish($requirement, $previous['status']);
            $this->notifyRequirementPublishedIfNeeded($requirement, $previous['status']);

            return $requirement->fresh(['paper', 'materials']);
        });
    }

    public function destroyRequirement(ExamRequirement $requirement): void
    {
        // 已有考试记录或资格时不允许物理删除，避免成绩与资格被级联清空。
        if (ExamAttempt::query()->where('requirement_id', $requirement->id)->exists()
            || ExamQualification::query()->where('requirement_id', $requirement->id)->exists()) {
            throw ValidationException::withMessages(['requirement' => ['该考核规则已有考试记录或资格，请改为停用。']]);
        }
        $requirement->delete();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, int>|null  $campusScopeIds
     * @return array<string, mixed>
     */
    public function attempts(array $filters, ?array $campusScopeIds = null): array
    {
        $query = ExamAttempt::query()->with(['paper', 'requirement', 'user'])->latest('id');
        if ($campusScopeIds !== null) {
            $query->whereHas('user', fn ($builder) => $builder->whereIn('campus_id', $campusScopeIds));
        }
        if (! empty($filters['paper_id'])) {
            $paper = ExamPaper::query()->where('public_id', $filters['paper_id'])->first();
            $query->where('paper_id', $paper?->id ?? 0);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['keyword'])) {
            $keyword = $filters['keyword'];
            $query->whereHas('user', function ($q) use ($keyword): void {
                $q->where('nickname', 'like', "%{$keyword}%")->orWhere('phone', 'like', "%{$keyword}%");
            });
        }
        $total = (clone $query)->count();
        $page = max(1, (int) ($filters['page'] ?? 1));
        $size = min(100, max(1, (int) ($filters['page_size'] ?? 20)));
        $items = $query->forPage($page, $size)->get()->map(fn (ExamAttempt $attempt): array => [
            'id' => $attempt->public_id,
            'user' => [
                'id' => $attempt->user?->public_id,
                'nickname' => $attempt->user?->nickname,
                'phone' => $this->maskPhone($attempt->user?->phone),
            ],
            'paper' => $attempt->paper?->title,
            'requirement' => $attempt->requirement?->title,
            'status' => $attempt->status,
            'score' => $attempt->score,
            'earned_points' => $attempt->earned_points,
            'total_points' => $attempt->total_points,
            'started_at' => $attempt->started_at?->toIso8601String(),
            'submitted_at' => $attempt->submitted_at?->toIso8601String(),
        ])->values();

        return [
            'items' => $items,
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total],
        ];
    }

    /** 后台查看单次答卷的逐题结果。 @return array<string, mixed> */
    public function attemptDetail(ExamAttempt $attempt): array
    {
        $attempt->loadMissing(['paper', 'requirement', 'user']);

        return [
            'id' => $attempt->public_id,
            'user' => [
                'id' => $attempt->user?->public_id,
                'nickname' => $attempt->user?->nickname,
                'phone' => $this->maskPhone($attempt->user?->phone),
            ],
            'paper' => $attempt->paper?->title,
            'requirement' => $attempt->requirement?->title,
            'status' => $attempt->status,
            'score' => $attempt->score,
            'pass_score' => $attempt->paper?->pass_score,
            'earned_points' => $attempt->earned_points,
            'total_points' => $attempt->total_points,
            'started_at' => $attempt->started_at?->toIso8601String(),
            'submitted_at' => $attempt->submitted_at?->toIso8601String(),
            'expires_at' => $attempt->expires_at?->toIso8601String(),
            'detail' => $attempt->detail ?? [],
        ];
    }

    private function maskPhone(?string $phone): ?string
    {
        if ($phone === null || $phone === '') {
            return $phone;
        }

        return strlen($phone) >= 7 ? substr($phone, 0, 3).'****'.substr($phone, -4) : $phone;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, int>|null  $campusScopeIds
     * @return array<string, mixed>
     */
    public function qualifications(array $filters, ?array $campusScopeIds = null): array
    {
        $qualificationScope = fn ($builder) => $campusScopeIds === null
            ? $builder
            : $builder->whereHas('user', fn ($userQuery) => $userQuery->whereIn('campus_id', $campusScopeIds));
        $query = ExamRequirement::query()
            ->with([
                'paper',
                'qualifications' => $qualificationScope,
                'qualifications.user',
            ])
            ->latest('id');
        if ($campusScopeIds !== null) {
            $query->where(fn ($builder) => $builder->whereNull('campus_id')->orWhereIn('campus_id', $campusScopeIds));
        }
        if (! empty($filters['category'])) {
            $query->where('category', $filters['category']);
        }
        $items = $query->get()->flatMap(function (ExamRequirement $requirement): array {
            return $requirement->qualifications->map(fn ($qualification): array => [
                'id' => $qualification->id,
                'user' => [
                    'id' => $qualification->user?->public_id,
                    'nickname' => $qualification->user?->nickname,
                    'phone' => $this->maskPhone($qualification->user?->phone),
                ],
                'requirement' => $requirement->title,
                'category' => $requirement->category,
                'paper' => $requirement->paper?->title,
                'score' => $qualification->score,
                // 资格状态以「是否过期」为准，避免后台看到「有效」但有效期为过去时间。
                'status' => $qualification->status === ExamQualification::STATUS_VALID
                    && $qualification->expires_at !== null
                    && $qualification->expires_at->isPast()
                        ? ExamQualification::STATUS_EXPIRED
                        : $qualification->status,
                'passed_at' => $qualification->passed_at?->toIso8601String(),
                'expires_at' => $qualification->expires_at?->toIso8601String(),
            ])->all();
        })->values();

        return ['items' => $items];
    }

    /**
     * 供后台选择学习课时：只返回已发布课程的课时。
     *
     * @return array<int, array<string, mixed>>
     */
    public function courseLessons(string $keyword = ''): array
    {
        $query = CourseLesson::query()
            ->with(['chapter.course'])
            ->whereHas('chapter.course', fn ($builder) => $builder->withoutGlobalScope('campus_context')->where('status', 'published'))
            ->orderBy('chapter_id')
            ->orderBy('sort_order');
        if ($keyword !== '') {
            $query->where('title', 'like', '%'.$keyword.'%');
        }

        return $query->limit(200)->get()->map(function (CourseLesson $lesson): array {
            $course = $lesson->chapter?->course;

            return [
                'id' => $lesson->id,
                'title' => $lesson->title,
                'type' => $lesson->type,
                'duration_seconds' => $lesson->duration_seconds,
                'media_url' => $lesson->media_url,
                'content' => $lesson->content,
                'course_title' => $course?->title,
                'course_cover' => $course?->cover,
            ];
        })->values()->all();
    }

    /**
     * 供考试端规则表单绑定课程包：与任务端「接单门槛」共用同一份课程包来源，
     * 避免考试端只能逐课时挑选而丢掉「学完全部课时」的门槛。
     *
     * @return array<int, array<string, mixed>>
     */
    public function courses(string $keyword = ''): array
    {
        return Course::query()
            ->withoutGlobalScope('campus_context')
            ->where('status', Course::STATUS_PUBLISHED)
            ->where('lesson_count', '>', 0)
            ->when($keyword !== '', fn ($query) => $query->where('title', 'like', '%'.$keyword.'%'))
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (Course $course): array => [
                'id' => $course->public_id,
                'title' => $course->title,
                'lesson_count' => (int) $course->lesson_count,
                'cover' => $course->cover,
            ])
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function presentQuestion(ExamQuestion $question): array
    {
        return [
            'id' => $question->public_id,
            'type' => $question->type,
            'stem' => $question->stem,
            'options' => $question->options ?? [],
            'answer' => $question->answer ?? [],
            'analysis' => $question->analysis,
            'category' => $question->category,
            'status' => $question->status,
            'created_at' => $question->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function presentPaperSummary(ExamPaper $paper): array
    {
        return [
            'id' => $paper->public_id,
            'title' => $paper->title,
            'description' => $paper->description,
            'pass_score' => $paper->pass_score,
            'max_attempts' => $paper->max_attempts,
            'duration_minutes' => $paper->duration_minutes,
            'total_score' => $paper->total_score,
            'question_count' => $paper->questions_count ?? $paper->questions()->count(),
            'status' => $paper->status,
            'created_at' => $paper->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function presentRequirementSummary(ExamRequirement $requirement): array
    {
        return [
            'id' => $requirement->public_id,
            'category' => $requirement->category,
            'category_label' => self::CATEGORIES[$requirement->category] ?? $requirement->category,
            'campus_id' => $requirement->campus_id,
            'title' => $requirement->title,
            'description' => $requirement->description,
            'paper' => $requirement->paper ? [
                'id' => $requirement->paper->public_id,
                'title' => $requirement->paper->title,
                'status' => $requirement->paper->status,
                'pass_score' => $requirement->paper->pass_score,
                'question_count' => $requirement->paper->questions()->count(),
            ] : null,
            'course' => $requirement->course ? [
                'id' => $requirement->course->public_id,
                'title' => $requirement->course->title,
                'lesson_count' => (int) $requirement->course->lesson_count,
            ] : null,
            'material_mode' => $requirement->material_mode,
            'require_materials' => (bool) $requirement->require_materials,
            'validity_days' => $requirement->validity_days,
            'status' => $requirement->status,
            'sort_order' => $requirement->sort_order,
            'material_count' => $requirement->materials->count(),
            'qualified_count' => $requirement->valid_qualifications_count ?? $requirement->validQualifications()->count(),
            'created_at' => $requirement->created_at?->toIso8601String(),
            'updated_at' => $requirement->updated_at?->toIso8601String(),
        ];
    }

    /** @param array<string, mixed> $data */
    private function fillQuestion(ExamQuestion $question, array $data): void
    {
        $type = $data['type'];
        $stem = trim((string) $data['stem']);
        if ($stem === '') {
            throw ValidationException::withMessages(['stem' => ['题干不能为空。']]);
        }

        $options = $data['options'] ?? [];
        $answer = array_values(array_map(fn ($item): string => trim((string) $item), $data['answer'] ?? []));

        if ($type === ExamQuestion::TYPE_SINGLE) {
            $normalized = [];
            foreach ($options as $index => $option) {
                $key = strtoupper(trim((string) ($option['key'] ?? '')));
                $text = trim((string) ($option['text'] ?? ''));
                if ($key === '' || $text === '') {
                    continue;
                }
                $normalized[] = ['key' => $key, 'text' => $text];
            }
            $keys = array_column($normalized, 'key');
            if (count($normalized) < 2) {
                throw ValidationException::withMessages(['options' => ['单选题至少需要两个选项。']]);
            }
            if (count($answer) !== 1 || ! in_array($answer[0], $keys, true)) {
                throw ValidationException::withMessages(['answer' => ['单选题的正确答案必须是其中一个选项。']]);
            }
            $options = $normalized;
        } elseif ($type === ExamQuestion::TYPE_JUDGE) {
            $options = [
                ['key' => 'T', 'text' => '正确'],
                ['key' => 'F', 'text' => '错误'],
            ];
            if (count($answer) !== 1 || ! in_array($answer[0], ['T', 'F'], true)) {
                throw ValidationException::withMessages(['answer' => ['判断题的正确答案必须是「正确」或「错误」。']]);
            }
        } else {
            $options = [];
            $answer = array_values(array_unique(array_filter($answer, fn (string $item): bool => $item !== '')));
            if ($answer === [] || count($answer) > 10) {
                throw ValidationException::withMessages(['answer' => ['填空题需要 1-10 个可接受答案。']]);
            }
        }

        $hash = hash('sha256', $type.'|'.mb_strtolower($stem));
        $duplicate = ExamQuestion::query()->where('content_hash', $hash)->when($question->exists, fn ($query) => $query->whereKeyNot($question->id))->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['stem' => ['题库中已存在相同题型的相同题干。']]);
        }

        $question->fill([
            'type' => $type,
            'stem' => $stem,
            'options' => $options,
            'answer' => $answer,
            'analysis' => isset($data['analysis']) && trim((string) $data['analysis']) !== '' ? trim((string) $data['analysis']) : null,
            'category' => isset($data['category']) && trim((string) $data['category']) !== '' ? mb_substr(trim((string) $data['category']), 0, 60) : null,
            'status' => $data['status'] ?? 'active',
            'content_hash' => $hash,
        ]);
    }

    /**
     * @param  array<int, array{id: string, score: int}>  $questions
     */
    private function syncPaperQuestions(ExamPaper $paper, array $questions): void
    {
        $ids = array_values(array_unique(array_filter(array_column($questions, 'id'))));
        $models = ExamQuestion::query()->whereIn('public_id', $ids)->get()->keyBy('public_id');

        $rows = [];
        $sort = 0;
        foreach ($questions as $item) {
            $question = $models->get((string) ($item['id'] ?? ''));
            if ($question === null) {
                throw ValidationException::withMessages(['questions' => ['包含不存在的试题。']]);
            }
            if ($paper->status === ExamPaper::STATUS_PUBLISHED && $question->status !== 'active') {
                throw ValidationException::withMessages(['questions' => ['已发布试卷只能使用启用状态的试题。']]);
            }
            $score = max(1, (int) ($item['score'] ?? 5));
            $rows[] = [
                'paper_id' => $paper->id,
                'question_id' => $question->id,
                'score' => $score,
                'sort_order' => $sort++,
            ];
        }

        ExamPaperQuestion::query()->where('paper_id', $paper->id)->delete();
        if ($rows !== []) {
            ExamPaperQuestion::query()->insert(array_map(fn (array $row): array => [
                ...$row,
                'created_at' => now(),
                'updated_at' => now(),
            ], $rows));
        }
        $paper->update(['total_score' => (int) array_sum(array_column($rows, 'score'))]);

        if ($paper->status === ExamPaper::STATUS_PUBLISHED && $rows === []) {
            throw ValidationException::withMessages(['questions' => ['发布试卷前至少需要一道试题。']]);
        }
    }

    private function resolveCourse(?string $publicId): ?Course
    {
        if ($publicId === null || $publicId === '') {
            return null;
        }
        $course = Course::query()->where('public_id', $publicId)->first();
        if ($course === null) {
            throw ValidationException::withMessages(['course_id' => ['选择的课程包不存在。']]);
        }

        return $course;
    }

    private function resolvePaper(string $publicId): ExamPaper
    {
        $paper = ExamPaper::query()->where('public_id', $publicId)->first();
        if ($paper === null) {
            throw ValidationException::withMessages(['paper_id' => ['选择的试卷不存在。']]);
        }

        return $paper;
    }

    private function assertRequirementUnique(string $category, ?int $campusId, ?int $ignoreId = null): void
    {
        // 与数据库唯一约束 (category, campus_key) 保持一致：campus_key 用 0 代表区域级规则。
        $query = ExamRequirement::query()
            ->where('category', $category)
            ->where('campus_key', (int) ($campusId ?? 0));
        if ($ignoreId !== null) {
            $query->whereKeyNot($ignoreId);
        }
        if ($query->exists()) {
            throw ValidationException::withMessages(['category' => ['该任务分类已存在考核规则，请直接编辑原规则。']]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $materials
     */
    private function assertRequirementConsistency(array $data, ExamPaper $paper, array $materials): void
    {
        $status = $data['status'] ?? ExamRequirement::STATUS_DRAFT;
        if ($status === ExamRequirement::STATUS_PUBLISHED) {
            if ($paper->status !== ExamPaper::STATUS_PUBLISHED) {
                throw ValidationException::withMessages(['paper_id' => ['发布考核规则前，请先发布对应试卷。']]);
            }
            if ((bool) ($data['require_materials'] ?? true) && $materials === []) {
                throw ValidationException::withMessages(['materials' => ['开启「必须完成学习」时至少需要一份学习资料。']]);
            }
        }

        $mode = $data['material_mode'] ?? ExamRequirement::MATERIAL_MODE_COURSE;
        foreach ($materials as $material) {
            $type = $material['type'] ?? null;
            if ($mode === ExamRequirement::MATERIAL_MODE_COURSE && $type !== ExamMaterial::TYPE_COURSE_LESSON) {
                throw ValidationException::withMessages(['materials' => ['当前学习资料模式只允许选择课程课时。']]);
            }
            if ($mode === ExamRequirement::MATERIAL_MODE_CUSTOM && $type !== ExamMaterial::TYPE_ARTICLE) {
                throw ValidationException::withMessages(['materials' => ['当前学习资料模式只允许后台图文资料。']]);
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $materials
     */
    private function syncMaterials(ExamRequirement $requirement, array $materials): void
    {
        $existing = ExamMaterial::query()->where('requirement_id', $requirement->id)->get()->keyBy('public_id');
        $keptIds = [];
        $sort = 0;

        foreach ($materials as $input) {
            $type = $input['type'] ?? ExamMaterial::TYPE_ARTICLE;
            $payload = [
                'requirement_id' => $requirement->id,
                'type' => $type,
                'sort_order' => (int) ($input['sort_order'] ?? $sort++),
                'title' => trim((string) ($input['title'] ?? '')),
                'content' => $input['content'] ?? null,
                'media_url' => $input['media_url'] ?? null,
                'cover_url' => $input['cover_url'] ?? null,
                'duration_seconds' => max(0, (int) ($input['duration_seconds'] ?? 0)),
                'course_lesson_id' => null,
            ];

            if ($type === ExamMaterial::TYPE_COURSE_LESSON) {
                $lessonId = (int) ($input['course_lesson_id'] ?? 0);
                $lesson = CourseLesson::query()->with(['chapter.course'])->find($lessonId);
                if ($lesson === null) {
                    throw ValidationException::withMessages(['materials' => ['选择的课程课时不存在。']]);
                }
                $course = $lesson->chapter?->course;
                $payload = [
                    ...$payload,
                    'course_lesson_id' => $lesson->id,
                    'title' => $lesson->title,
                    'content' => $lesson->content,
                    'media_url' => $lesson->media_url,
                    'cover_url' => $course?->cover,
                    'duration_seconds' => (int) $lesson->duration_seconds,
                ];
            } elseif ($payload['title'] === '') {
                throw ValidationException::withMessages(['materials' => ['图文资料必须填写标题。']]);
            }

            $publicId = (string) ($input['id'] ?? '');
            $material = $publicId !== '' ? $existing->get($publicId) : null;
            if ($material !== null && $material->requirement_id === $requirement->id) {
                $material->fill($payload)->save();
                $keptIds[] = $material->id;
            } else {
                $material = ExamMaterial::query()->create($payload);
                $keptIds[] = $material->id;
            }
        }

        ExamMaterial::query()
            ->where('requirement_id', $requirement->id)
            ->when($keptIds !== [], fn ($query) => $query->whereNotIn('id', $keptIds))
            ->delete();
    }

    /**
     * 绑定了课程包的考核规则，学习资料强制等于该课程包的全部课时。
     * 后台只提交部分课时会削弱「学完全部课时」的门槛，因此在这里统一补齐；
     * 现有的课时资料会按 course_lesson_id 复用，避免清空用户的学习进度。
     *
     * @param  array<int, array<string, mixed>>  $materials
     * @return array<int, array<string, mixed>>
     */
    private function courseBoundMaterials(?ExamRequirement $requirement, ?Course $course, string $mode, array $materials): array
    {
        if ($course === null || $mode === ExamRequirement::MATERIAL_MODE_CUSTOM) {
            return $materials;
        }

        $lessonIds = CourseLesson::query()
            ->whereHas('chapter', fn ($query) => $query->where('course_id', $course->id))
            ->orderBy('chapter_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->pluck('id');
        if ($lessonIds->isEmpty()) {
            throw ValidationException::withMessages(['course_id' => ['该课程包还没有课时，无法作为学习资料。']]);
        }

        $existing = $requirement === null
            ? collect()
            : ExamMaterial::query()
                ->where('requirement_id', $requirement->id)
                ->whereNotNull('course_lesson_id')
                ->get()
                ->keyBy('course_lesson_id');
        $articles = array_values(array_filter($materials, fn ($item): bool => ($item['type'] ?? null) === ExamMaterial::TYPE_ARTICLE));

        return [
            ...$lessonIds->map(fn ($lessonId): array => array_filter([
                'id' => $existing->get((int) $lessonId)?->public_id,
                'type' => ExamMaterial::TYPE_COURSE_LESSON,
                'course_lesson_id' => (int) $lessonId,
            ], fn ($value): bool => $value !== null))->all(),
            ...$articles,
        ];
    }

    /** @return array<int, int> */
    private function lessonMaterialIds(ExamRequirement $requirement): array
    {
        return $requirement->materials()
            ->whereNotNull('course_lesson_id')
            ->pluck('course_lesson_id')
            ->sort()
            ->values()
            ->all();
    }

    /** 学习资料的指纹：课时、图文标题与正文、媒体地址任一变化都代表考核内容变化。 */
    private function materialFingerprint(ExamRequirement $requirement): string
    {
        $rows = $requirement->materials()
            ->get(['type', 'course_lesson_id', 'title', 'content', 'media_url', 'duration_seconds', 'sort_order'])
            ->map(fn (ExamMaterial $material): string => implode('|', [
                $material->type,
                (string) $material->course_lesson_id,
                (string) $material->title,
                (string) $material->content,
                (string) $material->media_url,
                (string) $material->duration_seconds,
                (string) $material->sort_order,
            ]))
            ->implode("\n");

        return hash('sha256', $rows);
    }

    /** 试卷题目与分值的指纹，用于判断发布后的试卷内容是否被改动。 */
    private function paperQuestionSignature(ExamPaper $paper): string
    {
        $rows = $paper->questions()->orderBy('sort_order')->get(['question_id', 'score'])
            ->map(fn ($row): string => $row->question_id.':'.$row->score)
            ->implode(',');

        return hash('sha256', $rows);
    }

    /** 试卷内容变化后作废所有引用该试卷的考核规则资格。 */
    private function invalidateQualificationsForPaper(ExamPaper $paper): void
    {
        $requirementIds = ExamRequirement::query()->where('paper_id', $paper->id)->pluck('id')->all();
        if ($requirementIds === []) {
            return;
        }

        $qualified = ExamQualification::query()
            ->whereIn('requirement_id', $requirementIds)
            ->get(['requirement_id', 'user_id'])
            ->groupBy('requirement_id');
        ExamQualification::query()->whereIn('requirement_id', $requirementIds)->delete();

        foreach ($qualified as $requirementId => $rows) {
            $requirement = ExamRequirement::query()->find($requirementId);
            if ($requirement !== null) {
                $this->notifyQualificationsRevoked($requirement, $rows->pluck('user_id')->all());
            }
        }
    }

    /** 试题内容变化后，作废所有引用该试题的试卷所对应的资格。 */
    private function invalidateQualificationsForQuestion(ExamQuestion $question): void
    {
        $paperIds = ExamPaperQuestion::query()->where('question_id', $question->id)->pluck('paper_id')->all();
        foreach (array_unique($paperIds) as $paperId) {
            $paper = ExamPaper::query()->find($paperId);
            if ($paper !== null) {
                $this->invalidateQualificationsForPaper($paper);
            }
        }
    }

    /**
     * 分类、覆盖校区、学习门槛、试卷、课程包或学习资料发生变化后，旧资格不再代表新的学习与考试内容，
     * 需要清空资格让用户重新学习并通过考试。考试端与任务端共用这一处逻辑。
     *
     * @param  array{paper_id: int, course_id: ?int, lessons: array<int, int>, materials: string, category: string, campus_id: ?int, require_materials: bool, status: string}  $previous
     */
    private function invalidateQualificationsOnContentChange(ExamRequirement $requirement, array $previous): void
    {
        $changed = (int) $previous['paper_id'] !== (int) $requirement->paper_id
            || (int) ($previous['course_id'] ?? 0) !== (int) ($requirement->course_id ?? 0)
            || $previous['materials'] !== $this->materialFingerprint($requirement)
            || (string) ($previous['category'] ?? '') !== (string) $requirement->category
            || (int) ($previous['campus_id'] ?? 0) !== (int) ($requirement->campus_id ?? 0)
            || (bool) ($previous['require_materials'] ?? false) !== (bool) $requirement->require_materials;
        if (! $changed) {
            return;
        }

        $userIds = ExamQualification::query()->where('requirement_id', $requirement->id)->pluck('user_id')->all();
        ExamQualification::query()->where('requirement_id', $requirement->id)->delete();
        $this->notifyQualificationsRevoked($requirement, $userIds);
    }

    /** @param array<int, int> $userIds */
    private function notifyQualificationsRevoked(ExamRequirement $requirement, array $userIds, ?string $reason = null): void
    {
        if ($userIds === []) {
            return;
        }
        $users = User::query()->whereIn('id', array_values(array_unique($userIds)))->get();
        foreach ($users as $user) {
            $this->events->record($user, 'exam_requirement_updated', [
                'requirement_title' => $requirement->title,
                'requirement_id' => $requirement->public_id,
                'review_note' => $reason ?? '原资格已作废，请重新完成学习与考试后再接单。',
                'status_text' => '资格已作废',
                'occurred_at' => now()->format('Y-m-d H:i'),
            ], 'exam-requirement:'.$requirement->public_id.':updated:'.$requirement->updated_at?->timestamp, [
                'requirement_id' => $requirement->public_id,
            ]);
        }
    }

    /**
     * 规则从发布改为停用/草稿后，旧资格已经脱离当前规则口径，
     * 保留会让用户带着旧资格继续接单，因此一并作废并告知用户。
     */
    private function revokeQualificationsOnUnpublish(ExamRequirement $requirement, string $previousStatus): void
    {
        if ($previousStatus !== ExamRequirement::STATUS_PUBLISHED || $requirement->status === ExamRequirement::STATUS_PUBLISHED) {
            return;
        }
        $userIds = ExamQualification::query()->where('requirement_id', $requirement->id)->pluck('user_id')->all();
        if ($userIds === []) {
            return;
        }
        ExamQualification::query()->where('requirement_id', $requirement->id)->delete();
        $this->notifyQualificationsRevoked(
            $requirement,
            $userIds,
            '该考核规则已'.($requirement->status === ExamRequirement::STATUS_DISABLED ? '停用' : '改为草稿')
                .'，原资格已作废；重新发布后需重新学习并通过考试。',
        );
    }

    /**
     * 考核规则首次发布时通知覆盖范围内的用户，避免用户只能在任务页碰壁才发现新增门槛。
     * 规则从草稿/停用恢复为发布时同样提醒。
     */
    private function notifyRequirementPublishedIfNeeded(ExamRequirement $requirement, ?string $previousStatus): void
    {
        if ($requirement->status !== ExamRequirement::STATUS_PUBLISHED || $previousStatus === ExamRequirement::STATUS_PUBLISHED) {
            return;
        }
        NotifyExamRequirementPublished::dispatch($requirement->id);
    }
}
