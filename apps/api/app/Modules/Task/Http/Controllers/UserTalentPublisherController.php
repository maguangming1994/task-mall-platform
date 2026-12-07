<?php

namespace App\Modules\Task\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Task\Services\PublisherDepositService;
use App\Modules\Task\Services\TalentPublisherApplicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class UserTalentPublisherController extends Controller
{
    public function show(Request $request, TalentPublisherApplicationService $applications, PublisherDepositService $deposits): JsonResponse
    {
        /** @var User $user */ $user = $request->user();

        return ApiResponse::success([
            ...$applications->present($user),
            'deposit_account' => $deposits->present($user),
        ]);
    }

    public function store(Request $request, TalentPublisherApplicationService $applications): JsonResponse
    {
        $data = $request->validate(['reason' => ['sometimes', 'nullable', 'string', 'max:2000']]);
        $key = (string) $request->header('Idempotency-Key');
        if (strlen($key) < 12 || strlen($key) > 128) {
            $key = (string) Str::ulid();
        }
        $application = $applications->apply($request->user(), $data['reason'] ?? null, $key);

        return ApiResponse::success(['id' => $application->public_id, 'status' => $application->status], 201);
    }
}
