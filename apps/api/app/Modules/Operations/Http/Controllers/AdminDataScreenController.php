<?php

namespace App\Modules\Operations\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Operations\Services\DataScreenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminDataScreenController extends Controller
{
    public function show(Request $request, DataScreenService $service): JsonResponse
    {
        $data = $request->validate([
            'campus_public_id' => ['nullable', 'string', 'exists:campuses,public_id'],
            'days' => ['nullable', 'integer', 'in:1,7,30'],
            'refresh' => ['nullable', 'boolean'],
        ]);

        $campusId = null;
        if (! empty($data['campus_public_id'])) {
            $campusId = DB::table('campuses')->where('public_id', $data['campus_public_id'])->value('id');
        }

        return ApiResponse::success($service->data(
            $campusId !== null ? (int) $campusId : null,
            isset($data['days']) ? (int) $data['days'] : 7,
            $request->boolean('refresh'),
        ));
    }
}
