<?php

namespace App\Modules\Account\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Account\Models\UserBrowseHistory;
use App\Modules\Community\Models\CommunityPostFavorite;
use App\Modules\Operations\Services\ModuleGateService;
use App\Modules\Product\Models\ProductFavorite;
use App\Modules\SecondHand\Models\SecondHandFavorite;
use App\Modules\SecondHand\Models\SecondHandItem;
use App\Modules\SecondHand\Models\SecondHandOrder;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskClaim;
use App\Modules\Task\Models\TaskPublisher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 个人中心「我的任务 / 我的闲置」角标统计，模块关闭时对应分组返回 0。
 */
class UserCenterStatsController extends Controller
{
    public function show(Request $request, ModuleGateService $gate): JsonResponse
    {
        /** @var User $user */ $user = $request->user();

        $secondHand = ['published' => 0, 'sold' => 0, 'bought' => 0];
        $tasks = ['published' => 0, 'accepted' => 0, 'in_progress' => 0];
        $favorites = ['product' => 0, 'second_hand' => 0, 'post' => 0];
        $history = ['product' => 0, 'second_hand' => 0, 'post' => 0];

        if ($gate->effectiveForRequest($request, 'module_second_hand')) {
            $secondHand = [
                'published' => SecondHandItem::query()->where('seller_user_id', $user->id)->count(),
                'sold' => SecondHandOrder::query()->where('seller_user_id', $user->id)->count(),
                'bought' => SecondHandOrder::query()->where('buyer_user_id', $user->id)->count(),
            ];
            $favorites['second_hand'] = SecondHandFavorite::query()->where('user_id', $user->id)->count();
            $history['second_hand'] = UserBrowseHistory::query()
                ->where('user_id', $user->id)->where('target_type', 'second_hand')->count();
        }

        if ($gate->effectiveForRequest($request, 'module_tasks')) {
            $tasks = [
                'published' => $this->publishedTaskCount($user),
                'accepted' => TaskClaim::query()->where('user_id', $user->id)->count(),
                'in_progress' => TaskClaim::query()
                    ->where('user_id', $user->id)
                    ->whereIn('status', ['claimed', 'withdrawn', 'rejected'])
                    ->count(),
            ];
        }

        if ($gate->effectiveForRequest($request, 'module_mall')) {
            $favorites['product'] = ProductFavorite::query()->where('user_id', $user->id)->count();
            $history['product'] = UserBrowseHistory::query()
                ->where('user_id', $user->id)->where('target_type', 'product')->count();
        }
        if ($gate->effectiveForRequest($request, 'module_community')) {
            $favorites['post'] = CommunityPostFavorite::query()->where('user_id', $user->id)->count();
            $history['post'] = UserBrowseHistory::query()
                ->where('user_id', $user->id)->where('target_type', 'post')->count();
        }

        return ApiResponse::success([
            'second_hand' => $secondHand,
            'tasks' => $tasks,
            'favorites' => $favorites,
            'history' => $history,
        ]);
    }

    /** 任务发布中心的「我发布的」按发布方主体计数，未开通发布权限时恒为 0。 */
    private function publishedTaskCount(User $user): int
    {
        if (! $user->can_publish_tasks && ! $user->can_publish_talent_tasks) {
            return 0;
        }
        $adminUserId = TaskPublisher::query()
            ->where('publisher_type', 'user')
            ->where('linked_user_id', $user->id)
            ->value('admin_user_id');
        if ($adminUserId === null) {
            return 0;
        }

        return Task::query()->where('created_by_admin_id', $adminUserId)->count();
    }
}
