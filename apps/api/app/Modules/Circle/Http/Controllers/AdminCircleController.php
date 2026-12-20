<?php

namespace App\Modules\Circle\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleAnnouncement;
use App\Modules\Circle\Models\CircleMember;
use App\Modules\Circle\Services\CircleModerationLogger;
use App\Modules\Circle\Services\CircleNotificationService;
use App\Modules\Circle\Services\CirclePostHighlightService;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Task\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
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
        $data = $this->normalized($request->validate($this->rules()));
        $circle = Circle::query()->create($data);

        return ApiResponse::success(['circle' => $this->serialize($circle->fresh())], 201);
    }

    public function update(Request $request, Circle $circle, CircleNotificationService $notifications): JsonResponse
    {
        $data = $this->normalized($request->validate($this->rules(true, $circle)));
        $previous = $circle->announcement;
        $next = array_key_exists('announcement', $data) ? $data['announcement'] : $previous;
        $announcementChanged = $next !== $previous;
        if ($announcementChanged) {
            $data['announcement_updated_at'] = $next === null ? null : now();
        }

        $circle->updateEntrySettings($data);
        // 后台改公告同样写入历史，保证成员端未读提示与历史完整
        if ($announcementChanged && $next !== null) {
            $actor = $request->user();
            // 后台账号可能不在 users 表，发布人仅记录真实用户，避免外键失败
            $publishedBy = $actor instanceof User && User::query()->whereKey($actor->getKey())->exists()
                ? $actor->getKey()
                : null;
            CircleAnnouncement::query()->create([
                'circle_id' => $circle->id,
                'content' => $next,
                'published_by' => $publishedBy,
            ]);
            // 后台改公告与圈主台一致，向本圈活跃成员扇出公告更新通知
            $notifications->announcementUpdated($circle);
        }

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
            'keyword' => ['nullable', 'string', 'max:60'],
            'role' => ['nullable', Rule::in([CircleMember::ROLE_OWNER, CircleMember::ROLE_ADMIN, CircleMember::ROLE_MEMBER])],
            'status' => ['nullable', Rule::in([CircleMember::STATUS_ACTIVE, CircleMember::STATUS_QUIT])],
            'joined_via' => ['nullable', Rule::in([CircleMember::JOINED_VIA_BROWSE, CircleMember::JOINED_VIA_CODE, CircleMember::JOINED_VIA_INVITE])],
            'muted' => ['nullable', Rule::in(['0', '1'])],
            'sort' => ['nullable', Rule::in(['role', 'joined_desc', 'joined_asc', 'active_desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);

        $query = CircleMember::query()
            ->where('circle_id', $circle->id)
            ->with('user:id,public_id,nickname')
            ->when($data['keyword'] ?? null, fn ($inner, $keyword) => $inner->whereHas(
                'user',
                fn ($user) => $user->where('nickname', 'like', '%'.$keyword.'%'),
            ))
            ->when($data['role'] ?? null, fn ($inner, $role) => $inner->where('role', $role))
            ->when($data['status'] ?? null, fn ($inner, $status) => $inner->where('status', $status))
            ->when($data['joined_via'] ?? null, fn ($inner, $via) => $inner->where('joined_via', $via))
            // 禁言筛选：1 只看向未到期的禁言，0 看正常或已自动解禁的成员
            ->when(($data['muted'] ?? null) !== null, fn ($inner) => $data['muted'] === '1'
                ? $inner->where('muted_until', '>', now())
                : $inner->where(fn ($state) => $state->whereNull('muted_until')->orWhere('muted_until', '<=', now())));

        $total = (clone $query)->count();
        $this->applyMemberSort($query, $data['sort'] ?? 'role');

        $items = $query->forPage($page, $size)->get()->map(fn (CircleMember $member) => $this->serializeMember($member));

        return ApiResponse::success([
            'items' => $items,
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total, 'has_more' => $page * $size < $total],
            'stats' => [
                'active' => $circle->activeMembers()->count(),
                'quit' => $circle->members()->where('status', CircleMember::STATUS_QUIT)->count(),
                'owners' => $circle->activeMembers()->where('role', CircleMember::ROLE_OWNER)->count(),
                'admins' => $circle->activeMembers()->where('role', CircleMember::ROLE_ADMIN)->count(),
                'members' => $circle->activeMembers()->where('role', CircleMember::ROLE_MEMBER)->count(),
                'via_code' => $circle->activeMembers()->where('joined_via', CircleMember::JOINED_VIA_CODE)->count(),
                'via_browse' => $circle->activeMembers()->where('joined_via', CircleMember::JOINED_VIA_BROWSE)->count(),
                'via_invite' => $circle->activeMembers()->where('joined_via', CircleMember::JOINED_VIA_INVITE)->count(),
                'muted' => $circle->activeMembers()->where('muted_until', '>', now())->count(),
            ],
        ]);
    }

    /**
     * 后台公告已读明细：返回统计与未读成员分页，字段与用户端圈主台保持一致。
     */
    public function announcementReads(Request $request, Circle $circle): JsonResponse
    {
        $data = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);

        $total = $circle->activeMembers()->count();
        $unreadQuery = $circle->activeMembers()->where(function ($query) use ($circle): void {
            $query->whereNull('announcement_read_at');
            if ($circle->announcement_updated_at !== null) {
                $query->orWhere('announcement_read_at', '<', $circle->announcement_updated_at);
            }
        });
        $unreadTotal = $circle->announcement === null ? 0 : (clone $unreadQuery)->count();
        $items = $circle->announcement === null
            ? collect()
            : $unreadQuery
                ->with('user:id,public_id,nickname')
                ->orderBy('id')
                ->forPage($page, $size)
                ->get()
                ->map(fn (CircleMember $member) => [
                    'user_id' => $member->user?->public_id,
                    'nickname' => $member->user?->nickname ?: '同学',
                    'last_active_at' => $member->last_active_at?->toDateTimeString(),
                ])
                ->values();

        return ApiResponse::success([
            'has_announcement' => $circle->announcement !== null,
            'announcement' => $circle->announcement,
            'announcement_updated_at' => $circle->announcement_updated_at?->toDateTimeString(),
            'total' => $total,
            'read_count' => max(0, $total - $unreadTotal),
            'unread_count' => $unreadTotal,
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'page_size' => $size,
                'total' => $unreadTotal,
                'has_more' => $page * $size < $unreadTotal,
            ],
        ]);
    }

    /**
     * 后台一键提醒未读成员；同一版公告对同一成员只提醒一次。
     */
    public function remindAnnouncement(
        Request $request,
        Circle $circle,
        CircleModerationLogger $logger,
        CircleNotificationService $notifications,
    ): JsonResponse {
        if ($circle->announcement === null) {
            return ApiResponse::error('CIRCLE_ANNOUNCEMENT_EMPTY', '当前没有公告可提醒。', 422);
        }
        // 后台操作者不是圈成员，传 0 避免误排除同 ID 的成员
        $count = $notifications->remindAnnouncement($circle, 0);
        $admin = $request->user();
        $logger->log(
            $circle,
            null,
            'admin',
            $admin?->id,
            (string) ($admin?->name ?? $admin?->username ?? '管理员'),
            'announcement_reminded',
            ['notified_count' => $count],
        );

        return ApiResponse::success(['notified_count' => $count]);
    }

    /**
     * 后台移出成员：圈主不可被移出，移出后保留历史关系用于追溯。
     */
    public function removeMember(
        Request $request,
        Circle $circle,
        string $user,
        CircleModerationLogger $logger,
        CircleNotificationService $notifications,
    ): JsonResponse {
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
        if ($member->role === CircleMember::ROLE_OWNER) {
            return ApiResponse::error('CIRCLE_OWNER_CANNOT_BE_REMOVED', '圈主不能被移出，请先转移圈主。', 422);
        }

        DB::transaction(function () use ($circle, $member): void {
            $member->update(['status' => CircleMember::STATUS_QUIT]);
            $circle->update(['member_count' => $circle->activeMembers()->count()]);
        });

        $admin = $request->user();
        $logger->log(
            $circle,
            null,
            'admin',
            $admin?->id,
            (string) ($admin?->name ?? $admin?->username ?? '管理员'),
            'member_removed',
            [
                'target_user_id' => $target->public_id,
                'joined_via' => $member->joined_via,
            ],
        );

        $notifications->memberRemoved($circle, $target, (string) ($member->joined_at?->getTimestamp() ?? $member->id));

        return ApiResponse::success(['user_id' => $target->public_id, 'removed' => true]);
    }

    public function updateMemberRole(
        Request $request,
        Circle $circle,
        string $user,
        CircleModerationLogger $logger,
        CircleNotificationService $notifications,
    ): JsonResponse {
        $data = $request->validate([
            'role' => ['required', Rule::in([CircleMember::ROLE_OWNER, CircleMember::ROLE_ADMIN, CircleMember::ROLE_MEMBER])],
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
        // 圈主不可被直接降级，需先转移圈主，避免出现无人管理的圈子
        if ($member->role === CircleMember::ROLE_OWNER && $data['role'] !== CircleMember::ROLE_OWNER) {
            return ApiResponse::error('CIRCLE_OWNER_TRANSFER_REQUIRED', '请先将圈主转移给其他成员，再调整现任圈主角色。', 422);
        }

        $previousOwner = CircleMember::query()
            ->where('circle_id', $circle->id)
            ->where('role', CircleMember::ROLE_OWNER)
            ->where('user_id', '!=', $target->id)
            ->with('user:id,public_id')
            ->first();
        $previousRole = $member->role;

        DB::transaction(function () use ($circle, $member, $target, $data): void {
            if ($data['role'] === CircleMember::ROLE_OWNER) {
                CircleMember::query()
                    ->where('circle_id', $circle->id)
                    ->where('role', CircleMember::ROLE_OWNER)
                    ->where('user_id', '!=', $target->id)
                    ->update(['role' => CircleMember::ROLE_MEMBER]);
                $circle->update(['owner_user_id' => $target->id]);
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

        // 角色真正变化时才通知，转让圈主时原圈主一并通知
        if ($previousRole !== $data['role']) {
            $notifications->memberRoleChanged($circle, $target, $data['role']);
        }
        if ($data['role'] === CircleMember::ROLE_OWNER && $previousOwner?->user !== null) {
            $notifications->memberRoleChanged($circle, $previousOwner->user, CircleMember::ROLE_MEMBER);
        }

        return ApiResponse::success(['user_id' => $target->public_id, 'role' => $data['role']]);
    }

    /**
     * 后台禁言 / 解除禁言：与圈主台同一套生效规则，圈主不可被禁言，到期自动恢复。
     */
    public function muteMember(
        Request $request,
        Circle $circle,
        string $user,
        CircleModerationLogger $logger,
        CircleNotificationService $notifications,
    ): JsonResponse {
        $data = $request->validate([
            'hours' => ['nullable', 'integer', 'min:1', 'max:8760', 'required_without_all:muted_until,unmute'],
            'muted_until' => ['nullable', 'date', 'after:now'],
            'unmute' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:120'],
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
        if ($member->role === CircleMember::ROLE_OWNER) {
            return ApiResponse::error('CIRCLE_OWNER_CANNOT_BE_MUTED', '圈主不能被禁言。', 422);
        }

        $unmute = (bool) ($data['unmute'] ?? false);
        $until = null;
        if (! $unmute) {
            $until = ! empty($data['muted_until'])
                ? CarbonImmutable::parse($data['muted_until'])
                : now()->addHours((int) ($data['hours'] ?? 24));
        }
        $reason = $until === null ? null : (trim((string) ($data['reason'] ?? '')) ?: null);
        $wasMuted = $member->isMuted();
        $previousMutedUntil = $member->muted_until;
        $member->update(['muted_until' => $until, 'mute_reason' => $reason]);

        $admin = $request->user();
        $logger->log(
            $circle,
            null,
            'admin',
            $admin?->id,
            (string) ($admin?->name ?? $admin?->username ?? '管理员'),
            $unmute ? 'member_unmuted' : 'member_muted',
            [
                'target_user_id' => $target->public_id,
                'muted_until' => $until?->toDateTimeString(),
                'reason' => $reason,
            ],
        );
        if ($unmute) {
            if ($wasMuted) {
                $notifications->memberUnmuted($circle, $target, (string) ($previousMutedUntil?->getTimestamp() ?? ''));
            }
        } else {
            $notifications->memberMuted($circle, $target, (string) $until?->format('Y-m-d H:i'), $reason);
        }

        return ApiResponse::success([
            'user_id' => $target->public_id,
            'muted_until' => $member->muted_until?->toDateTimeString(),
            'mute_reason' => $member->mute_reason,
            'is_muted' => $member->isMuted(),
        ]);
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
     * 圈子工作台：概览、口令状态与成员明细。
     */
    public function workbench(Request $request, Circle $circle): JsonResponse
    {
        $members = CircleMember::query()
            ->where('circle_id', $circle->id)
            ->with('user:id,public_id,nickname')
            ->orderByRaw("CASE WHEN role = 'owner' THEN 0 WHEN role = 'admin' THEN 1 ELSE 2 END")
            ->orderBy('id')
            ->limit(50)
            ->get()
            ->map(fn (CircleMember $member) => $this->serializeMember($member));

        return ApiResponse::success([
            'circle' => $this->serialize($circle),
            'stats' => [
                'active_members' => $circle->activeMembers()->count(),
                'new_members_7d' => $circle->activeMembers()->where('joined_at', '>=', now()->subDays(7))->count(),
                'quit_members' => $circle->members()->where('status', CircleMember::STATUS_QUIT)->count(),
                'code_entry_members' => $circle->activeMembers()->where('joined_via', CircleMember::JOINED_VIA_CODE)->count(),
                'post_count' => $circle->posts()->where('status', 'published')->count(),
                'task_count' => Task::query()->where('circle_id', $circle->id)->count(),
            ],
            'members' => $members,
        ]);
    }

    /**
     * 成员列表排序：默认圈主 → 管理员 → 成员。
     */
    private function applyMemberSort(Builder $query, string $sort): void
    {
        match ($sort) {
            'joined_desc' => $query->orderByDesc('joined_at')->orderByDesc('id'),
            'joined_asc' => $query->orderBy('joined_at')->orderBy('id'),
            'active_desc' => $query->orderByRaw('CASE WHEN last_active_at IS NULL THEN 1 ELSE 0 END')->orderByDesc('last_active_at')->orderBy('id'),
            default => $query->orderByRaw("CASE WHEN role = 'owner' THEN 0 WHEN role = 'admin' THEN 1 ELSE 2 END")->orderBy('id'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeMember(CircleMember $member): array
    {
        return [
            'user_id' => $member->user?->public_id,
            'nickname' => $member->user?->nickname,
            'role' => $member->role,
            'status' => $member->status,
            'joined_via' => $member->joined_via,
            'joined_at' => $member->joined_at?->toDateTimeString(),
            'last_active_at' => $member->last_active_at?->toDateTimeString(),
            // 禁言到期后自动失效，后台只展示仍在禁言期的成员
            'muted_until' => $member->isMuted() ? $member->muted_until?->toDateTimeString() : null,
            'mute_reason' => $member->isMuted() ? $member->mute_reason : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(bool $partial = false, ?Circle $circle = null): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'campus_id' => ['nullable', 'integer', 'exists:campuses,id'],
            'access_mode' => ['nullable', Rule::in($circle?->activeMembers()->where('role', CircleMember::ROLE_OWNER)->exists()
                ? [Circle::ACCESS_CAMPUS, Circle::ACCESS_REVIEW, Circle::ACCESS_CODE]
                : [Circle::ACCESS_CAMPUS, Circle::ACCESS_CODE])],
            'join_code' => ['required_if:access_mode,'.Circle::ACCESS_CODE, 'nullable', 'string', 'max:32', 'alpha_dash', Rule::unique('circles', 'join_code')->ignore($circle?->id)],
            'code_expires_at' => ['nullable', 'date'],
            'code_max_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'name' => [$required, 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:1000'],
            'announcement' => ['nullable', 'string', 'max:500'],
            'cover_url' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:32'],
            'is_published' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    /**
     * 口令统一大写存储，空值转 null，避免大小写与空串造成校验歧义。
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalized(array $data): array
    {
        if (array_key_exists('join_code', $data)) {
            $value = trim((string) $data['join_code']);
            $data['join_code'] = $value === '' ? null : strtoupper($value);
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(Circle $circle): array
    {
        return [
            'id' => $circle->public_id,
            'campus_id' => $circle->campus_id,
            'access_mode' => $circle->access_mode,
            'join_code' => $circle->join_code,
            'code_expires_at' => $circle->code_expires_at?->toDateTimeString(),
            'code_max_uses' => $circle->code_max_uses,
            'code_used_count' => (int) $circle->code_used_count,
            'code_usable' => $circle->isCodeUsable(),
            'name' => $circle->name,
            'description' => $circle->description,
            'announcement' => $circle->announcement,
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
