<?php

namespace App\Modules\Circle\Services;

use App\Models\User;
use App\Modules\Circle\Models\Circle;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseEnrollment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * 圈内课程：复用平台课程数据，但只暴露圈子场景需要的字段与进度。
 */
class CircleCourseService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function paginate(Circle $circle, ?User $user, array $filters): array
    {
        $page = (int) ($filters['page'] ?? 1);
        $size = (int) ($filters['page_size'] ?? 20);
        $status = (string) ($filters['status'] ?? 'all');

        $enrollments = $this->enrollments($user, $status);
        $query = $this->query($circle)->with(['tutor']);

        if ($status === 'learning' || $status === 'completed') {
            $query->whereIn('id', $enrollments->keys()->all() ?: [0]);
        }

        $total = (clone $query)->count();
        $courses = $query->forPage($page, $size)->get();

        return [
            'items' => $courses->map(fn (Course $course) => $this->presentCard(
                $course,
                $enrollments->get($course->id),
            ))->values(),
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total, 'has_more' => $page * $size < $total],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Circle $circle, ?User $user, string $publicId): array
    {
        $course = $this->query($circle)
            ->with(['tutor', 'chapters.lessons'])
            ->where('public_id', $publicId)
            ->first();
        abort_if($course === null, 404, '课程不存在或已下架。');

        $enrollment = $user === null ? null : CourseEnrollment::query()
            ->where('course_id', $course->id)
            ->where('user_id', $user->id)
            ->whereIn('status', [
                CourseEnrollment::STATUS_ACTIVE,
                CourseEnrollment::STATUS_LEARNING,
                CourseEnrollment::STATUS_COMPLETED,
            ])
            ->latest('id')
            ->first();

        return [
            'course' => array_merge($this->presentCard($course, $enrollment), [
                'intro' => $course->intro,
                'chapters' => $course->chapters->map(fn ($chapter) => [
                    'id' => $chapter->id,
                    'title' => $chapter->title,
                    'lessons' => $chapter->lessons->map(fn ($lesson) => [
                        'id' => $lesson->id,
                        'type' => $lesson->type,
                        'title' => $lesson->title,
                        'duration_seconds' => (int) $lesson->duration_seconds,
                        'is_trial' => (bool) $lesson->is_trial,
                    ])->values(),
                ])->values(),
            ]),
            'enrollment' => $enrollment === null ? null : $this->presentEnrollment($enrollment),
        ];
    }

    public function query(Circle $circle): Builder
    {
        return Course::query()
            ->withoutGlobalScope('campus_context')
            ->where('status', Course::STATUS_PUBLISHED)
            // 与 CourseCatalogService::visibleQuery 保持一致，保证列表里的课程都能报名
            ->when(
                $circle->campus_id === null,
                fn ($query) => $query->where('visible_scope', Course::VISIBLE_ALL),
                fn ($query) => $query->where(fn ($nested) => $nested
                    ->where('campus_id', $circle->campus_id)
                    ->orWhere('visible_scope', Course::VISIBLE_ALL)),
            )
            ->orderByDesc('published_at')
            ->orderByDesc('id');
    }

    /**
     * @return array<string, mixed>
     */
    public function presentCard(Course $course, ?CourseEnrollment $enrollment): array
    {
        return [
            'id' => $course->public_id,
            'title' => $course->title,
            'subtitle' => $course->subtitle,
            'summary' => $this->summary($course),
            'cover' => $course->cover,
            'type' => $course->type,
            'sale_type' => $course->sale_type,
            'price_cents' => (int) $course->price_cents,
            'points_price' => (int) $course->points_price,
            'student_count' => (int) $course->student_count,
            'lesson_count' => (int) $course->lesson_count,
            'rating' => (float) $course->rating,
            'tutor' => ['id' => $course->tutor?->public_id, 'name' => $course->tutor?->nickname],
            'enrollment' => $enrollment === null ? null : $this->presentEnrollment($enrollment),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentEnrollment(CourseEnrollment $enrollment): array
    {
        return [
            'id' => $enrollment->public_id,
            'status' => $enrollment->status,
            'progress' => (int) $enrollment->progress,
        ];
    }

    /**
     * @return Collection<int, CourseEnrollment>
     */
    private function enrollments(?User $user, string $status)
    {
        if ($user === null) {
            return collect();
        }

        return CourseEnrollment::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [
                CourseEnrollment::STATUS_ACTIVE,
                CourseEnrollment::STATUS_LEARNING,
                CourseEnrollment::STATUS_COMPLETED,
            ])
            ->when($status === 'learning', fn ($query) => $query->whereIn('status', [
                CourseEnrollment::STATUS_ACTIVE,
                CourseEnrollment::STATUS_LEARNING,
            ]))
            ->when($status === 'completed', fn ($query) => $query->where('status', CourseEnrollment::STATUS_COMPLETED))
            ->orderByDesc('id')
            ->get()
            ->unique('course_id')
            ->keyBy('course_id');
    }

    private function summary(Course $course): ?string
    {
        if (filled($course->subtitle)) {
            return (string) $course->subtitle;
        }

        $intro = trim(preg_replace('/\s+/u', ' ', (string) $course->intro) ?? '');

        return $intro === '' ? null : Str::limit($intro, 60);
    }
}
