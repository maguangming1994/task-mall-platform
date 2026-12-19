<?php

namespace App\Modules\Course\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Course\Models\CourseEnrollment;
use App\Modules\Course\Services\CourseLearningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourseLearningController extends Controller
{
    public function __construct(private readonly CourseLearningService $learning) {}

    public function outline(Request $request, CourseEnrollment $enrollment): JsonResponse
    {
        return ApiResponse::success($this->learning->outline($request->user(), $enrollment));
    }

    public function progress(Request $request, CourseEnrollment $enrollment, int $lesson): JsonResponse
    {
        $data = $request->validate([
            'position_seconds' => ['required', 'integer', 'min:0'],
            'duration_seconds' => ['nullable', 'integer', 'min:0'],
        ]);

        return ApiResponse::success($this->learning->saveProgress(
            $request->user(),
            $enrollment,
            $lesson,
            (int) $data['position_seconds'],
            (int) ($data['duration_seconds'] ?? 0),
        ));
    }

    public function notes(Request $request, CourseEnrollment $enrollment, int $lesson): JsonResponse
    {
        return ApiResponse::success($this->learning->notes($request->user(), $enrollment, $lesson));
    }

    public function saveNote(Request $request, CourseEnrollment $enrollment, int $lesson): JsonResponse
    {
        $data = $request->validate([
            'content' => ['required', 'string', 'max:500'],
        ]);

        return ApiResponse::success($this->learning->addNote(
            $request->user(),
            $enrollment,
            $lesson,
            trim($data['content']),
        ));
    }

    public function quiz(Request $request, CourseEnrollment $enrollment, int $quiz): JsonResponse
    {
        $data = $request->validate([
            'answers' => ['present', 'array'],
            'answers.*' => ['nullable', 'integer', 'min:0'],
        ]);

        return ApiResponse::success($this->learning->submitQuiz(
            $request->user(),
            $enrollment,
            $quiz,
            $data['answers'],
        ));
    }
}
