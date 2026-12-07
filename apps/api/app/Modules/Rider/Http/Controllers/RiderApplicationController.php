<?php

namespace App\Modules\Rider\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Rider\Models\RiderApplication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RiderApplicationController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $application = RiderApplication::query()
            ->where('user_id', $request->user()->id)
            ->first();

        return ApiResponse::success([
            'application' => $application === null ? null : $this->serialize($application),
            'can_take_orders' => $application?->status === RiderApplication::STATUS_APPROVED,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'real_name' => ['required', 'string', 'max:40'],
            'phone' => ['required', 'string', 'regex:/^1[3-9]\d{9}$/'],
            'student_no' => ['required', 'string', 'max:40'],
            'id_card_no' => ['required', 'string', 'regex:/^\d{17}[\dXx]$/'],
            'id_card_front_url' => ['required', 'string', 'max:255'],
            'id_card_back_url' => ['required', 'string', 'max:255'],
            'student_card_url' => ['nullable', 'string', 'max:255'],
        ]);

        $user = $request->user();
        $application = RiderApplication::query()->where('user_id', $user->id)->first();

        if ($application !== null && $application->status === RiderApplication::STATUS_APPROVED) {
            throw ValidationException::withMessages(['application' => ['骑手认证已通过，无需重复提交。']]);
        }
        if ($application !== null && $application->status === RiderApplication::STATUS_PENDING) {
            throw ValidationException::withMessages(['application' => ['申请正在审核中，请耐心等待。']]);
        }

        $payload = [
            ...$data,
            'campus_id' => $request->attributes->get('campus_database_id'),
            'status' => RiderApplication::STATUS_PENDING,
            'review_note' => null,
            'reviewer_admin_id' => null,
            'reviewed_at' => null,
        ];

        if ($application === null) {
            $application = RiderApplication::query()->create(['user_id' => $user->id] + $payload);
        } else {
            $application->update($payload);
        }

        return ApiResponse::success([
            'application' => $this->serialize($application->fresh()),
            'can_take_orders' => false,
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(RiderApplication $application): array
    {
        return [
            'id' => $application->public_id,
            'real_name' => $application->real_name,
            'phone' => substr($application->phone, 0, 3).'****'.substr($application->phone, -4),
            'student_no' => $application->student_no,
            'id_card_no' => $application->maskedIdCardNo(),
            'id_card_front_url' => $application->id_card_front_url,
            'id_card_back_url' => $application->id_card_back_url,
            'student_card_url' => $application->student_card_url,
            'status' => $application->status,
            'review_note' => $application->review_note,
            'reviewed_at' => $application->reviewed_at?->toDateTimeString(),
            'created_at' => $application->created_at?->toDateTimeString(),
        ];
    }
}
