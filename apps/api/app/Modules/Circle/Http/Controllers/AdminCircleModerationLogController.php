<?php

namespace App\Modules\Circle\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleModerationLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminCircleModerationLogController extends Controller
{
    private const ACTIONS = [
        'pin' => '置顶',
        'unpin' => '取消置顶',
        'feature' => '设为精华',
        'unfeature' => '取消精华',
        'pin_order' => '调整置顶排序',
        'owner_assigned' => '设置圈主',
        'owner_removed' => '取消圈主',
        'owner_transferred' => '转让圈主',
        'announcement_updated' => '更新公告',
        'announcement_reminded' => '提醒未读成员',
        'settings_updated' => '更新圈子设置',
        'member_role_updated' => '调整成员角色',
        'member_removed' => '移出成员',
        'member_removed_batch' => '批量移出成员',
        'member_muted' => '禁言成员',
        'member_unmuted' => '解除禁言',
    ];

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'circle_id' => ['nullable', 'string', 'size:26'],
            'action' => ['nullable', Rule::in(array_keys(self::ACTIONS))],
            'actor_type' => ['nullable', Rule::in(['user', 'admin', 'system'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);

        $query = CircleModerationLog::query()
            ->with('circle:id,public_id,name')
            ->when($data['circle_id'] ?? null, function ($query, $publicId): void {
                $circle = Circle::query()->where('public_id', $publicId)->first();
                $query->where('circle_id', $circle?->id ?? 0);
            })
            ->when($data['action'] ?? null, fn ($query, $action) => $query->where('action', $action))
            ->when($data['actor_type'] ?? null, fn ($query, $type) => $query->where('actor_type', $type));

        $total = (clone $query)->count();
        $items = $query->orderByDesc('created_at')->orderByDesc('id')->forPage($page, $size)->get()
            ->map(fn (CircleModerationLog $log) => [
                'id' => $log->id,
                'circle_id' => $log->circle?->public_id,
                'circle_name' => $log->metadata['circle_name'] ?? $log->circle?->name,
                'post_id' => $log->metadata['post_public_id'] ?? null,
                'post_title' => $log->metadata['post_title'] ?? null,
                'actor_type' => $log->actor_type,
                'actor_name' => $log->actor_name,
                'action' => $log->action,
                'action_label' => self::ACTIONS[$log->action] ?? $log->action,
                'metadata' => $log->metadata,
                'created_at' => $log->created_at?->toDateTimeString(),
            ]);

        return ApiResponse::success([
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'page_size' => $size,
                'total' => $total,
                'has_more' => $page * $size < $total,
            ],
        ]);
    }
}
