<?php

namespace App\Modules\Course\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Circle\Support\CircleRequestContext;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseEnrollment;
use App\Modules\Course\Services\CourseEnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CourseEnrollmentController extends Controller
{
    public function __construct(private readonly CourseEnrollmentService $enrollments) {}

    public function store(Request $request, string $course): JsonResponse
    {
        $data = $request->validate([
            'method' => ['nullable', Rule::in(['wallet', 'wechat', 'saobei'])],
            'scene' => ['nullable', 'string', 'max:32'],
        ]);

        $model = Course::query()
            ->withoutGlobalScope('campus_context')
            ->where('public_id', $course)
            ->firstOrFail();

        $result = $this->enrollments->enroll($request->user(), $model, $this->idempotencyKey($request), [
            'method' => $data['method'] ?? null,
            'scene' => $data['scene'] ?? 'wechat-mini',
            'idempotency_key' => $this->idempotencyKey($request),
            ...CircleRequestContext::enrollmentOptions($request),
        ]);

        return ApiResponse::success($result, 201);
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', 'string', 'max:24'],
        ]);

        return ApiResponse::success([
            'items' => $this->enrollments->mine($request->user(), $data['status'] ?? null),
        ]);
    }

    public function show(CourseEnrollment $enrollment): JsonResponse
    {
        return ApiResponse::success($this->enrollments->present($enrollment->load('course.category', 'course.tutor')));
    }

    public function pay(Request $request, CourseEnrollment $enrollment): JsonResponse
    {
        $data = $request->validate([
            'method' => ['required', Rule::in(['wallet', 'wechat', 'saobei'])],
            'scene' => ['nullable', 'string', 'max:32'],
        ]);

        return ApiResponse::success($this->enrollments->pay($request->user(), $enrollment, [
            'method' => $data['method'],
            'scene' => $data['scene'] ?? 'wechat-mini',
            'idempotency_key' => $this->idempotencyKey($request),
        ]));
    }

    public function cancel(Request $request, CourseEnrollment $enrollment): JsonResponse
    {
        return ApiResponse::success([
            'enrollment' => $this->enrollments->present(
                $this->enrollments->cancel($request->user(), $enrollment)->load('course'),
            ),
        ]);
    }

    private function idempotencyKey(Request $request): string
    {
        $key = (string) $request->header('Idempotency-Key');
        if (strlen($key) < 12) {
            $key = (string) $request->input('idempotency_key', '');
        }
        abort_unless(strlen($key) >= 12, 422, '缺少有效的 Idempotency-Key。');

        return $key;
    }
}
