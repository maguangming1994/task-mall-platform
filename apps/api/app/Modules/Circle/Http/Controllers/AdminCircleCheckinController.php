<?php

namespace App\Modules\Circle\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleCheckin;
use App\Modules\Circle\Services\CircleCheckinService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminCircleCheckinController extends Controller
{
    public function index(Request $request, Circle $circle, CircleCheckinService $service): JsonResponse
    {
        $filters = $request->validate([
            'keyword' => ['nullable', 'string', 'max:60'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', ...($request->filled('start_date') ? ['after_or_equal:start_date'] : [])],
            'sync' => ['nullable', 'in:synced,private'],
            'reward' => ['nullable', 'in:granted,none'],
            'page' => ['integer', 'min:1'],
            'page_size' => ['integer', 'between:1,100'],
        ]);

        $query = CircleCheckin::query()->where('circle_id', $circle->id);
        if (($keyword = $filters['keyword'] ?? '') !== '') {
            $query->whereHas('user', fn ($user) => $user->where(function ($q) use ($keyword) {
                $q->where('public_id', $keyword)->orWhere('nickname', 'like', '%'.$keyword.'%');
            }));
        }
        if (isset($filters['start_date'])) {
            $query->where('checkin_date', '>=', $filters['start_date']);
        }
        if (isset($filters['end_date'])) {
            $query->whereDate('checkin_date', '<=', $filters['end_date']);
        }
        if (isset($filters['sync'])) {
            if ($filters['sync'] === 'synced') {
                $query->whereNotNull('synced_post_id');
            } else {
                $query->whereNull('synced_post_id');
            }
        }
        if (isset($filters['reward'])) {
            $query->where('reward_points', $filters['reward'] === 'granted' ? '>' : '=', 0);
        }

        $stats = (clone $query)->toBase()->selectRaw(
            'count(*) as records, count(distinct user_id) as participants, count(synced_post_id) as synced, sum(reward_points) as points'
        )->first();
        $page = (int) ($filters['page'] ?? 1);
        $size = (int) ($filters['page_size'] ?? 20);
        $items = $query->with(['user:id,public_id,nickname', 'syncedPost:id,public_id,status,visibility,content'])
            ->orderByDesc('checkin_date')->orderByDesc('id')->forPage($page, $size)->get()
            ->map(function (CircleCheckin $row) {
                $post = $row->syncedPost;

                return [
                    'id' => $row->public_id,
                    'user_id' => $row->user?->public_id,
                    'nickname' => $row->user?->nickname ?: '同学',
                    'checkin_date' => $row->checkin_date->toDateString(),
                    'created_at' => $row->created_at?->toDateTimeString(),
                    'reward_points' => $row->reward_points,
                    'post_id' => $post?->public_id,
                    'post_status' => $post?->status,
                    // 未公开的学习笔记和私人附件不进入运营报表。
                    'content' => $post?->status === 'published' && $post->visibility === 'public' ? $post->content : null,
                ];
            });

        return ApiResponse::success([
            'items' => $items,
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => (int) $stats->records],
            'stats' => ['participants' => (int) $stats->participants, 'synced' => (int) $stats->synced, 'points' => (int) $stats->points],
            'reward_points' => $service->rewardPoints(),
        ]);
    }
}
