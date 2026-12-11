<?php

namespace App\Modules\Course\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseCategory;
use App\Modules\Course\Models\CourseRoleApplication;
use App\Modules\Exam\Models\ExamRequirement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class CourseAdminService
{
    public function __construct(
        private readonly CourseCatalogService $catalog,
        private readonly CourseApplicationService $applications,
        private readonly CourseAccessService $access,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function list(array $filters): array
    {
        $page = (int) ($filters['page'] ?? 1);
        $size = (int) ($filters['page_size'] ?? 10);

        // 与列表共用 type/keyword 过滤；summary 统计去掉 status 维度，保证各状态页签计数互斥且与列表一致。
        $buildQuery = function (bool $applyStatus) use ($filters): Builder {
            $query = Course::query()->with(['category', 'tutor'])->latest('id');
            if ($applyStatus && ! empty($filters['status'])) {
                $query->where('status', $filters['status']);
            }
            if (! empty($filters['type'])) {
                $query->where('type', $filters['type']);
            }
            if (! empty($filters['access_type'])) {
                $query->where('access_type', $filters['access_type']);
            }
            if (! empty($filters['keyword'])) {
                $keyword = $filters['keyword'];
                $query->where(function ($q) use ($keyword): void {
                    $q->where('title', 'like', "%{$keyword}%")
                        ->orWhere('subtitle', 'like', "%{$keyword}%");
                });
            }

            return $query;
        };

        $summaryQuery = $buildQuery(false);
        $statusCounts = (clone $summaryQuery)
            ->reorder()
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($value): int => (int) $value);
        $tabCounts = [
            'all' => (int) $statusCounts->sum(),
            'draft' => (int) ($statusCounts->get('draft') ?? 0),
            'pending' => (int) ($statusCounts->get('pending') ?? 0),
            'published' => (int) ($statusCounts->get('published') ?? 0),
            'rejected' => (int) ($statusCounts->get('rejected') ?? 0),
            'suspended' => (int) ($statusCounts->get('suspended') ?? 0),
        ];

        $query = $buildQuery(true);
        $total = (clone $query)->count();
        $items = $query->forPage($page, $size)->get();

        return [
            'items' => $items->map(fn (Course $course) => $this->presentAdminCourse($course))->values(),
            'summary' => [
                'total' => $tabCounts['all'],
                'tab_counts' => $tabCounts,
                'pending_review' => $tabCounts['pending'],
            ],
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function show(Course $course): array
    {
        $course->load(['category', 'tutor', 'chapters.lessons.quiz']);

        return $this->presentAdminCourse($course, true);
    }

    public function review(AdminUser $admin, Course $course, string $decision, ?string $remark = null): Course
    {
        if ($course->status !== Course::STATUS_PENDING) {
            throw ValidationException::withMessages(['course' => ['该课程不在待审核状态。']]);
        }

        if ($decision === 'approve') {
            $course->forceFill([
                'status' => Course::STATUS_PUBLISHED,
                'reject_reason' => null,
                'published_at' => now(),
            ])->save();
        } elseif ($decision === 'reject') {
            if ($remark === null || trim($remark) === '') {
                throw ValidationException::withMessages(['remark' => ['驳回时必须填写原因。']]);
            }
            $course->forceFill([
                'status' => Course::STATUS_REJECTED,
                'reject_reason' => $remark,
            ])->save();
        } else {
            throw ValidationException::withMessages(['decision' => ['审核结论无效。']]);
        }

        return $course->fresh();
    }

    public function changeStatus(Course $course, string $status): Course
    {
        $allowed = [
            Course::STATUS_PUBLISHED => [Course::STATUS_SUSPENDED],
            Course::STATUS_SUSPENDED => [Course::STATUS_PUBLISHED],
        ];
        if (! in_array($status, $allowed[$course->status] ?? [], true)) {
            throw ValidationException::withMessages(['status' => ['当前状态不支持该操作。']]);
        }
        // 课程包下线会让已发布的接单门槛无法完成学习，需先解除考核规则关联。
        if ($status === Course::STATUS_SUSPENDED
            && ExamRequirement::query()->where('course_id', $course->id)->where('status', ExamRequirement::STATUS_PUBLISHED)->exists()) {
            throw ValidationException::withMessages(['status' => ['该课程包已被接单门槛的考核规则引用，请先在任务管理解除关联或停用规则后再下线。']]);
        }

        $course->forceFill(['status' => $status])->save();

        return $course->fresh();
    }

    /**
     * 后台配置课程类型（免费/收费/权限）与准入条件。
     *
     * @param  array<string, mixed>  $data
     */
    public function updateAccess(Course $course, array $data): Course
    {
        $normalized = $this->access->normalizeForSave(
            $data['access_type'],
            $data['sale_type'] ?? $course->sale_type,
            (int) ($data['price_cents'] ?? $course->price_cents),
            (int) ($data['original_price_cents'] ?? $course->original_price_cents),
            (int) ($data['points_price'] ?? $course->points_price),
            $data['access_rules'] ?? $course->access_rules,
        );

        $course->forceFill($normalized)->save();

        return $course->fresh();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function categories(): array
    {
        return CourseCategory::query()
            ->withCount(['courses' => fn ($query) => $query->where('status', Course::STATUS_PUBLISHED)])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (CourseCategory $category) => [
                'id' => $category->public_id,
                'name' => $category->name,
                'sort_order' => (int) $category->sort_order,
                'status' => $category->status,
                'course_count' => (int) $category->courses_count,
            ])->values()->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function storeCategory(array $data): CourseCategory
    {
        return CourseCategory::query()->create([
            'name' => (string) $data['name'],
            'sort_order' => (int) ($data['sort_order'] ?? ((int) CourseCategory::query()->max('sort_order') + 1)),
            'status' => 'active',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateCategory(CourseCategory $category, array $data): CourseCategory
    {
        $attributes = [];
        if (array_key_exists('name', $data)) {
            $attributes['name'] = $data['name'];
        }
        if (array_key_exists('sort_order', $data)) {
            $attributes['sort_order'] = (int) $data['sort_order'];
        }
        if (array_key_exists('status', $data)) {
            $attributes['status'] = in_array($data['status'], ['active', 'disabled'], true) ? $data['status'] : $category->status;
        }
        $category->update($attributes);

        return $category->fresh();
    }

    public function destroyCategory(CourseCategory $category): void
    {
        if ($category->courses()->exists()) {
            throw ValidationException::withMessages(['category' => ['该分类下已有课程，请先调整课程分类或停用分类。']]);
        }
        $category->delete();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function applicationList(array $filters): array
    {
        $page = (int) ($filters['page'] ?? 1);
        $size = (int) ($filters['page_size'] ?? 10);

        $query = CourseRoleApplication::query()->with('user', 'reviewer')->latest('id');
        if (! empty($filters['role'])) {
            $query->where('role', $filters['role']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['keyword'])) {
            $keyword = $filters['keyword'];
            $query->where(function ($q) use ($keyword): void {
                $q->where('real_name', 'like', "%{$keyword}%")
                    ->orWhereHas('user', fn ($userQuery) => $userQuery->where('nickname', 'like', "%{$keyword}%"));
            });
        }
        $campusId = request()->attributes->get('campus_database_id');
        if (is_int($campusId)) {
            $query->where('campus_id', $campusId);
        }

        $total = (clone $query)->count();
        $items = $query->forPage($page, $size)->get();

        return [
            'items' => $items->map(fn (CourseRoleApplication $application) => array_merge(
                $this->applications->present($application),
                [
                    'user' => $application->user ? [
                        'id' => (string) $application->user->id,
                        'nickname' => $application->user->nickname,
                    ] : null,
                    'reviewer' => $application->reviewer?->display_name,
                ],
            ))->values(),
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentAdminCourse(Course $course, bool $detail = false): array
    {
        $payload = array_merge($this->catalog->presentCard($course), [
            'status' => $course->status,
            'reject_reason' => $course->reject_reason,
            'intro' => $course->intro,
            'tutor' => $course->tutor ? [
                'id' => (string) $course->tutor->id,
                'name' => $course->tutor->nickname,
            ] : null,
            'created_at' => $course->created_at?->toIso8601String(),
            'updated_at' => $course->updated_at?->toIso8601String(),
        ]);

        if ($detail) {
            $payload['chapters'] = $course->chapters->map(fn ($chapter) => [
                'id' => $chapter->id,
                'title' => $chapter->title,
                'lessons' => $chapter->lessons->map(fn ($lesson) => [
                    'id' => $lesson->id,
                    'type' => $lesson->type,
                    'title' => $lesson->title,
                    'duration_seconds' => $lesson->duration_seconds,
                    'is_trial' => $lesson->is_trial,
                    'quiz' => $lesson->quiz ? [
                        'id' => $lesson->quiz->id,
                        'pass_score' => $lesson->quiz->pass_score,
                        'max_attempts' => $lesson->quiz->max_attempts,
                        'questions' => $lesson->quiz->questions ?? [],
                    ] : null,
                ])->values(),
            ])->values();
        }

        return $payload;
    }
}
