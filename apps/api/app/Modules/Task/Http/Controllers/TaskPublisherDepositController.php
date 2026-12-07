<?php

namespace App\Modules\Task\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Task\Models\TaskPublisher;
use App\Modules\Task\Services\PublisherDepositService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskPublisherDepositController extends Controller
{
    public function show(Request $request, PublisherDepositService $deposits): JsonResponse
    {
        /** @var TaskPublisher $publisher */ $publisher = $request->user();
        $publisher->loadMissing('linkedUser');
        if ($publisher->linkedUser === null) {
            return ApiResponse::error('DEPOSIT_ACCOUNT_NOT_APPLICABLE', '平台发布主体不适用保证金账户。', 404);
        }

        return ApiResponse::success($deposits->present($publisher->linkedUser));
    }
}
