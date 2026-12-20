<?php

namespace App\Modules\Circle\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleMember;
use App\Modules\Circle\Services\CircleNotificationService;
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
        $joinedOnly = ($data['scope'] ?? null) === 'joined';
        if ($joinedOnly && $user === null) {
            return ApiResponse::error('UNAUTHENTICATED', '请先登录后查看我的圈子。', 401);
        }

        $campusId = $request->attributes->get('campus_database_id');
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);

        $query = Circle::query()
            ->where('is_published', true)
            ->withCount(['posts' => fn ($query) => $query->where('status', 'published')])
            // 口令圈不进入校区列表，只在“我加入的”里出现；口令入口单独走 /circles/by-code
            ->when(
                ! $joinedOnly,
                fn ($inner) => $inner
                    ->where('access_mode', '!=', Circle::ACCESS_CODE)
                    ->when(
                        is_int($campusId),
                        fn ($nested) => $nested->where(fn ($campus) => $campus->where('campus_id', $campusId)->orWhereNull('campus_id')),
                        fn ($nested) => $nested->whereNull('campus_id'),
                    ),
            )
            ->when($data['keyword'] ?? null, fn ($inner, $keyword) => $inner->where('name', 'like', '%'.$keyword.'%'))
            ->when($data['category'] ?? null, fn ($inner, $category) => $inner->where('category', $category))
            ->when($joinedOnly, fn ($inner) => $inner->whereHas('activeMembers', fn ($member) => $member->where('user_id', $user->id)))
            ->orderByDesc('sort_order')
            ->orderByDesc('member_count')
            ->orderBy('id');

        if ($user !== null) {
            $query->addSelect(['latest_application' => DB::table('circle_join_requests')
                ->select('status')->whereColumn('circle_id', 'circles.id')
                ->where('user_id', $user->id)->latest('id')->limit(1)]);
        }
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
            ->orderByRaw("CASE WHEN role = 'owner' THEN 0 WHEN role = 'admin' THEN 1 ELSE 2 END")
            ->orderBy('id')
            ->limit(12)
            ->get()
            ->map(fn (CircleMember $item) => [
                'user_id' => $item->user?->public_id,
                'nickname' => $item->user?->nickname ?: '同学',
                'role' => $item->role,
            ])
            ->values();

        $active = $member !== null && $member->status === CircleMember::STATUS_ACTIVE;
        $data = $this->item($circle, $active, $active);
        $data['members'] = $members;
        $data['my_role'] = $active ? $member->role : null;

        return ApiResponse::success($data);
    }

    public function join(Request $request, Circle $circle): JsonResponse
    {
        $this->assertVisible($request, $circle);
        if ($circle->isCodeEntry()) {
            return ApiResponse::error('CIRCLE_CODE_REQUIRED', '该圈子需要口令才能加入，请通过口令入圈。', 403);
        }
        $user = $request->user();

        $joined = DB::transaction(function () use ($circle, $user, $request): bool {
            $locked = Circle::query()->lockForUpdate()->findOrFail($circle->id);
            $this->assertVisible($request, $locked);
            abort_if($locked->isCodeEntry(), 403);
            $member = CircleMember::query()->firstOrNew(['circle_id' => $locked->id, 'user_id' => $user->id]);
            $wasActive = $member->exists && $member->status === CircleMember::STATUS_ACTIVE;

            if (! $wasActive && $locked->access_mode === Circle::ACCESS_REVIEW) {
                $key = ['circle_id' => $locked->id, 'user_id' => $user->id];
                if (! DB::table('circle_join_requests')->where($key)->where('status', 'pending')->exists()) {
                    $owner = $locked->activeMembers()->where('role', CircleMember::ROLE_OWNER)->first()?->user;
                    if (! $owner) {
                        throw ValidationException::withMessages(['circle' => '当前圈子暂无圈主，暂不能申请。']);
                    }
                    $id = DB::table('circle_join_requests')->insertGetId($key + ['created_at' => now(), 'updated_at' => now()]);
                    app(CircleNotificationService::class)->joinReview($locked, $owner, $id, 'pending');
                }

                return false;
            }

            $member->fill([
                'role' => $member->exists ? $member->role : CircleMember::ROLE_MEMBER,
                'joined_via' => $member->exists ? $member->joined_via : CircleMember::JOINED_VIA_BROWSE,
                'status' => CircleMember::STATUS_ACTIVE,
                'joined_at' => $member->joined_at ?: now(),
                'last_active_at' => now(),
            ]);
            $member->save();

            if (! $wasActive) {
                $locked->update(['member_count' => $locked->activeMembers()->count()]);
            }

            return true;
        });

        $circle->refresh();

        return ApiResponse::success($this->item($circle, $joined));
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

    /**
     * 口令入圈预览：无需登录即可验证口令是否有效，展示圈子介绍。
     */
    public function byCode(Request $request, string $code): JsonResponse
    {
        $circle = $this->findByCode($code);
        if ($circle === null) {
            return ApiResponse::error('CIRCLE_CODE_INVALID', '口令无效或已失效，请向圈主确认最新口令。', 404);
        }

        $circle->loadCount(['posts' => fn ($query) => $query->where('status', 'published')]);
        $user = $request->user();
        $member = $user === null ? null : CircleMember::query()
            ->where('circle_id', $circle->id)
            ->where('user_id', $user->id)
            ->where('status', CircleMember::STATUS_ACTIVE)
            ->first();

        return ApiResponse::success([
            ...$this->item($circle, $member !== null, $member !== null),
            'is_code_entry' => true,
            'remaining_uses' => $circle->remainingCodeUses(),
            'code_expires_at' => $circle->code_expires_at?->toDateTimeString(),
            'my_role' => $member?->role,
            'requires_login' => $user === null,
        ]);
    }

    /**
     * 凭口令加入圈子：不校验校区，按口令有效期与使用上限控制。
     */
    public function joinByCode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
        ]);
        $user = $request->user();

        $circle = DB::transaction(function () use ($data, $user): Circle {
            $circle = Circle::query()
                ->where('join_code', strtoupper(trim($data['code'])))
                ->lockForUpdate()
                ->first();
            if ($circle === null || ! $circle->is_published || ! $circle->isCodeUsable()) {
                throw ValidationException::withMessages(['code' => ['口令无效或已失效，请向圈主确认最新口令。']]);
            }

            $member = CircleMember::query()->firstOrNew(['circle_id' => $circle->id, 'user_id' => $user->id]);
            $wasActive = $member->exists && $member->status === CircleMember::STATUS_ACTIVE;

            $member->fill([
                'role' => $member->exists ? $member->role : CircleMember::ROLE_MEMBER,
                'joined_via' => CircleMember::JOINED_VIA_CODE,
                'status' => CircleMember::STATUS_ACTIVE,
                'joined_at' => $member->joined_at ?: now(),
                'last_active_at' => now(),
            ]);
            $member->save();

            if (! $wasActive) {
                $circle->increment('code_used_count');
                $circle->update(['member_count' => $circle->activeMembers()->count()]);
            }

            return $circle;
        });

        $circle->refresh();

        return ApiResponse::success([
            ...$this->item($circle, true, true),
            'my_role' => $circle->activeMembers()->where('user_id', $user->id)->value('role') ?? CircleMember::ROLE_MEMBER,
        ]);
    }

    public function members(Request $request, Circle $circle): JsonResponse
    {
        $this->assertVisible($request, $circle);
        $data = $request->validate([
            'keyword' => ['nullable', 'string', 'max:30'],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);

        $query = $circle->activeMembers()
            ->with('user:id,public_id,nickname')
            ->when($data['keyword'] ?? null, fn ($builder, $keyword) => $builder
                ->whereHas('user', fn ($user) => $user->where('nickname', 'like', '%'.$keyword.'%')));
        $total = (clone $query)->count();
        $items = $query->orderByRaw("CASE WHEN role = 'owner' THEN 0 WHEN role = 'admin' THEN 1 ELSE 2 END")->orderBy('id')->forPage($page, $size)->get()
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

    private function findByCode(string $code): ?Circle
    {
        $normalized = strtoupper(trim($code));
        if ($normalized === '') {
            return null;
        }

        $circle = Circle::query()
            ->where('join_code', $normalized)
            ->where('is_published', true)
            ->first();

        return $circle !== null && $circle->isCodeUsable() ? $circle : null;
    }

    private function assertVisible(Request $request, Circle $circle): void
    {
        if (! $circle->is_published) {
            abort(404);
        }
        // 口令圈：详情与成员列表仅对圈内成员开放，未入圈用户只能走 /circles/by-code 预览
        if ($circle->isCodeEntry()) {
            $user = $request->user();
            $isMember = $user !== null && CircleMember::query()
                ->where('circle_id', $circle->id)
                ->where('user_id', $user->id)
                ->where('status', CircleMember::STATUS_ACTIVE)
                ->exists();
            if (! $isMember) {
                abort(404);
            }

            return;
        }

        $campusId = $request->attributes->get('campus_database_id');
        if ($circle->campus_id === null || $circle->campus_id === $campusId) {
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
            'access_mode' => $circle->access_mode,
            'application_status' => ! $joined && $circle->access_mode === Circle::ACCESS_REVIEW && request()->user()
                ? (array_key_exists('latest_application', $circle->getAttributes())
                    ? $circle->latest_application
                    : DB::table('circle_join_requests')->where('circle_id', $circle->id)
                        ->where('user_id', request()->user()->id)->latest('id')->value('status'))
                : null,
            'name' => $circle->name,
            'description' => $circle->description,
            'cover_url' => $circle->cover_url,
            'category' => $circle->category,
            'member_count' => (int) $circle->member_count,
            'post_count' => (int) ($circle->posts_count ?? $circle->posts()->where('status', 'published')->count()),
            'joined_by_me' => $joined,
            'can_post' => $canPost ?? $joined,
            'joinable_by_code' => $circle->isCodeUsable(),
            'created_at' => $circle->created_at?->toDateTimeString(),
        ];
    }
}
