<?php

namespace App\Modules\Course\Services;

use App\Models\User;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseCategory;
use App\Modules\Course\Models\CourseEnrollment;
use Illuminate\Database\Eloquent\Builder;

class CourseCatalogService
{
    public function __construct(private readonly CourseAccessService $access) {}

    /**
     * @return array<string, mixed>
     */
    public function meta(): array
    {
        return [
            'categories' => CourseCategory::query()
                ->where('status', 'active')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn (CourseCategory $category) => [
                    'id' => $category->public_id,
                    'name' => $category->name,
                ])->values(),
            'types' => [
                ['value' => Course::TYPE_VIDEO, 'label' => '录播课'],
                ['value' => Course::TYPE_COLUMN, 'label' => '图文专栏'],
            ],
            'sale_types' => [
                ['value' => Course::SALE_FREE, 'label' => '免费'],
                ['value' => Course::SALE_POINTS, 'label' => '积分'],
                ['value' => Course::SALE_CASH, 'label' => '付费'],
            ],
            'access_types' => $this->access->typeOptions(),
            'access_rules' => $this->access->ruleOptions(),
            'cross_campus_enabled' => (bool) config('course.cross_campus_enabled', true),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function paginate(array $filters, ?int $campusId, ?User $viewer = null): array
    {
        $page = (int) ($filters['page'] ?? 1);
        $size = (int) ($filters['page_size'] ?? 20);

        $query = $this->visibleQuery($campusId);

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }
        if (! empty($filters['access_type'])) {
            $query->where('access_type', $filters['access_type']);
        }
        if (! empty($filters['sale_type'])) {
            $query->where('sale_type', $filters['sale_type']);
        }
        if (! empty($filters['category_id'])) {
            $query->whereHas('category', fn (Builder $q) => $q->where('public_id', $filters['category_id']));
        }
        if (! empty($filters['keyword'])) {
            $keyword = $filters['keyword'];
            $query->where(function (Builder $q) use ($keyword): void {
                $q->where('title', 'like', "%{$keyword}%")->orWhere('subtitle', 'like', "%{$keyword}%");
            });
        }

        match ($filters['sort'] ?? 'latest') {
            'hot' => $query->orderByDesc('student_count')->orderByDesc('id'),
            'price_asc' => $query->orderBy('price_cents')->orderByDesc('id'),
            default => $query->orderByDesc('published_at')->orderByDesc('id'),
        };

        $total = (clone $query)->count();
        $items = $query->forPage($page, $size)->with(['category', 'tutor'])->get();

        return [
            'items' => $items->map(fn (Course $course) => $this->presentCard($course, $viewer))->values(),
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function findVisible(string $publicId, ?int $campusId, ?int $userId): array
    {
        $course = $this->visibleCourse($publicId, $campusId);
        $course->load(['category', 'tutor', 'chapters.lessons.quiz']);

        $enrollment = $userId === null
            ? null
            : CourseEnrollment::query()
                ->where('course_id', $course->id)
                ->where('user_id', $userId)
                ->whereIn('status', [
                    CourseEnrollment::STATUS_ACTIVE,
                    CourseEnrollment::STATUS_LEARNING,
                    CourseEnrollment::STATUS_COMPLETED,
                ])
                ->latest('id')
                ->first();

        // 待支付报名单独返回，用于详情页「继续支付」，但不解锁课时内容。
        $pending = $enrollment === null && $userId !== null
            ? CourseEnrollment::query()
                ->where('course_id', $course->id)
                ->where('user_id', $userId)
                ->where('status', CourseEnrollment::STATUS_PENDING_PAYMENT)
                ->latest('id')
                ->first()
            : null;

        $membership = $enrollment ?? $pending;
        $viewer = $userId === null ? null : User::query()->find($userId);

        return [
            'course' => $this->presentDetail($course, $enrollment, $viewer),
            'enrollment' => $membership === null ? null : [
                'id' => $membership->public_id,
                'status' => $membership->status,
                'progress' => $membership->progress,
            ],
        ];
    }

    /**
     * 供报名流程复用：绕过 forPublic 的模型绑定限制，显式校验可见性。
     */
    public function visibleCourse(string $publicId, ?int $campusId): Course
    {
        $course = $this->visibleQuery($campusId)->where('public_id', $publicId)->first();
        abort_if($course === null, 404, '课程不存在或不可见。');

        return $course;
    }

    /**
     * @return array<string, mixed>
     */
    public function presentCard(Course $course, ?User $viewer = null): array
    {
        $granted = $this->access->allows($viewer, $course);

        return [
            'id' => $course->public_id,
            'title' => $course->title,
            'subtitle' => $course->subtitle,
            'cover' => $course->cover,
            'type' => $course->type,
            'sale_type' => $course->sale_type,
            'access_type' => $course->access_type,
            'access_label' => $this->access->typeLabel($course->access_type),
            'access_rules' => $this->access->normalizeRules($course->access_rules),
            'access_rule_labels' => $this->access->ruleLabels($course),
            'access_granted' => $granted,
            'access_hint' => $this->access->hint($viewer, $course, $granted),
            'price_cents' => $course->price_cents,
            'original_price_cents' => $course->original_price_cents,
            'points_price' => $course->points_price,
            'visible_scope' => $course->visible_scope,
            'rating' => $course->rating,
            'student_count' => $course->student_count,
            'lesson_count' => $course->lesson_count,
            'category' => $course->category ? [
                'id' => $course->category->public_id,
                'name' => $course->category->name,
            ] : null,
            'tutor' => [
                'id' => (string) $course->tutor_id,
                'name' => $course->tutor?->nickname,
            ],
            'published_at' => $course->published_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentDetail(Course $course, ?CourseEnrollment $enrollment = null, ?User $viewer = null): array
    {
        $unlocked = $enrollment !== null;

        return array_merge($this->presentCard($course, $viewer), [
            'intro' => $course->intro,
            'is_enrolled' => $unlocked,
            'chapters' => $course->chapters->map(fn ($chapter) => [
                'id' => $chapter->id,
                'title' => $chapter->title,
                'lessons' => $chapter->lessons->map(function ($lesson) use ($unlocked): array {
                    $locked = ! $unlocked && ! $lesson->is_trial;

                    return [
                        'id' => $lesson->id,
                        'type' => $lesson->type,
                        'title' => $lesson->title,
                        'duration_seconds' => $lesson->duration_seconds,
                        'is_trial' => $lesson->is_trial,
                        'locked' => $locked,
                        'media_url' => $locked ? null : $lesson->media_url,
                        'content' => $locked ? null : $lesson->content,
                        'quiz' => $lesson->quiz ? [
                            'id' => $lesson->quiz->id,
                            'pass_score' => $lesson->quiz->pass_score,
                            'max_attempts' => $lesson->quiz->max_attempts,
                            'questions' => $locked ? [] : ($lesson->quiz->questions ?? []),
                        ] : null,
                    ];
                })->values(),
            ])->values(),
        ]);
    }

    public function visibleQuery(?int $campusId): Builder
    {
        $query = Course::query()
            ->withoutGlobalScope('campus_context')
            ->where('status', Course::STATUS_PUBLISHED);

        if ($campusId === null) {
            return $query->where('visible_scope', Course::VISIBLE_ALL);
        }

        return $query->where(function (Builder $q) use ($campusId): void {
            $q->where('campus_id', $campusId)->orWhere('visible_scope', Course::VISIBLE_ALL);
        });
    }
}
