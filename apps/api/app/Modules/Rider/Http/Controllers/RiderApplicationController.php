<?php

namespace App\Modules\Rider\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\ExpressPickup\Services\ExpressPickupRunnerService;
use App\Modules\Rider\Models\RiderApplication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RiderApplicationController extends Controller
{
    public function show(Request $request, ExpressPickupRunnerService $runners): JsonResponse
    {
        $application = RiderApplication::query()
            ->where('user_id', $request->user()->id)
            ->first();

        $runner = $runners->current($request->user());
        $otherCampus = $application !== null && (int) $application->campus_id !== (int) $request->user()->campus_id;

        return ApiResponse::success([
            'other_campus' => $otherCampus,
            'runner_status' => $runner?->status,
            'runner_reason' => $runner?->reject_reason,
            'application' => $otherCampus || $application === null ? null : $this->serialize($application),
            'can_take_orders' => $runner?->status === 'active',
        ]);
    }

    public function store(Request $request, ExpressPickupRunnerService $runners): JsonResponse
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
        if (! $user->campus_id) {
            throw ValidationException::withMessages(['campus' => ['请先绑定学校。']]);
        }
        $runner = $runners->current($user);
        if ($runner?->status === 'suspended') {
            throw ValidationException::withMessages(['runner' => ['接单资格已暂停，请联系管理员恢复。']]);
        }
        $application = RiderApplication::query()->where('user_id', $user->id)->first();

        if ($application !== null && $application->status === RiderApplication::STATUS_APPROVED) {
            throw ValidationException::withMessages(['application' => ['骑手认证已通过，无需重复提交。']]);
        }
        if ($application !== null && $application->status === RiderApplication::STATUS_PENDING) {
            throw ValidationException::withMessages(['application' => ['申请正在审核中，请耐心等待。']]);
        }

        $payload = [
            ...$data,
            'campus_id' => $user->campus_id,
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
            'can_take_orders' => $runner?->status === 'active',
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
