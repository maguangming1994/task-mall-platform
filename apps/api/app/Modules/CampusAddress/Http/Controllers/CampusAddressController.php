<?php

namespace App\Modules\CampusAddress\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\CampusAddress\Services\CampusAddressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CampusAddressController extends Controller
{
    public function show(Request $request, CampusAddressService $addresses): JsonResponse
    {
        return ApiResponse::success($addresses->publicConfig($request->user()));
    }
}
