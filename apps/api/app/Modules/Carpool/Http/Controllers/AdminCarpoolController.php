<?php

namespace App\Modules\Carpool\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Carpool\Models\CarpoolSignup;
use App\Modules\Carpool\Models\CarpoolTrip;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminCarpoolController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'campus_id' => ['nullable', 'integer', 'exists:campuses,id'],
            'status' => ['nullable', Rule::in([
                CarpoolTrip::STATUS_OPEN,
                CarpoolTrip::STATUS_FULL,
                CarpoolTrip::STATUS_CLOSED,
                CarpoolTrip::STATUS_CANCELLED,
                CarpoolTrip::STATUS_COMPLETED,
            ])],
            'keyword' => ['nullable', 'string', 'max:60'],
            'date' => ['nullable', 'date'],
        ]);

        $items = CarpoolTrip::query()
            ->with(['creator:id,public_id,nickname', 'joinedSignups:id,trip_id,user_id,status'])
            ->when($data['campus_id'] ?? null, fn ($query, $campusId) => $query->where('campus_id', $campusId))
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($data['date'] ?? null, fn ($query, $date) => $query->whereDate('depart_at', $date))
            ->when($data['keyword'] ?? null, fn ($query, $keyword) => $query->where(function ($inner) use ($keyword): void {
                $inner->where('origin', 'like', '%'.$keyword.'%')
                    ->orWhere('destination', 'like', '%'.$keyword.'%');
            }))
            ->orderByDesc('created_at')
            ->limit(200)
            ->get()
            ->map(fn (CarpoolTrip $trip) => $this->serialize($trip));

        return ApiResponse::success(['items' => $items]);
    }

    public function close(Request $request, CarpoolTrip $trip): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ($trip->status !== CarpoolTrip::STATUS_CLOSED) {
            $trip->update(['status' => CarpoolTrip::STATUS_CLOSED]);
        }

        $trip->load(['creator:id,public_id,nickname', 'joinedSignups:id,trip_id,user_id,status']);

        return ApiResponse::success($this->serialize($trip) + ['close_reason' => $data['reason'] ?? null]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(CarpoolTrip $trip): array
    {
        $joined = $trip->joinedSignups;

        return [
            'id' => $trip->public_id,
            'campus_id' => $trip->campus_id,
            'origin' => $trip->origin,
            'destination' => $trip->destination,
            'depart_at' => $trip->depart_at?->toDateTimeString(),
            'seats_total' => $trip->seats_total,
            'seats_taken' => $joined->count(),
            'price_per_person' => $trip->price_per_person === null ? null : (float) $trip->price_per_person,
            'vehicle_type' => $trip->vehicle_type,
            'contact_note' => $trip->contact_note,
            'description' => $trip->description,
            'status' => $trip->status,
            'creator' => [
                'id' => $trip->creator?->public_id,
                'nickname' => $trip->creator?->nickname,
            ],
            'participants' => $joined->map(fn (CarpoolSignup $signup) => [
                'user_id' => $signup->user_id,
                'remark' => $signup->remark,
            ])->values(),
            'created_at' => $trip->created_at?->toDateTimeString(),
        ];
    }
}
