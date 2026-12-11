<?php

namespace App\Modules\Cps\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cps\Services\CpsCallbackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CpsCallbackController extends Controller
{
    public function store(Request $request, CpsCallbackService $service): JsonResponse
    {
        $result = $service->handle(
            $request->all(),
            $request->header('X-Cps-Signature'),
            $request->header('X-Cps-Timestamp'),
        );
        if (! $result['ok']) {
            return response()->json(['code' => 1, 'msg' => $result['message']], $result['status'] ?? 500);
        }

        return response()->json(['code' => 0, 'msg' => 'success']);
    }
}
