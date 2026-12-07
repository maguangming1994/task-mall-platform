<?php

namespace App\Modules\Circle\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleMember;
use App\Modules\Circle\Services\CirclePostHighlightService;
use App\Modules\Community\Models\CommunityPost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CirclePostController extends Controller
{
    public function highlight(
        Request $request,
        Circle $circle,
        CommunityPost $post,
        CirclePostHighlightService $highlightService,
    ): JsonResponse {
        $this->assertVisible($request, $circle);
        if ($post->status !== 'published' || ! $post->circles()->where('circles.id', $circle->id)->exists()) {
            abort(404);
        }

        $member = CircleMember::query()
            ->where('circle_id', $circle->id)
            ->where('user_id', $request->user()->id)
            ->where('status', CircleMember::STATUS_ACTIVE)
            ->first();
        if ($member === null || $member->role !== CircleMember::ROLE_OWNER) {
            return ApiResponse::error('CIRCLE_OWNER_ONLY', '仅圈主可以管理圈子动态。', 403);
        }

        $data = $request->validate([
            'pinned' => ['nullable', 'boolean', 'required_without_all:featured,pin_order'],
            'featured' => ['nullable', 'boolean', 'required_without_all:pinned,pin_order'],
            'pin_order' => ['nullable', 'integer', 'min:0', 'max:9999', 'required_without_all:pinned,featured'],
            'pinned_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'featured_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
        ]);

        $post = $highlightService->update(
            $circle,
            $post,
            $data,
            'user',
            $request->user()->id,
            (string) ($request->user()->nickname ?? $request->user()->name ?? '用户'),
        );

        return ApiResponse::success($this->payload($post));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(CommunityPost $post): array
    {
        $now = now();

        return [
            'id' => $post->public_id,
            'is_pinned' => $post->circle_pinned_at !== null
                && ($post->circle_pinned_until === null || $post->circle_pinned_until->greaterThan($now)),
            'is_featured' => $post->circle_featured_at !== null
                && ($post->circle_featured_until === null || $post->circle_featured_until->greaterThan($now)),
            'circle_pinned_at' => $post->circle_pinned_at?->toDateTimeString(),
            'circle_pinned_until' => $post->circle_pinned_until?->toDateTimeString(),
            'circle_featured_at' => $post->circle_featured_at?->toDateTimeString(),
            'circle_featured_until' => $post->circle_featured_until?->toDateTimeString(),
            'circle_pin_order' => (int) ($post->circle_pin_order ?? 0),
        ];
    }

    private function assertVisible(Request $request, Circle $circle): void
    {
        if (! $circle->is_published) {
            abort(404);
        }
        if ($circle->campus_id !== null && $circle->campus_id !== $request->attributes->get('campus_database_id')) {
            abort(404);
        }
    }
}
