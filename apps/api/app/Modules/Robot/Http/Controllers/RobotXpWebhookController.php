<?php

namespace App\Modules\Robot\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Robot\Services\RobotReplyService;
use App\Modules\Robot\Services\XpRobotSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RobotXpWebhookController extends Controller
{
    public function inbound(
        Request $request,
        XpRobotSettingsService $settings,
        RobotReplyService $replies,
    ): JsonResponse {
        $token = (string) $request->query('token', '');
        if (! $settings->inboundTokenMatches($token)) {
            return ApiResponse::error('ROBOT_WEBHOOK_UNAUTHORIZED', 'Webhook 令牌无效。', 401);
        }

        return ApiResponse::success($replies->handleInbound($request->all()));
    }
}
