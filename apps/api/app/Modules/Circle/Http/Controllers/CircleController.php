<?php

namespace App\Modules\Circle\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CircleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'keyword' => ['nullable', 'string', 'max:60'],
            'category' => ['nullable', 'string', 'max:32'],
            'scope' => ['nullable', 'in:joined'],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $user = $request->user();
        if (($data['scope'] ?? null) !== null && $user === null) {
            return ApiResponse::error('UNAUTHENTICATED', '请先登录后查看我的圈子。', 401);
        }

        $campusId = $request->attributes->get('campus_database_id');
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);

        $query = Circle::query()
            ->where('is_published', true)
            ->withCount(['posts' => fn ($query) => $query->where('status', 'published')])
            ->when(
                is_int($campusId),
                fn ($inner) => $inner->where(fn ($nested) => $nested->where('campus_id', $campusId)->orWhereNull('campus_id')),
                fn ($inner) => $inner->whereNull('campus_id'),
            )
            ->when($data['keyword'] ?? null, fn ($inner, $keyword) => $inner->where('name', 'like', '%'.$keyword.'%'))
            ->when($data['category'] ?? null, fn ($inner, $category) => $inner->where('category', $category))
            ->when(($data['scope'] ?? null) === 'joined', fn ($inner) => $inner->whereHas('activeMembers', fn ($member) => $member->where('user_id', $user->id)))
            ->orderByDesc('sort_order')
            ->orderByDesc('member_count')
            ->orderBy('id');

        $total = (clone $query)->count();
        $circles = $query->forPage($page, $size)->get();

        $joinedIds = $user === null ? [] : CircleMember::query()
            ->where('user_id', $user->id)
            ->whereIn('circle_id', $circles->pluck('id'))
            ->where('status', CircleMember::STATUS_ACTIVE)
            ->pluck('circle_id')
            ->all();

        return ApiResponse::success([
            'items' => $circles->map(fn (Circle $circle) => $this->item($circle, in_array($circle->id, $joinedIds, true))),
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total, 'has_more' => $page * $size < $total],
        ]);
    }

    public function show(Request $request, Circle $circle): JsonResponse
    {
        $this->assertVisible($request, $circle);
        $circle->loadCount(['posts' => fn ($query) => $query->where('status', 'published')]);
        $user = $request->user();

        $member = $user === null ? null : CircleMember::query()
            ->where('circle_id', $circle->id)
            ->where('user_id', $user->id)
            ->first();

        $members = $circle->activeMembers()
            ->with('user:id,public_id,nickname')
            ->orderByRaw("CASE WHEN role = 'owner' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->limit(12)
            ->get()
            ->map(fn (CircleMember $item) => [
                'user_id' => $item->user?->public_id,
                'nickname' => $item->user?->nickname ?: '同学',
                'role' => $item->role,
            ])
            ->values();

        $data = $this->item($circle, $member !== null && $member->status === CircleMember::STATUS_ACTIVE, $member !== null && $member->status === CircleMember::STATUS_ACTIVE);
        $data['members'] = $members;
        $data['my_role'] = $member !== null && $member->status === CircleMember::STATUS_ACTIVE ? $member->role : null;

        return ApiResponse::success($data);
    }

    public function join(Request $request, Circle $circle): JsonResponse
    {
        $this->assertVisible($request, $circle);
        $user = $request->user();

        DB::transaction(function () use ($circle, $user): void {
            $locked = Circle::query()->lockForUpdate()->findOrFail($circle->id);
            $member = CircleMember::query()->firstOrNew(['circle_id' => $locked->id, 'user_id' => $user->id]);
            $wasActive = $member->exists && $member->status === CircleMember::STATUS_ACTIVE;

            $member->fill([
                'role' => $member->exists ? $member->role : CircleMember::ROLE_MEMBER,
                'status' => CircleMember::STATUS_ACTIVE,
                'joined_at' => $member->joined_at ?: now(),
            ]);
            $member->save();

            if (! $wasActive) {
                $locked->update(['member_count' => $locked->activeMembers()->count()]);
            }
        });

        $circle->refresh();

        return ApiResponse::success($this->item($circle, true));
    }

    public function leave(Request $request, Circle $circle): JsonResponse
    {
        $user = $request->user();

        DB::transaction(function () use ($circle, $user): void {
            $locked = Circle::query()->lockForUpdate()->findOrFail($circle->id);
            $member = CircleMember::query()
                ->where('circle_id', $locked->id)
                ->where('user_id', $user->id)
                ->where('status', CircleMember::STATUS_ACTIVE)
                ->first();
            if ($member === null) {
                return;
            }
            if ($member->role === CircleMember::ROLE_OWNER) {
                throw ValidationException::withMessages(['circle' => ['圈主不能直接退出圈子。']]);
            }
            $member->update(['status' => CircleMember::STATUS_QUIT]);
            $locked->update(['member_count' => $locked->activeMembers()->count()]);
        });

        $circle->refresh();

        return ApiResponse::success($this->item($circle, false));
    }

    public function members(Request $request, Circle $circle): JsonResponse
    {
        $this->assertVisible($request, $circle);
        $data = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);

        $query = $circle->activeMembers()->with('user:id,public_id,nickname');
        $total = (clone $query)->count();
        $items = $query->orderByRaw("CASE WHEN role = 'owner' THEN 0 ELSE 1 END")->orderBy('id')->forPage($page, $size)->get()
            ->map(fn (CircleMember $member) => [
                'user_id' => $member->user?->public_id,
                'nickname' => $member->user?->nickname ?: '同学',
                'role' => $member->role,
                'joined_at' => $member->joined_at?->toDateTimeString(),
            ]);

        return ApiResponse::success([
            'items' => $items,
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total, 'has_more' => $page * $size < $total],
        ]);
    }

    private function assertVisible(Request $request, Circle $circle): void
    {
        $campusId = $request->attributes->get('campus_database_id');
        if ($circle->campus_id === null || $circle->campus_id === $campusId) {
            if (! $circle->is_published) {
                abort(404);
            }

            return;
        }

        abort(404);
    }

    /**
     * @return array<string, mixed>
     */
    private function item(Circle $circle, bool $joined, ?bool $canPost = null): array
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
            'joined_by_me' => $joined,
            'can_post' => $canPost ?? $joined,
            'created_at' => $circle->created_at?->toDateTimeString(),
        ];
    }
}
