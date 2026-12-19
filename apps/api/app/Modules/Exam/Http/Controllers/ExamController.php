<?php

namespace App\Modules\Exam\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Exam\Models\ExamAttempt;
use App\Modules\Exam\Models\ExamMaterial;
use App\Modules\Exam\Models\ExamRequirement;
use App\Modules\Exam\Services\ExamTakingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExamController extends Controller
{
    public function __construct(private readonly ExamTakingService $service) {}

    public function requirements(Request $request): JsonResponse
    {
        return ApiResponse::success(['items' => $this->service->requirements($request->user(), $request->boolean('history'))]);
    }

    public function requirement(Request $request, ExamRequirement $requirement): JsonResponse
    {
        return ApiResponse::success($this->service->requirementDetail($request->user(), $requirement));
    }

    public function material(Request $request, ExamMaterial $material): JsonResponse
    {
        return ApiResponse::success($this->service->material($request->user(), $material));
    }

    public function progress(Request $request, ExamMaterial $material): JsonResponse
    {
        $data = $request->validate([
            'position_seconds' => ['sometimes', 'integer', 'min:0'],
            'duration_seconds' => ['sometimes', 'integer', 'min:0'],
            'scroll_percent' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'dwell_seconds' => ['sometimes', 'integer', 'min:0'],
        ]);

        return ApiResponse::success($this->service->saveProgress($request->user(), $material, $data));
    }

    public function start(Request $request, ExamRequirement $requirement): JsonResponse
    {
        return ApiResponse::success($this->service->start($request->user(), $requirement));
    }

    public function attempt(Request $request, ExamAttempt $attempt): JsonResponse
    {
        return ApiResponse::success($this->service->resume($request->user(), $attempt));
    }

    public function submit(Request $request, ExamAttempt $attempt): JsonResponse
    {
        $data = $request->validate([
            'answers' => ['present', 'array'],
        ]);

        return ApiResponse::success($this->service->submit($request->user(), $attempt, $data['answers']));
    }

    public function saveAnswers(Request $request, ExamAttempt $attempt): JsonResponse
    {
        $data = $request->validate([
            'answers' => ['present', 'array'],
        ]);

        return ApiResponse::success($this->service->saveDraft($request->user(), $attempt, $data['answers']));
    }

    public function attempts(Request $request): JsonResponse
    {
        return ApiResponse::success(['items' => $this->service->attempts($request->user())]);
    }

    public function qualifications(Request $request): JsonResponse
    {
        return ApiResponse::success(['items' => $this->service->qualifications($request->user())]);
    }

    public function status(Request $request): JsonResponse
    {
        $data = $request->validate(['category' => ['required', 'string', 'max:32']]);

        return ApiResponse::success($this->service->status($request->user(), $data['category']));
    }
}
