<?php

namespace App\Modules\Community\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Community\Models\UserBlock;
use App\Modules\Community\Models\UserFollow;
use App\Modules\Identity\Models\UserIdentityVerification;
use App\Modules\Upload\Models\UploadedFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommunitySocialController extends Controller
{
    public function follow(Request $request, string $userId): JsonResponse
    {
        $target = $this->resolveUser($userId);
        abort_if($target->id === $request->user()->id, 422, '不能关注自己。');
        abort_if(UserBlock::existsBetween($request->user(), $target->id), 403, '拉黑状态下不能关注对方。');

        UserFollow::query()->firstOrCreate([
            'follower_id' => $request->user()->id,
            'following_id' => $target->id,
        ]);

        return ApiResponse::success($this->userState($request->user(), $target));
    }

    public function unfollow(Request $request, string $userId): JsonResponse
    {
        $target = $this->resolveUser($userId);
        UserFollow::query()
            ->where('follower_id', $request->user()->id)
            ->where('following_id', $target->id)
            ->delete();

        return ApiResponse::success($this->userState($request->user(), $target));
    }

    public function following(Request $request, string $userId): JsonResponse
    {
        return $this->listRelation($request, $userId, 'following');
    }

    public function followers(Request $request, string $userId): JsonResponse
    {
        return $this->listRelation($request, $userId, 'followers');
    }

    public function stats(Request $request): JsonResponse
    {
        return ApiResponse::success($this->counts($request->user()->id, $request->user()->id));
    }

    private function listRelation(Request $request, string $publicId, string $type): JsonResponse
    {
        $target = $this->resolveUser($publicId);
        $viewer = $request->user();

        // 对方拉黑我：与个人主页保持一致，直接 404。
        abort_if(UserBlock::query()
            ->where('blocker_user_id', $target->id)
            ->where('blocked_user_id', $viewer->id)
            ->exists(), 404);

        $data = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:30'],
        ]);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);

        // 我拉黑对方：主页内容全部屏蔽，列表返回空。
        if (UserBlock::query()->where('blocker_user_id', $viewer->id)->where('blocked_user_id', $target->id)->exists()) {
            return ApiResponse::success(['type' => $type, 'items' => [], 'pagination' => $this->pagination($page, $size, 0)]);
        }

        $isFollowing = $type === 'following';
        $ownerColumn = $isFollowing ? 'user_follows.follower_id' : 'user_follows.following_id';
        $memberColumn = $isFollowing ? 'user_follows.following_id' : 'user_follows.follower_id';

        $query = UserFollow::query()
            ->join('users', 'users.id', '=', $memberColumn)
            ->where($ownerColumn, $target->id)
            ->where('users.status', 'active');
        UserBlock::excludeFromQuery($query, $viewer, 'users.id');

        $total = (int) (clone $query)->count();
        $rows = $query->orderByDesc('user_follows.id')->forPage($page, $size)
            ->get(['user_follows.created_at', 'users.id as member_user_id']);
        $memberIds = $rows->pluck('member_user_id')->all();

        $users = User::query()->withoutGlobalScope('admin_campus')->with('campus')
            ->whereIn('id', $memberIds)->get()->keyBy('id');
        $verifiedIds = UserIdentityVerification::query()
            ->whereIn('user_id', $memberIds)->where('status', 'verified')->pluck('user_id')->all();
        $followedIds = UserFollow::query()
            ->where('follower_id', $viewer->id)->whereIn('following_id', $memberIds)->pluck('following_id')->all();

        $items = $rows->map(function (UserFollow $row) use ($users, $verifiedIds, $followedIds, $viewer): ?array {
            $user = $users->get($row->member_user_id);
            if ($user === null) {
                return null;
            }

            return [
                'id' => $user->public_id,
                'nickname' => $user->nickname ?: '校园用户',
                'avatar_url' => $this->avatarUrl($user),
                'bio' => $user->bio ?: '',
                'campus_name' => $user->campus?->name,
                'verified' => in_array($user->id, $verifiedIds, true),
                'is_followed' => in_array($user->id, $followedIds, true),
                'is_self' => $user->id === $viewer->id,
                'followed_at' => $row->created_at?->toIso8601String(),
            ];
        })->filter()->values()->all();

        return ApiResponse::success([
            'type' => $type,
            'items' => $items,
            'pagination' => $this->pagination($page, $size, $total),
        ]);
    }

    private function resolveUser(string $publicId): User
    {
        $user = User::query()->withoutGlobalScope('admin_campus')->where('public_id', $publicId)->where('status', 'active')->first();
        abort_if($user === null, 404);

        return $user;
    }

    private function avatarUrl(User $user): ?string
    {
        if ($user->avatar_file_id === null) {
            return null;
        }
        $avatar = UploadedFile::query()->find($user->avatar_file_id);

        return $avatar === null ? null : rtrim((string) config('app.url'), '/').route('user-avatars.show', ['file' => $avatar], false);
    }

    private function userState(User $viewer, User $target): array
    {
        return [
            'user_id' => $target->public_id,
            'is_followed' => UserFollow::query()
                ->where('follower_id', $viewer->id)->where('following_id', $target->id)->exists(),
        ] + $this->counts($target->id, $viewer->id);
    }

    /**
     * @return array{page:int,page_size:int,total:int,has_more:bool}
     */
    private function pagination(int $page, int $size, int $total): array
    {
        return ['page' => $page, 'page_size' => $size, 'total' => $total, 'has_more' => $page * $size < $total];
    }

    /**
     * @return array{follower_count:int,following_count:int,is_followed:bool}
     */
    private function counts(int $targetId, int $viewerId): array
    {
        return [
            'follower_count' => UserFollow::query()->where('following_id', $targetId)->count(),
            'following_count' => UserFollow::query()->where('follower_id', $targetId)->count(),
            'is_followed' => UserFollow::query()
                ->where('follower_id', $viewerId)->where('following_id', $targetId)->exists(),
        ];
    }
}
