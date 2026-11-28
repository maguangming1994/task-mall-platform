<?php

namespace App\Modules\Course\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Services\CourseAuthoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CourseTutorController extends Controller
{
    public function __construct(private readonly CourseAuthoringService $authoring) {}

    public function dashboard(Request $request): JsonResponse
    {
        return ApiResponse::success($this->authoring->dashboard($request->user()));
    }

    public function courses(Request $request): JsonResponse
    {
        return ApiResponse::success(['items' => $this->authoring->courses($request->user())]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validatePayload($request, true);

        return ApiResponse::success([
            'course' => $this->authoring->presentTutorCourse(
                $this->authoring->createDraft($request->user(), $data),
            ),
        ], 201);
    }

    public function show(Request $request, string $course): JsonResponse
    {
        return ApiResponse::success([
            'course' => $this->authoring->detail($request->user(), $this->course($course)),
        ]);
    }

    public function update(Request $request, string $course): JsonResponse
    {
        $data = $this->validatePayload($request, false);

        return ApiResponse::success([
            'course' => $this->authoring->presentTutorCourse(
                $this->authoring->update($request->user(), $this->course($course), $data),
            ),
        ]);
    }

    public function outline(Request $request, string $course): JsonResponse
    {
        $data = $request->validate([
            'chapters' => ['required', 'array'],
            'chapters.*.title' => ['required', 'string', 'max:120'],
            'chapters.*.lessons' => ['present', 'array'],
            'chapters.*.lessons.*.type' => ['required', Rule::in(['video', 'article', 'quiz'])],
            'chapters.*.lessons.*.title' => ['required', 'string', 'max:120'],
            'chapters.*.lessons.*.media_url' => ['nullable', 'string', 'max:500'],
            'chapters.*.lessons.*.duration_seconds' => ['nullable', 'integer', 'min:0'],
            'chapters.*.lessons.*.content' => ['nullable', 'string'],
            'chapters.*.lessons.*.is_trial' => ['nullable', 'boolean'],
            'chapters.*.lessons.*.quiz' => ['nullable', 'array'],
            'chapters.*.lessons.*.quiz.questions' => ['nullable', 'array'],
        ]);

        return ApiResponse::success([
            'course' => $this->authoring->presentTutorCourse(
                $this->authoring->saveOutline($request->user(), $this->course($course), $data['chapters']),
            ),
        ]);
    }

    public function submit(Request $request, string $course): JsonResponse
    {
        return ApiResponse::success([
            'course' => $this->authoring->presentTutorCourse(
                $this->authoring->submit($request->user(), $this->course($course)),
            ),
        ]);
    }

    public function students(Request $request, string $course): JsonResponse
    {
        return ApiResponse::success([
            'items' => $this->authoring->students($request->user(), $this->course($course)),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request, bool $creating): array
    {
        return $request->validate([
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'max:120'],
            'subtitle' => ['nullable', 'string', 'max:200'],
            'cover' => ['nullable', 'string', 'max:500'],
            'intro' => ['nullable', 'string'],
            'category_id' => ['nullable', 'string', 'max:40'],
            'type' => ['nullable', Rule::in(['video', 'column'])],
            'sale_type' => ['nullable', Rule::in(['free', 'points', 'cash'])],
            'price_cents' => ['nullable', 'integer', 'min:0'],
            'original_price_cents' => ['nullable', 'integer', 'min:0'],
            'points_price' => ['nullable', 'integer', 'min:0'],
            'visible_scope' => ['nullable', Rule::in(['campus', 'all'])],
        ]);
    }

    private function course(string $publicId): Course
    {
        return Course::query()
            ->withoutGlobalScope('campus_context')
            ->where('public_id', $publicId)
            ->firstOrFail();
    }
}
