<?php

namespace App\Modules\Yunlaba\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Yunlaba\Services\YunlabaCallbackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class YunlabaCallbackController extends Controller
{
    public function store(Request $request, YunlabaCallbackService $callbacks): JsonResponse
    {
        $result = $callbacks->handle($request->all());
        if (! $result['accepted']) {
            return ApiResponse::error(
                'YUNLABA_CALLBACK_'.strtoupper($result['result']),
                $result['message'],
                $result['http_status'],
            );
        }

        return ApiResponse::success($result, $result['http_status'], $result['message']);
    }
}
