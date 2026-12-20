<?php

namespace App\Modules\Carpool\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Carpool\Models\CarpoolSignup;
use App\Modules\Carpool\Models\CarpoolTrip;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CarpoolController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'origin' => ['nullable', 'string', 'max:60'],
            'destination' => ['nullable', 'string', 'max:60'],
            'date' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in([CarpoolTrip::STATUS_OPEN, CarpoolTrip::STATUS_FULL, CarpoolTrip::STATUS_CLOSED])],
            'scope' => ['nullable', Rule::in(['created', 'joined'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $user = $request->user();
        if (($data['scope'] ?? null) !== null && $user === null) {
            return ApiResponse::error('UNAUTHENTICATED', '请先登录后查看我的行程。', 401);
        }

        $campusId = $request->attributes->get('campus_database_id');
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);

        $query = CarpoolTrip::query()
            ->with(['creator:id,public_id,nickname', 'joinedSignups:id,trip_id,user_id,status'])
            ->when(
                is_int($campusId),
                fn ($inner) => $inner->where(fn ($nested) => $nested->where('campus_id', $campusId)->orWhereNull('campus_id')),
                fn ($inner) => $inner->whereNull('campus_id'),
            )
            ->when($data['status'] ?? null, fn ($inner, $status) => $inner->where('status', $status), function ($inner) use ($data): void {
                if (($data['scope'] ?? null) === null) {
                    $inner->whereIn('status', [CarpoolTrip::STATUS_OPEN, CarpoolTrip::STATUS_FULL]);
                }
            })
            ->when($data['origin'] ?? null, fn ($inner, $origin) => $inner->where('origin', 'like', '%'.$origin.'%'))
            ->when($data['destination'] ?? null, fn ($inner, $destination) => $inner->where('destination', 'like', '%'.$destination.'%'))
            ->when($data['date'] ?? null, fn ($inner, $date) => $inner->whereDate('depart_at', $date))
            ->when(($data['scope'] ?? null) === 'created', fn ($inner) => $inner->where('creator_user_id', $user->id))
            ->when(($data['scope'] ?? null) === 'joined', fn ($inner) => $inner->whereHas('joinedSignups', fn ($signup) => $signup->where('user_id', $user->id)))
            ->orderBy('depart_at')
            ->orderByDesc('id');

        $total = (clone $query)->count();
        $items = $query->forPage($page, $size)->get()->map(fn (CarpoolTrip $trip) => $this->item($trip, $user));

        return ApiResponse::success([
            'items' => $items,
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total, 'has_more' => $page * $size < $total],
        ]);
    }

    public function show(Request $request, CarpoolTrip $trip): JsonResponse
    {
        $this->assertVisible($request, $trip);
        $trip->load(['creator:id,public_id,nickname', 'joinedSignups.user:id,public_id,nickname']);

        return ApiResponse::success($this->detail($trip, $request->user()));
    }

    private function detail(CarpoolTrip $trip, mixed $user): array
    {
        $data = $this->item($trip, $user);
        $data['participants'] = ($data['is_mine'] || $data['joined_by_me'] ? $trip->joinedSignups : collect())
            ->map(fn (CarpoolSignup $signup) => [
                'user_id' => $signup->user?->public_id,
                'nickname' => $signup->user?->nickname ?: '同学',
                'remark' => $data['is_mine'] || $signup->user_id === $user?->id ? $signup->remark : null,
            ])
            ->values();
        $data['can_join'] = $trip->status === CarpoolTrip::STATUS_OPEN && $data['seats_left'] > 0;

        return $data;
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'origin' => ['required', 'string', 'max:120'],
            'destination' => ['required', 'string', 'max:120'],
            'depart_at' => ['required', 'date', 'after:now'],
            'seats_total' => ['required', 'integer', 'min:2', 'max:8'],
            'price_per_person' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'vehicle_type' => ['nullable', 'string', 'max:32'],
            'contact_note' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $user = $request->user();
        $trip = DB::transaction(function () use ($data, $request, $user): CarpoolTrip {
            $trip = CarpoolTrip::query()->create([
                ...$data,
                'campus_id' => $request->attributes->get('campus_database_id'),
                'creator_user_id' => $user->id,
                'seats_taken' => 1,
                'status' => CarpoolTrip::STATUS_OPEN,
            ]);
            CarpoolSignup::query()->create([
                'trip_id' => $trip->id,
                'user_id' => $user->id,
                'status' => CarpoolSignup::STATUS_JOINED,
            ]);

            return $trip;
        });

        $trip->load(['creator:id,public_id,nickname', 'joinedSignups:id,trip_id,user_id,status']);

        return ApiResponse::success($this->item($trip, $user), 201);
    }

    public function cancel(Request $request, CarpoolTrip $trip): JsonResponse
    {
        $user = $request->user();
        if ($trip->creator_user_id !== $user->id) {
            return ApiResponse::error('FORBIDDEN', '只有发起人可以取消行程。', 403);
        }
        $trip = DB::transaction(function () use ($trip): CarpoolTrip {
            $locked = CarpoolTrip::query()->lockForUpdate()->findOrFail($trip->id);
            if ($locked->status === CarpoolTrip::STATUS_CANCELLED) {
                return $locked;
            }
            if (! in_array($locked->status, [CarpoolTrip::STATUS_OPEN, CarpoolTrip::STATUS_FULL], true)) {
                throw ValidationException::withMessages(['trip' => ['行程已结束，无法取消。']]);
            }
            $locked->update(['status' => CarpoolTrip::STATUS_CANCELLED]);

            return $locked;
        });
        $trip->load(['creator:id,public_id,nickname', 'joinedSignups.user:id,public_id,nickname']);

        return ApiResponse::success($this->detail($trip, $user));
    }

    public function join(Request $request, CarpoolTrip $trip): JsonResponse
    {
        $user = $request->user();

        DB::transaction(function () use ($trip, $user): void {
            $locked = CarpoolTrip::query()->lockForUpdate()->findOrFail($trip->id);
            if (in_array($locked->status, [CarpoolTrip::STATUS_CANCELLED, CarpoolTrip::STATUS_CLOSED, CarpoolTrip::STATUS_COMPLETED], true)) {
                throw ValidationException::withMessages(['trip' => ['该行程已结束，无法报名。']]);
            }

            $signup = CarpoolSignup::query()->firstOrNew(['trip_id' => $locked->id, 'user_id' => $user->id]);
            if ($signup->exists && $signup->status === CarpoolSignup::STATUS_JOINED) {
                return;
            }

            $joinedCount = CarpoolSignup::query()
                ->where('trip_id', $locked->id)
                ->where('status', CarpoolSignup::STATUS_JOINED)
                ->count();
            if ($joinedCount >= $locked->seats_total) {
                throw ValidationException::withMessages(['trip' => ['座位已满，无法报名。']]);
            }

            $signup->fill(['status' => CarpoolSignup::STATUS_JOINED]);
            $signup->save();

            $locked->update([
                'seats_taken' => $joinedCount + 1,
                'status' => $joinedCount + 1 >= $locked->seats_total ? CarpoolTrip::STATUS_FULL : CarpoolTrip::STATUS_OPEN,
            ]);
        });

        $trip->refresh()->load(['creator:id,public_id,nickname', 'joinedSignups.user:id,public_id,nickname']);

        return ApiResponse::success($this->detail($trip, $user));
    }

    public function leave(Request $request, CarpoolTrip $trip): JsonResponse
    {
        $user = $request->user();
        if ($trip->creator_user_id === $user->id) {
            throw ValidationException::withMessages(['trip' => ['发起人不能退出，请直接取消行程。']]);
        }

        DB::transaction(function () use ($trip, $user): void {
            $locked = CarpoolTrip::query()->lockForUpdate()->findOrFail($trip->id);
            if (! in_array($locked->status, [CarpoolTrip::STATUS_OPEN, CarpoolTrip::STATUS_FULL], true)) {
                throw ValidationException::withMessages(['trip' => ['行程已结束，无法取消报名。']]);
            }
            $signup = CarpoolSignup::query()
                ->where('trip_id', $locked->id)
                ->where('user_id', $user->id)
                ->first();
            if ($signup === null || $signup->status !== CarpoolSignup::STATUS_JOINED) {
                return;
            }
            $signup->update(['status' => CarpoolSignup::STATUS_CANCELLED]);
            $joinedCount = CarpoolSignup::query()
                ->where('trip_id', $locked->id)
                ->where('status', CarpoolSignup::STATUS_JOINED)
                ->count();
            $locked->update([
                'seats_taken' => $joinedCount,
                'status' => $joinedCount >= $locked->seats_total ? CarpoolTrip::STATUS_FULL : CarpoolTrip::STATUS_OPEN,
            ]);
        });

        $trip->refresh()->load(['creator:id,public_id,nickname', 'joinedSignups.user:id,public_id,nickname']);

        return ApiResponse::success($this->detail($trip, $user));
    }

    private function assertVisible(Request $request, CarpoolTrip $trip): void
    {
        $campusId = $request->attributes->get('campus_database_id');
        $user = $request->user();
        if ($user === null) {
            // 分享链接允许未登录同学查看行程本身，但仍按请求校区隔离：缺少校区上下文或跨校区一律按不存在处理。
            if ($trip->campus_id === null) {
                return;
            }
            if (! is_int($campusId) || $trip->campus_id !== $campusId) {
                abort(404);
            }

            return;
        }
        if ($trip->creator_user_id === $user->id) {
            return;
        }
        if ($trip->campus_id === null) {
            return;
        }
        if (! is_int($campusId) || $trip->campus_id !== $campusId) {
            abort(404);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function item(CarpoolTrip $trip, mixed $viewer): array
    {
        $joined = $trip->relationLoaded('joinedSignups')
            ? $trip->joinedSignups
            : $trip->joinedSignups()->get();
        $joinedCount = $joined->count();

        return [
            'id' => $trip->public_id,
            'origin' => $trip->origin,
            'destination' => $trip->destination,
            'depart_at' => $trip->depart_at?->toIso8601String(),
            'seats_total' => $trip->seats_total,
            'seats_taken' => $joinedCount,
            'seats_left' => max(0, $trip->seats_total - $joinedCount),
            'price_per_person' => $trip->price_per_person === null ? null : (float) $trip->price_per_person,
            'vehicle_type' => $trip->vehicle_type,
            'contact_note' => $viewer !== null && ($trip->creator_user_id === $viewer->id
                || $joined->contains(fn (CarpoolSignup $signup) => $signup->user_id === $viewer->id))
                ? $trip->contact_note : null,
            'description' => $trip->description,
            'status' => $trip->status,
            'creator' => [
                'id' => $trip->creator?->public_id,
                'nickname' => $trip->creator?->nickname ?: '同学',
            ],
            'is_mine' => $viewer !== null && $trip->creator_user_id === $viewer->id,
            'joined_by_me' => $viewer !== null && $joined->contains(fn (CarpoolSignup $signup) => $signup->user_id === $viewer->id),
            'created_at' => $trip->created_at?->toIso8601String(),
        ];
    }
}
