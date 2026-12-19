<?php

namespace App\Modules\Course\Services;

use App\Models\User;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseEnrollment;
use App\Modules\Course\Models\CourseLesson;
use App\Modules\Course\Models\CourseLessonNote;
use App\Modules\Course\Models\CourseLessonProgress;
use App\Modules\Course\Models\CourseQuiz;
use App\Modules\Course\Models\CourseQuizAttempt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CourseLearningService
{
    /**
     * @return array<string, mixed>
     */
    public function outline(User $user, CourseEnrollment $enrollment): array
    {
        $this->assertOwner($user, $enrollment);
        $this->assertLearnable($enrollment);

        $course = Course::query()
            ->withoutGlobalScope('campus_context')
            ->with(['chapters.lessons.quiz', 'category', 'tutor'])
            ->findOrFail($enrollment->course_id);

        $progress = CourseLessonProgress::query()
            ->where('enrollment_id', $enrollment->id)
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->get()
            ->keyBy('lesson_id');
        $passedQuizIds = CourseQuizAttempt::query()
            ->where('enrollment_id', $enrollment->id)
            ->where('status', 'passed')
            ->pluck('quiz_id')
            ->all();

        return [
            'enrollment' => [
                'id' => $enrollment->public_id,
                'status' => $enrollment->status,
                'progress' => $enrollment->progress,
                'resume_lesson_id' => $progress->firstWhere('completed_at', null)?->lesson_id,
            ],
            'course' => [
                'id' => $course->public_id,
                'title' => $course->title,
                'type' => $course->type,
                'chapters' => $course->chapters->map(fn ($chapter) => [
                    'id' => $chapter->id,
                    'title' => $chapter->title,
                    'lessons' => $chapter->lessons->map(function (CourseLesson $lesson) use ($progress, $passedQuizIds): array {
                        $item = $progress->get($lesson->id);

                        return [
                            'id' => $lesson->id,
                            'type' => $lesson->type,
                            'title' => $lesson->title,
                            'media_url' => $lesson->media_url,
                            'content' => $lesson->content,
                            'duration_seconds' => $lesson->duration_seconds,
                            'position_seconds' => $item?->position_seconds ?? 0,
                            'completed' => $item?->completed_at !== null,
                            'quiz' => $lesson->quiz ? [
                                'id' => $lesson->quiz->id,
                                'pass_score' => $lesson->quiz->pass_score,
                                'max_attempts' => $lesson->quiz->max_attempts,
                                'questions' => $lesson->quiz->questions ?? [],
                                'passed' => in_array($lesson->quiz->id, $passedQuizIds, true),
                            ] : null,
                        ];
                    })->values(),
                ])->values(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function saveProgress(User $user, CourseEnrollment $enrollment, int $lessonId, int $position, int $duration): array
    {
        $this->assertOwner($user, $enrollment);
        $this->assertLearnable($enrollment);

        $lesson = $this->lessonOfEnrollment($enrollment, $lessonId);

        return DB::transaction(function () use ($enrollment, $lesson, $position, $duration): array {
            $position = max(0, $position);
            $duration = max(0, $duration);

            if ($lesson->type === CourseLesson::TYPE_ARTICLE) {
                $completed = true;
            } else {
                $ratio = (float) config('course.video_complete_ratio', 0.9);
                $completed = $duration > 0 && $position >= (int) floor($duration * $ratio);
            }

            $progress = CourseLessonProgress::query()->firstOrNew([
                'enrollment_id' => $enrollment->id,
                'lesson_id' => $lesson->id,
            ]);
            $progress->position_seconds = $duration > 0 ? min($position, $duration) : $position;
            $progress->duration_seconds = $duration;
            if ($completed && $progress->completed_at === null) {
                $progress->completed_at = now();
            }
            $progress->save();

            $enrollment = $this->recomputeProgress($enrollment);

            return [
                'lesson_id' => $lesson->id,
                'completed' => $progress->completed_at !== null,
                'progress' => $enrollment->progress,
                'status' => $enrollment->status,
            ];
        });
    }

    /**
     * 课时随堂笔记列表。
     *
     * @return array<string, mixed>
     */
    public function notes(User $user, CourseEnrollment $enrollment, int $lessonId): array
    {
        $this->assertOwner($user, $enrollment);
        $lesson = $this->lessonOfEnrollment($enrollment, $lessonId);

        $notes = CourseLessonNote::query()
            ->where('enrollment_id', $enrollment->id)
            ->where('lesson_id', $lesson->id)
            ->orderByDesc('id')
            ->get();

        return [
            'items' => $notes->map(fn (CourseLessonNote $note) => [
                'id' => $note->id,
                'content' => $note->content,
                'created_at' => $note->created_at?->toDateTimeString(),
            ])->values(),
        ];
    }

    /**
     * 追加一条随堂笔记。
     *
     * @return array<string, mixed>
     */
    public function addNote(User $user, CourseEnrollment $enrollment, int $lessonId, string $content): array
    {
        $this->assertOwner($user, $enrollment);
        $lesson = $this->lessonOfEnrollment($enrollment, $lessonId);

        $note = CourseLessonNote::query()->create([
            'enrollment_id' => $enrollment->id,
            'lesson_id' => $lesson->id,
            'user_id' => $user->id,
            'content' => $content,
        ]);

        return [
            'note' => [
                'id' => $note->id,
                'content' => $note->content,
                'created_at' => $note->created_at?->toDateTimeString(),
            ],
        ];
    }

    /**
     * @param  array<int, mixed>  $answers
     * @return array<string, mixed>
     */
    public function submitQuiz(User $user, CourseEnrollment $enrollment, int $quizId, array $answers): array
    {
        $this->assertOwner($user, $enrollment);
        $this->assertLearnable($enrollment);

        $quiz = CourseQuiz::query()->with('lesson.chapter')->findOrFail($quizId);
        if ((int) $quiz->lesson?->chapter?->course_id !== (int) $enrollment->course_id) {
            abort(404, '测验不存在。');
        }

        $attempts = CourseQuizAttempt::query()
            ->where('quiz_id', $quiz->id)
            ->where('enrollment_id', $enrollment->id)
            ->count();
        if ($attempts >= $quiz->max_attempts) {
            throw ValidationException::withMessages(['quiz' => ['已达到最大答题次数。']]);
        }

        $questions = is_array($quiz->questions) ? $quiz->questions : [];
        $total = count($questions);
        $correct = 0;
        $detail = [];

        foreach ($questions as $index => $question) {
            $expected = (int) ($question['answer'] ?? -1);
            $picked = isset($answers[$index]) ? (int) $answers[$index] : null;
            $isCorrect = $picked !== null && $picked === $expected;
            $correct += $isCorrect ? 1 : 0;
            $detail[] = [
                'index' => $index,
                'picked' => $picked,
                'answer' => $expected,
                'correct' => $isCorrect,
                'explain' => $question['explain'] ?? null,
            ];
        }

        $score = $total === 0 ? 0 : (int) round($correct / $total * 100);
        $passed = $score >= $quiz->pass_score;

        $attempt = CourseQuizAttempt::query()->create([
            'quiz_id' => $quiz->id,
            'enrollment_id' => $enrollment->id,
            'user_id' => $user->id,
            'score' => $score,
            'status' => $passed ? 'passed' : 'failed',
            'answers' => $answers,
            'submitted_at' => now(),
        ]);

        if ($passed) {
            $this->markLessonCompleted($enrollment, (int) $quiz->lesson_id);
        }

        return [
            'attempt_id' => $attempt->id,
            'score' => $score,
            'status' => $attempt->status,
            'correct' => $correct,
            'total' => $total,
            'detail' => $detail,
            'remaining_attempts' => max(0, $quiz->max_attempts - $attempts - 1),
        ];
    }

    private function assertOwner(User $user, CourseEnrollment $enrollment): void
    {
        abort_unless($enrollment->user_id === $user->id, 404);
    }

    private function assertLearnable(CourseEnrollment $enrollment): void
    {
        if (! in_array($enrollment->status, [
            CourseEnrollment::STATUS_ACTIVE,
            CourseEnrollment::STATUS_LEARNING,
            CourseEnrollment::STATUS_COMPLETED,
        ], true)) {
            throw ValidationException::withMessages(['enrollment' => ['该报名尚未生效或已取消。']]);
        }
    }

    private function lessonOfEnrollment(CourseEnrollment $enrollment, int $lessonId): CourseLesson
    {
        return CourseLesson::query()
            ->whereKey($lessonId)
            ->whereHas('chapter', fn ($query) => $query->where('course_id', $enrollment->course_id))
            ->firstOrFail();
    }

    private function markLessonCompleted(CourseEnrollment $enrollment, int $lessonId): void
    {
        $progress = CourseLessonProgress::query()->firstOrNew([
            'enrollment_id' => $enrollment->id,
            'lesson_id' => $lessonId,
        ]);
        if ($progress->completed_at === null) {
            $progress->completed_at = now();
            $progress->save();
        }

        $this->recomputeProgress($enrollment);
    }

    private function recomputeProgress(CourseEnrollment $enrollment): CourseEnrollment
    {
        $total = CourseLesson::query()
            ->whereHas('chapter', fn ($query) => $query->where('course_id', $enrollment->course_id))
            ->count();
        if ($total === 0) {
            return $enrollment;
        }

        $completed = CourseLessonProgress::query()
            ->where('enrollment_id', $enrollment->id)
            ->whereNotNull('completed_at')
            ->count();
        $percent = (int) round($completed / $total * 100);

        $locked = CourseEnrollment::query()->lockForUpdate()->findOrFail($enrollment->id);
        $locked->progress = min(100, $percent);

        if ($locked->status === CourseEnrollment::STATUS_ACTIVE) {
            $locked->status = CourseEnrollment::STATUS_LEARNING;
            $locked->started_at ??= now();
        }
        if ($locked->progress >= 100 && $locked->status !== CourseEnrollment::STATUS_COMPLETED) {
            $locked->status = CourseEnrollment::STATUS_COMPLETED;
            $locked->completed_at = now();
        }
        $locked->save();

        return $locked->fresh();
    }
}
