<?php

namespace App\Modules\Circle\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleCheckin;
use App\Modules\Circle\Models\CircleMember;
use App\Modules\Circle\Services\CircleCheckinService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 圈内学习打卡：状态、提交与历史记录。
 */
class CircleCheckinController extends Controller
{
    public function show(Request $request, Circle $circle, CircleCheckinService $service): JsonResponse
    {
        $this->requireMember($request, $circle);

        return ApiResponse::success($service->status($request->user(), $circle));
    }

    public function store(Request $request, Circle $circle, CircleCheckinService $service): JsonResponse
    {
        $member = $this->requireMember($request, $circle);
        if ($muted = $member->mutePayload()) {
            return ApiResponse::error(
                'CIRCLE_MUTED',
                '你已被圈管理员禁言，'.$member->muted_until?->format('Y-m-d H:i').' 后可再次打卡。',
                403,
                $muted,
            );
        }

        $data = $request->validate([
            'content' => ['required', 'string', 'max:'.CircleCheckinService::CONTENT_MAX],
            'image_file_ids' => ['nullable', 'array', 'max:'.CircleCheckinService::MAX_IMAGES],
            'image_file_ids.*' => ['string', 'size:26'],
            'sync_to_circle' => ['nullable', 'boolean'],
        ]);
        if (CircleCheckin::query()
            ->where('circle_id', $circle->id)
            ->where('user_id', $request->user()->id)
            ->whereDate('checkin_date', today())
            ->exists()) {
            return ApiResponse::error('CIRCLE_CHECKIN_DONE', '今天已经打过卡了，明天再来。', 422);
        }

        return ApiResponse::success($service->submit($request->user(), $circle, $data), 201);
    }

    public function history(Request $request, Circle $circle, CircleCheckinService $service): JsonResponse
    {
        $this->requireMember($request, $circle);
        $data = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);

        $query = CircleCheckin::query()
            ->with('syncedPost:id,public_id')
            ->where('circle_id', $circle->id)
            ->where('user_id', $request->user()->id);
        $total = (clone $query)->count();
        $items = $query->orderByDesc('checkin_date')
            ->forPage($page, $size)
            ->get()
            ->map(fn (CircleCheckin $item) => [
                'id' => $item->public_id,
                'checkin_date' => $item->checkin_date->toDateString(),
                'content' => $item->content,
                'reward_points' => (int) $item->reward_points,
                'synced_post_id' => $item->syncedPost?->public_id,
                'synced_post_status' => $item->syncedPost?->status,
                'created_at' => $item->created_at?->toDateTimeString(),
            ])
            ->values();

        return ApiResponse::success([
            'items' => $items,
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total, 'has_more' => $page * $size < $total],
        ]);
    }

    private function requireMember(Request $request, Circle $circle): CircleMember
    {
        if (! $circle->is_published) {
            abort(404);
        }
        if (! $circle->isCodeEntry()
            && $circle->campus_id !== null
            && $circle->campus_id !== $request->attributes->get('campus_database_id')) {
            abort(404);
        }

        $user = $request->user();
        $member = $user === null ? null : CircleMember::query()
            ->where('circle_id', $circle->id)
            ->where('user_id', $user->id)
            ->where('status', CircleMember::STATUS_ACTIVE)
            ->first();
        if ($member === null) {
            abort(response()->json([
                'code' => 'CIRCLE_MEMBERSHIP_REQUIRED',
                'message' => '加入圈子后才能打卡。',
                'data' => null,
            ], 403));
        }

        return $member;
    }
}
