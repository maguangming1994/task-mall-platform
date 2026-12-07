<?php

namespace App\Modules\Circle\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleMember;
use App\Modules\Circle\Services\CircleModerationLogger;
use App\Modules\Circle\Services\CirclePostHighlightService;
use App\Modules\Community\Models\CommunityPost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminCircleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'campus_id' => ['nullable', 'integer', 'exists:campuses,id'],
            'keyword' => ['nullable', 'string', 'max:60'],
            'category' => ['nullable', 'string', 'max:32'],
            'is_published' => ['nullable', Rule::in(['0', '1'])],
        ]);

        $items = Circle::query()
            ->withCount(['posts' => fn ($query) => $query->where('status', 'published')])
            ->when($data['campus_id'] ?? null, fn ($query, $campusId) => $query->where('campus_id', $campusId))
            ->when($data['keyword'] ?? null, fn ($query, $keyword) => $query->where('name', 'like', '%'.$keyword.'%'))
            ->when($data['category'] ?? null, fn ($query, $category) => $query->where('category', $category))
            ->when(isset($data['is_published']), fn ($query) => $query->where('is_published', $data['is_published'] === '1'))
            ->orderByDesc('sort_order')
            ->orderBy('id')
            ->limit(300)
            ->get()
            ->map(fn (Circle $circle) => $this->serialize($circle));

        return ApiResponse::success(['items' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $circle = Circle::query()->create($request->validate($this->rules()));

        return ApiResponse::success(['circle' => $this->serialize($circle->fresh())], 201);
    }

    public function update(Request $request, Circle $circle): JsonResponse
    {
        $circle->update($request->validate($this->rules(true)));

        return ApiResponse::success(['circle' => $this->serialize($circle->fresh())]);
    }

    public function destroy(Circle $circle): JsonResponse
    {
        $circle->delete();

        return ApiResponse::success(['deleted' => true]);
    }

    public function members(Request $request, Circle $circle): JsonResponse
    {
        $data = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);

        $query = CircleMember::query()->where('circle_id', $circle->id)->with('user:id,public_id,nickname');
        $total = (clone $query)->count();
        $items = $query->orderBy('id')->forPage($page, $size)->get()->map(fn (CircleMember $member) => [
            'user_id' => $member->user?->public_id,
            'nickname' => $member->user?->nickname,
            'role' => $member->role,
            'status' => $member->status,
            'joined_at' => $member->joined_at?->toDateTimeString(),
        ]);

        return ApiResponse::success([
            'items' => $items,
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total, 'has_more' => $page * $size < $total],
        ]);
    }

    public function updateMemberRole(
        Request $request,
        Circle $circle,
        string $user,
        CircleModerationLogger $logger,
    ): JsonResponse {
        $data = $request->validate([
            'role' => ['required', Rule::in([CircleMember::ROLE_OWNER, CircleMember::ROLE_MEMBER])],
        ]);
        $target = User::query()->where('public_id', $user)->first();
        if ($target === null) {
            abort(404);
        }
        $member = CircleMember::query()
            ->where('circle_id', $circle->id)
            ->where('user_id', $target->id)
            ->where('status', CircleMember::STATUS_ACTIVE)
            ->first();
        if ($member === null) {
            return ApiResponse::error('CIRCLE_MEMBER_NOT_FOUND', '该用户不是圈子活跃成员。', 404);
        }

        $previousOwner = CircleMember::query()
            ->where('circle_id', $circle->id)
            ->where('role', CircleMember::ROLE_OWNER)
            ->where('user_id', '!=', $target->id)
            ->with('user:id,public_id')
            ->first();

        DB::transaction(function () use ($circle, $member, $target, $data): void {
            if ($data['role'] === CircleMember::ROLE_OWNER) {
                CircleMember::query()
                    ->where('circle_id', $circle->id)
                    ->where('role', CircleMember::ROLE_OWNER)
                    ->where('user_id', '!=', $target->id)
                    ->update(['role' => CircleMember::ROLE_MEMBER]);
            }
            $member->update(['role' => $data['role']]);
        });

        $admin = $request->user();
        $logger->log(
            $circle,
            null,
            'admin',
            $admin?->id,
            (string) ($admin?->name ?? $admin?->username ?? '管理员'),
            $data['role'] === CircleMember::ROLE_OWNER ? 'owner_assigned' : 'owner_removed',
            [
                'target_user_id' => $target->public_id,
                'previous_owner_user_id' => $previousOwner?->user?->public_id,
            ],
        );

        return ApiResponse::success(['user_id' => $target->public_id, 'role' => $data['role']]);
    }

    public function highlightPost(
        Request $request,
        Circle $circle,
        CommunityPost $post,
        CirclePostHighlightService $highlightService,
    ): JsonResponse {
        abort_unless($post->circles()->where('circles.id', $circle->id)->exists(), 404);
        $data = $request->validate([
            'pinned' => ['nullable', 'boolean', 'required_without_all:featured,pin_order'],
            'featured' => ['nullable', 'boolean', 'required_without_all:pinned,pin_order'],
            'pin_order' => ['nullable', 'integer', 'min:0', 'max:9999', 'required_without_all:pinned,featured'],
            'pinned_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'featured_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
        ]);

        $admin = $request->user();
        $post = $highlightService->update(
            $circle,
            $post,
            $data,
            'admin',
            $admin?->id,
            (string) ($admin?->name ?? $admin?->username ?? '管理员'),
        );

        $now = now();

        return ApiResponse::success([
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
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'campus_id' => ['nullable', 'integer', 'exists:campuses,id'],
            'name' => [$required, 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:1000'],
            'cover_url' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:32'],
            'is_published' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(Circle $circle): array
    {
        return [
            'id' => $circle->public_id,
            'campus_id' => $circle->campus_id,
            'name' => $circle->name,
            'description' => $circle->description,
            'cover_url' => $circle->cover_url,
            'category' => $circle->category,
            'member_count' => (int) $circle->member_count,
            'post_count' => (int) ($circle->posts_count ?? $circle->posts()->where('status', 'published')->count()),
            'is_published' => (bool) $circle->is_published,
            'sort_order' => (int) $circle->sort_order,
            'created_at' => $circle->created_at?->toDateTimeString(),
        ];
    }
}
