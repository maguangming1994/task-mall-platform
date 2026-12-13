<?php

namespace App\Modules\Circle\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleMember;
use App\Modules\Circle\Services\CirclePostHighlightService;
use App\Modules\Community\Models\CommunityComment;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Community\Models\CommunityPostLike;
use App\Modules\Community\Services\CommunityContentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
        if ($member === null || ! $member->isManager()) {
            return ApiResponse::error('CIRCLE_MANAGER_ONLY', '仅圈主与管理员可以管理圈子动态。', 403);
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

    /** 圈内点赞：仅本圈成员可操作，重复点赞保持幂等 */
    public function like(Request $request, Circle $circle, CommunityPost $post): JsonResponse
    {
        $this->requireMember($request, $circle);
        $this->assertPostInCircle($circle, $post);

        DB::transaction(function () use ($request, $post): void {
            $like = CommunityPostLike::query()->firstOrCreate([
                'community_post_id' => $post->id,
                'user_id' => $request->user()->id,
            ]);
            if ($like->wasRecentlyCreated) {
                CommunityPost::query()->whereKey($post->id)->increment('like_count');
            }
        }, 3);

        return ApiResponse::success($this->likeState($request, $post->fresh()));
    }

    /** 圈内取消点赞 */
    public function unlike(Request $request, Circle $circle, CommunityPost $post): JsonResponse
    {
        $this->requireMember($request, $circle);
        $this->assertPostInCircle($circle, $post);

        DB::transaction(function () use ($request, $post): void {
            $deleted = CommunityPostLike::query()
                ->where('community_post_id', $post->id)
                ->where('user_id', $request->user()->id)
                ->delete();
            if ($deleted > 0) {
                CommunityPost::query()->whereKey($post->id)->where('like_count', '>', 0)->decrement('like_count');
            }
        }, 3);

        return ApiResponse::success($this->likeState($request, $post->fresh()));
    }

    /** 圈内评论列表：仅本圈成员可查看已发布评论 */
    public function comments(Request $request, Circle $circle, CommunityPost $post): JsonResponse
    {
        $this->requireMember($request, $circle);
        $this->assertPostInCircle($circle, $post);
        $data = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);

        $query = CommunityComment::query()
            ->where('community_post_id', $post->id)
            ->where('status', 'published')
            ->oldest();
        $total = (clone $query)->count();
        $comments = $query->forPage($page, $size)->get();

        $users = User::query()
            ->whereIn('id', $comments->pluck('user_id')->unique()->values())
            ->get(['id', 'public_id', 'nickname'])
            ->keyBy('id');
        $parentIds = $comments->pluck('parent_comment_id')->filter()->unique()->values();
        $parentPublicIds = $parentIds->isEmpty()
            ? collect()
            : CommunityComment::query()->whereIn('id', $parentIds)->pluck('public_id', 'id');

        return ApiResponse::success([
            'items' => $comments->map(function (CommunityComment $comment) use ($users, $parentPublicIds): array {
                $author = $users->get($comment->user_id);

                return [
                    'id' => $comment->public_id,
                    'content' => $comment->content,
                    'author' => ['id' => $author?->public_id, 'nickname' => $author?->nickname ?: '圈成员'],
                    'parent_comment_id' => $comment->parent_comment_id ? $parentPublicIds->get($comment->parent_comment_id) : null,
                    'created_at' => $comment->created_at?->toDateTimeString(),
                ];
            })->values(),
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total, 'has_more' => $page * $size < $total],
        ]);
    }

    /** 圈内发表评论：复用社区评论规则（敏感词/审核/频控） */
    public function storeComment(
        Request $request,
        Circle $circle,
        CommunityPost $post,
        CommunityContentService $service,
    ): JsonResponse {
        $member = $this->requireMember($request, $circle);
        $this->assertPostInCircle($circle, $post);
        if ($muted = $member->mutePayload()) {
            return ApiResponse::error('CIRCLE_MUTED', '你已被圈管理员禁言，'.$member->muted_until?->format('Y-m-d H:i').' 后可再次发言。', 403, $muted);
        }
        $data = $request->validate([
            'content' => ['required', 'string', 'max:2000'],
            'parent_comment_id' => ['nullable', 'string', 'size:26'],
        ]);
        $key = (string) $request->header('Idempotency-Key');
        if (strlen($key) < 12) {
            return ApiResponse::error('IDEMPOTENCY_KEY_REQUIRED', '缺少幂等键，请重试。', 422);
        }

        $comment = $service->createComment($request->user(), $post, $data, $key);
        $author = $request->user();

        return ApiResponse::success([
            'id' => $comment->public_id,
            'content' => $comment->content,
            'status' => $comment->status,
            'author' => ['id' => $author->public_id, 'nickname' => $author->nickname ?: '圈成员'],
            'parent_comment_id' => $data['parent_comment_id'] ?? null,
            'created_at' => $comment->created_at?->toDateTimeString(),
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function likeState(Request $request, CommunityPost $post): array
    {
        return [
            'post_id' => $post->public_id,
            'like_count' => (int) $post->like_count,
            'liked_by_me' => CommunityPostLike::query()
                ->where('community_post_id', $post->id)
                ->where('user_id', $request->user()->id)
                ->exists(),
        ];
    }

    private function requireMember(Request $request, Circle $circle): CircleMember
    {
        $this->assertVisible($request, $circle);
        $user = $request->user();
        $member = $user === null ? null : CircleMember::query()
            ->where('circle_id', $circle->id)
            ->where('user_id', $user->id)
            ->where('status', CircleMember::STATUS_ACTIVE)
            ->first();
        if ($member === null) {
            abort(response()->json([
                'code' => 'CIRCLE_MEMBERSHIP_REQUIRED',
                'message' => '加入圈子后才能互动。',
                'data' => null,
            ], 403));
        }

        return $member;
    }

    private function assertPostInCircle(Circle $circle, CommunityPost $post): void
    {
        if (! $circle->posts()->whereKey($post->id)->exists()) {
            abort(404);
        }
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
        // 口令圈不按校区限制可见性
        if ($circle->isCodeEntry()) {
            return;
        }
        if ($circle->campus_id !== null && $circle->campus_id !== $request->attributes->get('campus_database_id')) {
            abort(404);
        }
    }
}
