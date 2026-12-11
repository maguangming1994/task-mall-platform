<?php

namespace App\Modules\Course\Services;

use App\Common\Support\RichTextSanitizer;
use App\Models\User;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseCategory;
use App\Modules\Course\Models\CourseChapter;
use App\Modules\Course\Models\CourseEnrollment;
use App\Modules\Course\Models\CourseLesson;
use App\Modules\Course\Models\CourseQuiz;
use App\Modules\Course\Models\CourseTutorProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CourseAuthoringService
{
    public function __construct(
        private readonly CourseCatalogService $catalog,
        private readonly CourseAccessService $access,
        private readonly RichTextSanitizer $richText,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function dashboard(User $user): array
    {
        $courses = Course::query()
            ->withoutGlobalScope('campus_context')
            ->where('tutor_id', $user->id)
            ->get();

        $courseIds = $courses->pluck('id')->all();
        $students = $courseIds === [] ? 0 : CourseEnrollment::query()
            ->withoutGlobalScope('campus_context')
            ->whereIn('course_id', $courseIds)
            ->distinct('user_id')
            ->count('user_id');

        return [
            'course_count' => $courses->count(),
            'published_count' => $courses->where('status', Course::STATUS_PUBLISHED)->count(),
            'pending_count' => $courses->where('status', Course::STATUS_PENDING)->count(),
            'rejected_count' => $courses->where('status', Course::STATUS_REJECTED)->count(),
            'student_count' => $students,
            'is_tutor' => $this->isApprovedTutor($user),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function courses(User $user): array
    {
        return Course::query()
            ->withoutGlobalScope('campus_context')
            ->where('tutor_id', $user->id)
            ->with('category')
            ->latest('id')
            ->get()
            ->map(fn (Course $course) => $this->presentTutorCourse($course))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createDraft(User $user, array $data): Course
    {
        $this->assertApprovedTutor($user);
        $this->assertRemoteMedia($data['cover'] ?? null, 'cover');

        $saleType = $this->saleType($data['sale_type'] ?? Course::SALE_FREE);
        $accessType = $this->accessType(
            $data['access_type'] ?? null,
            $saleType,
        );

        return Course::query()->create(array_merge([
            'campus_id' => (int) $user->campus_id,
            'tutor_id' => $user->id,
            'category_id' => $this->categoryId($data['category_id'] ?? null),
            'type' => in_array($data['type'] ?? Course::TYPE_VIDEO, [Course::TYPE_VIDEO, Course::TYPE_COLUMN], true) ? ($data['type'] ?? Course::TYPE_VIDEO) : Course::TYPE_VIDEO,
            'title' => (string) $data['title'],
            'subtitle' => $data['subtitle'] ?? null,
            'cover' => $data['cover'] ?? null,
            'intro' => $this->sanitizeIntro($data['intro'] ?? null),
            'visible_scope' => $this->visibleScope($data['visible_scope'] ?? Course::VISIBLE_CAMPUS),
            'status' => Course::STATUS_DRAFT,
        ], $this->access->normalizeForSave(
            $accessType,
            $saleType,
            (int) ($data['price_cents'] ?? 0),
            (int) ($data['original_price_cents'] ?? 0),
            (int) ($data['points_price'] ?? 0),
            $data['access_rules'] ?? null,
        )));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, Course $course, array $data): Course
    {
        $course = $this->ownedCourse($user, $course);

        $attributes = [];
        foreach (['title', 'subtitle', 'cover', 'intro'] as $field) {
            if (array_key_exists($field, $data)) {
                $attributes[$field] = $field === 'intro'
                    ? $this->sanitizeIntro($data[$field])
                    : $data[$field];
            }
        }
        if (array_key_exists('cover', $attributes)) {
            $this->assertRemoteMedia($attributes['cover'], 'cover');
        }
        if (array_key_exists('category_id', $data)) {
            $attributes['category_id'] = $this->categoryId($data['category_id']);
        }
        if (array_key_exists('type', $data)) {
            $attributes['type'] = in_array($data['type'], [Course::TYPE_VIDEO, Course::TYPE_COLUMN], true) ? $data['type'] : $course->type;
        }
        if (array_key_exists('sale_type', $data) || array_key_exists('access_type', $data) || array_key_exists('access_rules', $data)
            || array_key_exists('price_cents', $data) || array_key_exists('original_price_cents', $data) || array_key_exists('points_price', $data)) {
            $attributes = array_merge($attributes, $this->access->normalizeForSave(
                $data['access_type'] ?? $course->access_type,
                array_key_exists('sale_type', $data) ? $this->saleType($data['sale_type']) : $course->sale_type,
                array_key_exists('price_cents', $data) ? (int) $data['price_cents'] : (int) $course->price_cents,
                array_key_exists('original_price_cents', $data) ? (int) $data['original_price_cents'] : (int) $course->original_price_cents,
                array_key_exists('points_price', $data) ? (int) $data['points_price'] : (int) $course->points_price,
                array_key_exists('access_rules', $data) ? $data['access_rules'] : $course->access_rules,
            ));
        }
        if (array_key_exists('visible_scope', $data)) {
            $attributes['visible_scope'] = $this->visibleScope($data['visible_scope']);
        }

        if ($course->status === Course::STATUS_PUBLISHED) {
            $attributes['status'] = Course::STATUS_PENDING;
            $attributes['published_at'] = null;
        }

        $course->update($attributes);

        return $course->fresh();
    }

    /**
     * @param  array<int, array<string, mixed>>  $chapters
     */
    public function saveOutline(User $user, Course $course, array $chapters): Course
    {
        $course = $this->ownedCourse($user, $course);

        DB::transaction(function () use ($course, $chapters): void {
            // 章节级联删除课时与测验，整体重建以保证排序与结构一致。
            CourseChapter::query()->where('course_id', $course->id)->delete();

            $lessonCount = 0;
            foreach (array_values($chapters) as $chapterIndex => $chapter) {
                $chapterModel = CourseChapter::query()->create([
                    'course_id' => $course->id,
                    'title' => (string) ($chapter['title'] ?? '未命名章节'),
                    'sort_order' => $chapterIndex,
                ]);

                foreach (array_values($chapter['lessons'] ?? []) as $lessonIndex => $lesson) {
                    $type = in_array($lesson['type'] ?? 'video', ['video', 'article', 'quiz'], true) ? $lesson['type'] : 'video';
                    $this->assertRemoteMedia($lesson['media_url'] ?? null, 'chapters');
                    $lessonModel = CourseLesson::query()->create([
                        'chapter_id' => $chapterModel->id,
                        'type' => $type,
                        'title' => (string) ($lesson['title'] ?? '未命名课时'),
                        'media_url' => $lesson['media_url'] ?? null,
                        'duration_seconds' => (int) ($lesson['duration_seconds'] ?? 0),
                        'content' => $lesson['content'] ?? null,
                        'sort_order' => $lessonIndex,
                        'is_trial' => (bool) ($lesson['is_trial'] ?? false),
                    ]);
                    $lessonCount++;

                    if ($type === CourseLesson::TYPE_QUIZ && is_array($lesson['quiz'] ?? null)) {
                        CourseQuiz::query()->create([
                            'lesson_id' => $lessonModel->id,
                            'pass_score' => (int) ($lesson['quiz']['pass_score'] ?? 60),
                            'max_attempts' => (int) ($lesson['quiz']['max_attempts'] ?? 3),
                            'questions' => $lesson['quiz']['questions'] ?? [],
                        ]);
                    }
                }
            }

            $course->forceFill(['lesson_count' => $lessonCount])->save();
        });

        return $course->fresh();
    }

    public function submit(User $user, Course $course): Course
    {
        $course = $this->ownedCourse($user, $course);
        if (! in_array($course->status, [Course::STATUS_DRAFT, Course::STATUS_REJECTED], true)) {
            throw ValidationException::withMessages(['course' => ['当前状态不能提交审核。']]);
        }

        $chapters = CourseChapter::query()->where('course_id', $course->id)->count();
        $lessons = CourseLesson::query()
            ->whereHas('chapter', fn ($query) => $query->where('course_id', $course->id))
            ->count();
        if ($chapters === 0 || $lessons === 0) {
            throw ValidationException::withMessages(['course' => ['请先补充章节与课时后再提交审核。']]);
        }

        $course->forceFill([
            'status' => Course::STATUS_PENDING,
            'reject_reason' => null,
        ])->save();

        return $course->fresh();
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(User $user, Course $course): array
    {
        $course = $this->ownedCourse($user, $course);
        $course->load(['category', 'chapters.lessons.quiz']);

        return array_merge($this->presentTutorCourse($course), [
            'intro' => $course->intro,
            'chapters' => $course->chapters->map(fn ($chapter) => [
                'id' => $chapter->id,
                'title' => $chapter->title,
                'lessons' => $chapter->lessons->map(fn ($lesson) => [
                    'id' => $lesson->id,
                    'type' => $lesson->type,
                    'title' => $lesson->title,
                    'media_url' => $lesson->media_url,
                    'duration_seconds' => $lesson->duration_seconds,
                    'content' => $lesson->content,
                    'is_trial' => $lesson->is_trial,
                    'quiz' => $lesson->quiz ? [
                        'pass_score' => $lesson->quiz->pass_score,
                        'max_attempts' => $lesson->quiz->max_attempts,
                        'questions' => $lesson->quiz->questions ?? [],
                    ] : null,
                ])->values(),
            ])->values(),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function students(User $user, Course $course): array
    {
        $course = $this->ownedCourse($user, $course);

        return CourseEnrollment::query()
            ->withoutGlobalScope('campus_context')
            ->where('course_id', $course->id)
            ->with('user')
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (CourseEnrollment $enrollment) => [
                'id' => $enrollment->public_id,
                'status' => $enrollment->status,
                'source' => $enrollment->source,
                'progress' => $enrollment->progress,
                'nickname' => $enrollment->user?->nickname,
                'created_at' => $enrollment->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function presentTutorCourse(Course $course): array
    {
        return array_merge($this->catalog->presentCard($course), [
            'status' => $course->status,
            'reject_reason' => $course->reject_reason,
            'updated_at' => $course->updated_at?->toIso8601String(),
        ]);
    }

    public function assertApprovedTutor(User $user): void
    {
        if (! $this->isApprovedTutor($user)) {
            throw ValidationException::withMessages(['tutor' => ['请先通过导师认证后再建课。']]);
        }
    }

    /**
     * 课程资源只允许云存储地址，历史本地 /storage 链接需重新上传。
     */
    private function assertRemoteMedia(?string $url, string $field): void
    {
        $value = trim((string) $url);
        if ($value === '') {
            return;
        }
        $path = (string) (parse_url($value, PHP_URL_PATH) ?: $value);
        $host = parse_url($value, PHP_URL_HOST);
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        if (str_starts_with($value, '/storage/') || ($host !== null && $host === $appHost && str_starts_with($path, '/storage/'))) {
            throw ValidationException::withMessages([$field => ['课程封面与视频不能存放在本地，请重新上传到云存储。']]);
        }
    }

    private function isApprovedTutor(User $user): bool
    {
        return CourseTutorProfile::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->exists();
    }

    private function ownedCourse(User $user, Course $course): Course
    {
        $owned = Course::query()
            ->withoutGlobalScope('campus_context')
            ->where('public_id', $course->public_id)
            ->where('tutor_id', $user->id)
            ->first();
        abort_if($owned === null, 404, '课程不存在。');

        return $owned;
    }

    private function categoryId(mixed $publicId): ?int
    {
        if ($publicId === null || $publicId === '') {
            return null;
        }

        return CourseCategory::query()
            ->where('public_id', $publicId)
            ->value('id');
    }

    private function saleType(mixed $value): string
    {
        return in_array($value, [Course::SALE_FREE, Course::SALE_POINTS, Course::SALE_CASH], true)
            ? $value
            : Course::SALE_FREE;
    }

    private function accessType(mixed $value, string $saleType): string
    {
        if (in_array($value, [Course::ACCESS_FREE, Course::ACCESS_PAID, Course::ACCESS_PERMISSION], true)) {
            return $value;
        }

        return in_array($saleType, [Course::SALE_POINTS, Course::SALE_CASH], true)
            ? Course::ACCESS_PAID
            : Course::ACCESS_FREE;
    }

    private function visibleScope(mixed $value): string
    {
        if ($value === Course::VISIBLE_ALL && ! config('course.cross_campus_enabled', true)) {
            return Course::VISIBLE_CAMPUS;
        }

        return in_array($value, [Course::VISIBLE_CAMPUS, Course::VISIBLE_ALL], true)
            ? $value
            : Course::VISIBLE_CAMPUS;
    }

    private function sanitizeIntro(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $clean = $this->richText->sanitize((string) $value);

        return $clean === '' ? null : $clean;
    }
}
