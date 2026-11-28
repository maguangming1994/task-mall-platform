<?php

namespace App\Modules\Course\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Course\Services\CourseApplicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CourseApplicationController extends Controller
{
    public function __construct(private readonly CourseApplicationService $applications) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(['tutor', 'class_teacher'])],
            'real_name' => ['required', 'string', 'max:40'],
            'identity_type' => ['required', 'string', 'max:24'],
            'materials' => ['required', 'array', 'min:1'],
            'materials.*' => ['string', 'max:500'],
            'intro' => ['nullable', 'string', 'max:500'],
        ]);

        $application = $this->applications->apply($request->user(), $data['role'], $data);

        return ApiResponse::success([
            'application' => $this->applications->present($application),
        ], 201);
    }

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success([
            'items' => $this->applications->mine($request->user()),
        ]);
    }
}
