<?php

namespace App\Modules\Yunlaba\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Yunlaba\Services\YunlabaAuthorizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class YunlabaAuthorizeController extends Controller
{
    public function context(Request $request, YunlabaAuthorizationService $service): JsonResponse
    {
        $data = $request->validate([
            'source' => ['required', 'string', 'max:80'],
            'uuid' => ['required', 'string', 'max:128'],
        ]);

        return ApiResponse::success($service->context($request->user(), trim($data['source']), trim($data['uuid'])));
    }

    public function store(Request $request, YunlabaAuthorizationService $service): JsonResponse
    {
        $data = $request->validate([
            'source' => ['required', 'string', 'max:80'],
            'uuid' => ['required', 'string', 'max:128'],
            'store_id' => ['required', 'string', 'size:26'],
            'state' => ['nullable', 'string', 'max:128'],
        ]);
        $result = $service->authorize(
            $request->user(),
            trim($data['source']),
            trim($data['uuid']),
            $data['store_id'],
            trim((string) ($data['state'] ?? '')),
        );
        $pending = $result['status'] === 'pending';

        return ApiResponse::success($result, $pending ? 202 : 200, $pending ? '店铺授权结果确认中。' : '店铺授权已完成。');
    }
}
