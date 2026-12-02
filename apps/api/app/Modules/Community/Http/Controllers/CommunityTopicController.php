<?php

namespace App\Modules\Community\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Community\Services\CommunityTopicService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommunityTopicController extends Controller
{
    public function current(Request $request, CommunityTopicService $service): JsonResponse
    {
        $campusId = $request->attributes->get('campus_database_id');

        return ApiResponse::success(['topic' => $service->current(is_int($campusId) ? $campusId : null)]);
    }
}
