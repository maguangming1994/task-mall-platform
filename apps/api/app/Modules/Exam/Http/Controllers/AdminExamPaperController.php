<?php

namespace App\Modules\Exam\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Exam\Models\ExamPaper;
use App\Modules\Exam\Services\ExamAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminExamPaperController extends Controller
{
    public function index(Request $request, ExamAdminService $service): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'in:draft,published,archived'],
            'keyword' => ['sometimes', 'string', 'max:100'],
        ]);

        return ApiResponse::success($service->papers($filters));
    }

    public function show(ExamPaper $paper, ExamAdminService $service): JsonResponse
    {
        return ApiResponse::success($service->presentPaper($paper));
    }

    public function store(Request $request, ExamAdminService $service): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $paper = $service->storePaper($admin, $this->validated($request));

        return ApiResponse::success($service->presentPaper($paper), 201, '试卷已创建。');
    }

    public function update(Request $request, ExamPaper $paper, ExamAdminService $service): JsonResponse
    {
        $paper = $service->updatePaper($paper, $this->validated($request));

        return ApiResponse::success($service->presentPaper($paper), 200, '试卷已更新。');
    }

    public function destroy(ExamPaper $paper, ExamAdminService $service): JsonResponse
    {
        $service->destroyPaper($paper);

        return ApiResponse::success(null, 200, '试卷已删除。');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'pass_score' => ['required', 'integer', 'min:1', 'max:100'],
            'max_attempts' => ['required', 'integer', 'min:1', 'max:20'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:240'],
            'status' => ['sometimes', 'in:draft,published,archived'],
            'questions' => ['present', 'array'],
            'questions.*.id' => ['required', 'string', 'size:26'],
            'questions.*.score' => ['required', 'integer', 'min:1', 'max:100'],
        ]);
    }
}
