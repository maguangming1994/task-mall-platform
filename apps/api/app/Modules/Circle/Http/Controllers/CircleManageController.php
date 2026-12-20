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
use App\Modules\Upload\Models\UploadedFile;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * 圈主台：圈公告与成员管理；公告下放给圈主与管理员，成员任命仍仅圈主可操作。
 */
class CircleManageController extends Controller
{
    public function applications(Request $request, Circle $circle): JsonResponse
    {
        $this->requireOwner($request, $circle);
        $items = DB::table('circle_join_requests as r')->join('users as u', 'u.id', '=', 'r.user_id')
            ->where('r.circle_id', $circle->id)->where('r.status', 'pending')->orderBy('r.id')
            ->limit(50)->get(['r.id', 'u.nickname', 'r.created_at']);

        return ApiResponse::success(['items' => $items]);
    }

    public function review(Request $request, Circle $circle, int $application, CircleNotificationService $notifications): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'reason' => ['required_if:decision,rejected', 'nullable', 'string', 'max:200'],
        ]);
        DB::transaction(function () use ($request, $circle, $application, $notifications, $data) {
            $locked = Circle::query()->lockForUpdate()->findOrFail($circle->id);
            $this->requireOwner($request, $locked);
            abort_unless($locked->is_published && $locked->access_mode === Circle::ACCESS_REVIEW, 409);
            $query = DB::table('circle_join_requests')->where('circle_id', $locked->id)
                ->where('id', $application)->where('status', 'pending');
            $row = $query->lockForUpdate()->first();
            abort_unless($row, 409);
            $target = User::query()->findOrFail($row->user_id);
            $query->update(['status' => $data['decision'], 'reason' => $data['reason'] ?? null,
                'reviewer_id' => $request->user()->id, 'updated_at' => now()]);
            if ($data['decision'] === 'approved') {
                $member = CircleMember::query()->firstOrNew(['circle_id' => $locked->id, 'user_id' => $target->id]);
                if (! $member->exists || $member->status !== CircleMember::STATUS_ACTIVE) {
                    $member->fill(['role' => CircleMember::ROLE_MEMBER, 'status' => CircleMember::STATUS_ACTIVE,
                        'joined_via' => CircleMember::JOINED_VIA_BROWSE, 'joined_at' => now(), 'last_active_at' => now()])->save();
                    $locked->update(['member_count' => $locked->activeMembers()->count()]);
                }
            }
            $notifications->joinReview($locked, $target, $application, $data['decision'], $data['reason'] ?? '');
        });

        return ApiResponse::success(['status' => $data['decision']]);
    }

    public function updateAnnouncement(
        Request $request,
        Circle $circle,
        CircleModerationLogger $logger,
        CircleNotificationService $notifications,
    ): JsonResponse {
        $member = $this->requireManager($request, $circle);
        $data = $request->validate([
            'announcement' => ['nullable', 'string', 'max:500'],
            'notify' => ['sometimes', 'boolean'],
        ]);

        $announcement = filled($data['announcement'] ?? null) ? trim((string) $data['announcement']) : null;
        $changed = $announcement !== $circle->announcement;
        $payload = ['announcement' => $announcement];
        if ($changed) {
            $payload['announcement_updated_at'] = $announcement === null ? null : now();
        }
        $circle->update($payload);
        if ($changed && $announcement !== null) {
            CircleAnnouncement::query()->create([
                'circle_id' => $circle->id,
                'content' => $announcement,
                'published_by' => $request->user()->id,
            ]);
        }
        $this->log($circle, $logger, $member, 'announcement_updated', [
            'has_announcement' => $circle->announcement !== null,
        ]);
        // 公告有实际变化时通知本圈活跃成员；清空公告不打扰成员。
        if ($changed && $announcement !== null && ($data['notify'] ?? true)) {
            $notifications->announcementUpdated($circle, $request->user()->id);
        }

        return ApiResponse::success(['announcement' => $circle->announcement]);
    }

    /**
     * 圈主维护圈子基础信息与入圈口令（口令更新后重置已用次数）。
     */
    public function updateSettings(
        Request $request,
        Circle $circle,
        CircleModerationLogger $logger,
    ): JsonResponse {
        $member = $this->requireOwner($request, $circle);
        $data = $request->validate([
            'access_mode' => ['sometimes', Rule::in([Circle::ACCESS_CAMPUS, Circle::ACCESS_REVIEW, Circle::ACCESS_CODE])],
            'name' => ['sometimes', 'required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:1000'],
            'category' => ['nullable', 'string', 'max:32'],
            'cover_url' => ['nullable', 'string', 'max:255'],
            'cover_file_id' => ['nullable', 'string', 'max:64'],
            'join_code' => ['nullable', 'string', 'max:32', 'alpha_dash', Rule::unique('circles', 'join_code')->ignore($circle->id)],
            'code_expires_at' => ['nullable', 'date'],
            'code_max_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);

        $payload = array_intersect_key($data, array_flip(['name', 'description', 'category', 'cover_url']));
        // 圈主上传的封面文件优先于手填链接，文件需为本人上传且已通过安全扫描
        if (! empty($data['cover_file_id'])) {
            $file = UploadedFile::query()
                ->where('public_id', $data['cover_file_id'])
                ->where('owner_user_id', $request->user()->id)
                ->where('purpose', 'circle_cover')
                ->where('status', 'clean')
                ->first();
            if ($file === null) {
                return ApiResponse::error('CIRCLE_COVER_INVALID', '封面图片不可用，请重新上传。', 422);
            }
            $payload['cover_url'] = rtrim((string) config('app.url'), '/')
                .route('circle-covers.show', ['circle' => $circle, 'file' => $file], false);
        }
        // 口令仅对口令圈生效，避免校区圈误配无法使用的字段
        $mode = $data['access_mode'] ?? $circle->access_mode;
        $payload['access_mode'] = $mode;
        if ($mode === Circle::ACCESS_CODE) {
            if (! filled($data['join_code'] ?? $circle->join_code) || (array_key_exists('join_code', $data) && ! filled($data['join_code']))) {
                throw ValidationException::withMessages(['join_code' => '请设置口令。']);
            }
            if (array_key_exists('join_code', $data)) {
                $code = trim((string) $data['join_code']);
                $code = $code === '' ? null : strtoupper($code);
                if ($code !== $circle->join_code) {
                    $payload['join_code'] = $code;
                    $payload['code_used_count'] = 0;
                }
            }
            if (array_key_exists('code_expires_at', $data)) {
                $payload['code_expires_at'] = $data['code_expires_at'];
            }
            if (array_key_exists('code_max_uses', $data)) {
                $payload['code_max_uses'] = $data['code_max_uses'];
            }
        }

        $circle->updateEntrySettings($payload);
        $this->log($circle, $logger, $member, 'settings_updated', [
            'fields' => array_keys($payload),
        ]);

        return ApiResponse::success([
            'circle' => [
                'id' => $circle->public_id,
                'name' => $circle->name,
                'description' => $circle->description,
                'cover_url' => $circle->cover_url,
                'category' => $circle->category,
                'join_code' => $circle->join_code,
                'code_expires_at' => $circle->code_expires_at?->toDateTimeString(),
                'code_max_uses' => $circle->code_max_uses,
                'code_used_count' => (int) $circle->code_used_count,
                'remaining_uses' => $circle->remainingCodeUses(),
            ],
        ]);
    }

    public function updateMemberRole(Request $request,
        Circle $circle,
        string $user,
        CircleModerationLogger $logger,
        CircleNotificationService $notifications,
    ): JsonResponse {
        $operator = $this->requireOwner($request, $circle);
        $data = $request->validate([
            'role' => ['required', Rule::in([CircleMember::ROLE_OWNER, CircleMember::ROLE_ADMIN, CircleMember::ROLE_MEMBER])],
        ]);
        $target = $this->memberOf($circle, $user);
        $previousRole = $target->role;
        // 转让圈主时，原圈主会被降为普通成员，需要一并通知
        $previousOwners = $data['role'] === CircleMember::ROLE_OWNER
            ? CircleMember::query()
                ->where('circle_id', $circle->id)
                ->where('role', CircleMember::ROLE_OWNER)
                ->where('user_id', '!=', $target->user_id)
                ->with('user')
                ->get()
            : collect();

        // 圈主不可被直接降级，需先转让圈主，避免圈子无人管理。
        if ($target->role === CircleMember::ROLE_OWNER && $data['role'] !== CircleMember::ROLE_OWNER) {
            return ApiResponse::error('CIRCLE_OWNER_TRANSFER_REQUIRED', '请先将圈主转让给其他成员，再调整自己的角色。', 422);
        }

        DB::transaction(function () use ($circle, $target, $data): void {
            if ($data['role'] === CircleMember::ROLE_OWNER) {
                CircleMember::query()
                    ->where('circle_id', $circle->id)
                    ->where('role', CircleMember::ROLE_OWNER)
                    ->where('user_id', '!=', $target->user_id)
                    ->update(['role' => CircleMember::ROLE_MEMBER]);
                $circle->update(['owner_user_id' => $target->user_id]);
            }
            $target->update(['role' => $data['role']]);
        });

        $this->log($circle, $logger, $operator, $data['role'] === CircleMember::ROLE_OWNER ? 'owner_transferred' : 'member_role_updated', [
            'target_user_id' => $target->user?->public_id,
            'role' => $data['role'],
        ]);

        // 角色真正变化时才通知，避免重复保存同一角色反复打扰
        if ($target->user !== null && $previousRole !== $data['role']) {
            $notifications->memberRoleChanged($circle, $target->user, $data['role']);
        }
        foreach ($previousOwners as $previousOwner) {
            if ($previousOwner->user !== null) {
                $notifications->memberRoleChanged($circle, $previousOwner->user, CircleMember::ROLE_MEMBER);
            }
        }

        return ApiResponse::success([
            'user_id' => $target->user?->public_id,
            'role' => $data['role'],
        ]);
    }

    public function removeMember(
        Request $request,
        Circle $circle,
        string $user,
        CircleModerationLogger $logger,
        CircleNotificationService $notifications,
    ): JsonResponse {
        $operator = $this->requireManager($request, $circle);
        $target = $this->memberOf($circle, $user);
        if ($target->role === CircleMember::ROLE_OWNER) {
            return ApiResponse::error('CIRCLE_OWNER_CANNOT_BE_REMOVED', '圈主不能被移出圈子，请先转让圈主。', 422);
        }
        // 管理员只能移出普通成员，不能处理其他管理员
        if ($operator->role === CircleMember::ROLE_ADMIN && $target->role !== CircleMember::ROLE_MEMBER) {
            return ApiResponse::error('CIRCLE_ADMIN_CANNOT_REMOVE_MANAGER', '管理员只能移出普通成员。', 403);
        }

        DB::transaction(function () use ($circle, $target): void {
            $target->update(['status' => CircleMember::STATUS_QUIT]);
            $circle->update(['member_count' => $circle->activeMembers()->count()]);
        });

        $this->log($circle, $logger, $operator, 'member_removed', [
            'target_user_id' => $target->user?->public_id,
        ]);
        if ($target->user !== null) {
            $notifications->memberRemoved($circle, $target->user, (string) ($target->joined_at?->getTimestamp() ?? $target->id));
        }

        return ApiResponse::success(['user_id' => $target->user?->public_id, 'removed' => true]);
    }

    /**
     * 禁言 / 解除禁言：圈主与管理员可用；管理员只能处理普通成员，圈主不可被禁言。
     */
    public function muteMember(
        Request $request,
        Circle $circle,
        string $user,
        CircleModerationLogger $logger,
        CircleNotificationService $notifications,
    ): JsonResponse {
        $operator = $this->requireManager($request, $circle);
        $target = $this->memberOf($circle, $user);
        if ($target->role === CircleMember::ROLE_OWNER) {
            return ApiResponse::error('CIRCLE_OWNER_CANNOT_BE_MUTED', '圈主不能被禁言。', 422);
        }
        if ($operator->role === CircleMember::ROLE_ADMIN && $target->role !== CircleMember::ROLE_MEMBER) {
            return ApiResponse::error('CIRCLE_ADMIN_CANNOT_MUTE_MANAGER', '管理员只能禁言普通成员。', 403);
        }

        $data = $request->validate([
            'hours' => ['nullable', 'integer', 'min:1', 'max:8760', 'required_without_all:muted_until,unmute'],
            'muted_until' => ['nullable', 'date', 'after:now'],
            'unmute' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:120'],
        ]);
        $unmute = (bool) ($data['unmute'] ?? false);
        $until = null;
        if (! $unmute) {
            $until = ! empty($data['muted_until'])
                ? CarbonImmutable::parse($data['muted_until'])
                : now()->addHours((int) ($data['hours'] ?? 24));
        }
        $reason = $until === null ? null : (trim((string) ($data['reason'] ?? '')) ?: null);
        $wasMuted = $target->isMuted();
        $previousMutedUntil = $target->muted_until;
        $target->update(['muted_until' => $until, 'mute_reason' => $reason]);

        $this->log($circle, $logger, $operator, $unmute ? 'member_unmuted' : 'member_muted', [
            'target_user_id' => $target->user?->public_id,
            'muted_until' => $until?->toDateTimeString(),
            'reason' => $reason,
        ]);
        if ($target->user !== null) {
            if ($unmute) {
                // 只有原本确实处于禁言期才发解禁通知
                if ($wasMuted) {
                    $notifications->memberUnmuted($circle, $target->user, (string) ($previousMutedUntil?->getTimestamp() ?? ''));
                }
            } else {
                $notifications->memberMuted($circle, $target->user, (string) $until?->format('Y-m-d H:i'), $reason);
            }
        }

        return ApiResponse::success([
            'user_id' => $target->user?->public_id,
            'muted_until' => $target->muted_until?->toDateTimeString(),
            'mute_reason' => $target->mute_reason,
            'is_muted' => $target->isMuted(),
        ]);
    }

    /**
     * 批量移出：一次最多 50 人；圈主与管理员不可被批量移出，管理员只能移普通成员。
     */
    public function removeMembers(
        Request $request,
        Circle $circle,
        CircleModerationLogger $logger,
        CircleNotificationService $notifications,
    ): JsonResponse {
        $operator = $this->requireManager($request, $circle);
        $data = $request->validate([
            'user_ids' => ['required', 'array', 'min:1', 'max:50'],
            'user_ids.*' => ['string', 'size:26'],
        ]);
        $targetUserIds = User::query()->whereIn('public_id', $data['user_ids'])->pluck('id')->all();
        $targets = $circle->activeMembers()
            ->with('user:id,public_id,nickname')
            ->whereIn('user_id', $targetUserIds)
            ->get();
        if ($targets->isEmpty()) {
            return ApiResponse::error('CIRCLE_MEMBERS_NOT_FOUND', '没有可移出的成员，请刷新后重试。', 404);
        }
        foreach ($targets as $target) {
            if ($target->role === CircleMember::ROLE_OWNER) {
                return ApiResponse::error('CIRCLE_OWNER_CANNOT_BE_REMOVED', '圈主不能被移出圈子，请先转让圈主。', 422);
            }
            if ($operator->role === CircleMember::ROLE_ADMIN && $target->role !== CircleMember::ROLE_MEMBER) {
                return ApiResponse::error('CIRCLE_ADMIN_CANNOT_REMOVE_MANAGER', '管理员只能移出普通成员。', 403);
            }
        }

        DB::transaction(function () use ($circle, $targets): void {
            CircleMember::query()
                ->whereIn('id', $targets->pluck('id')->all())
                ->update(['status' => CircleMember::STATUS_QUIT]);
            $circle->update(['member_count' => $circle->activeMembers()->count()]);
        });

        $removedIds = $targets->map(fn (CircleMember $target) => $target->user?->public_id)->filter()->values()->all();
        $this->log($circle, $logger, $operator, 'member_removed_batch', [
            'removed_count' => count($removedIds),
            'target_user_ids' => $removedIds,
        ]);
        foreach ($targets as $target) {
            if ($target->user !== null) {
                $notifications->memberRemoved($circle, $target->user, (string) ($target->joined_at?->getTimestamp() ?? $target->id));
            }
        }

        return ApiResponse::success([
            'removed_count' => count($removedIds),
            'user_ids' => $removedIds,
        ]);
    }

    /**
     * 公告已读明细：返回未读成员分页，便于圈主点名提醒。
     */
    public function announcementReads(Request $request, Circle $circle): JsonResponse
    {
        $this->requireManager($request, $circle);
        $data = $request->validate([
            'status' => ['sometimes', 'in:read,unread'],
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
        $read = ($data['status'] ?? 'unread') === 'read';
        $readTotal = $circle->announcement === null ? 0 : max(0, $total - $unreadTotal);
        $listTotal = $read ? $readTotal : $unreadTotal;
        $query = $read
            ? $circle->activeMembers()->whereNotNull('announcement_read_at')
                ->when($circle->announcement_updated_at, fn ($q, $date) => $q->where('announcement_read_at', '>=', $date))
            : $unreadQuery;
        $items = $circle->announcement === null
            ? collect()
            : $query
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
            'total' => $total,
            'read_count' => $readTotal,
            'unread_count' => $unreadTotal,
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'page_size' => $size,
                'total' => $listTotal,
                'has_more' => $page * $size < $listTotal,
            ],
        ]);
    }

    /**
     * 一键提醒未读成员：同一版公告对同一成员只提醒一次。
     */
    public function remindAnnouncement(
        Request $request,
        Circle $circle,
        CircleModerationLogger $logger,
        CircleNotificationService $notifications,
    ): JsonResponse {
        $operator = $this->requireManager($request, $circle);
        if ($circle->announcement === null) {
            return ApiResponse::error('CIRCLE_ANNOUNCEMENT_EMPTY', '当前没有公告可提醒。', 422);
        }
        $count = $notifications->remindAnnouncement($circle, $operator->user_id);
        $this->log($circle, $logger, $operator, 'announcement_reminded', ['notified_count' => $count]);

        return ApiResponse::success(['notified_count' => $count]);
    }

    private function requireManager(Request $request, Circle $circle): CircleMember
    {
        if (! $circle->is_published) {
            abort(404);
        }
        $member = CircleMember::query()
            ->where('circle_id', $circle->id)
            ->where('user_id', $request->user()->id)
            ->where('status', CircleMember::STATUS_ACTIVE)
            ->first();
        if ($member === null || ! $member->isManager()) {
            abort(response()->json([
                'code' => 'CIRCLE_MANAGER_ONLY',
                'message' => '仅圈主与管理员可以管理圈子。',
                'data' => null,
            ], 403));
        }

        return $member;
    }

    private function requireOwner(Request $request, Circle $circle): CircleMember
    {
        if (! $circle->is_published) {
            abort(404);
        }
        $member = CircleMember::query()
            ->where('circle_id', $circle->id)
            ->where('user_id', $request->user()->id)
            ->where('status', CircleMember::STATUS_ACTIVE)
            ->first();
        if ($member === null || $member->role !== CircleMember::ROLE_OWNER) {
            abort(response()->json([
                'code' => 'CIRCLE_OWNER_ONLY',
                'message' => '仅圈主可以管理圈子。',
                'data' => null,
            ], 403));
        }

        return $member;
    }

    private function memberOf(Circle $circle, string $publicId): CircleMember
    {
        $target = User::query()->where('public_id', $publicId)->first();
        if ($target === null) {
            abort(404);
        }
        $member = CircleMember::query()
            ->with('user:id,public_id,nickname')
            ->where('circle_id', $circle->id)
            ->where('user_id', $target->id)
            ->where('status', CircleMember::STATUS_ACTIVE)
            ->first();
        if ($member === null) {
            abort(404);
        }

        return $member;
    }

    /** @param array<string, mixed> $metadata */
    private function log(Circle $circle, CircleModerationLogger $logger, CircleMember $operator, string $action, array $metadata): void
    {
        $logger->log(
            $circle,
            null,
            'user',
            $operator->user_id,
            (string) ($operator->user?->nickname ?? '圈主'),
            $action,
            $metadata,
        );
    }
}
