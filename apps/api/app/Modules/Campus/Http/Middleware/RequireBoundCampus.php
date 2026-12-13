<?php

namespace App\Modules\Campus\Http\Middleware;

use App\Common\Support\ApiResponse;
use App\Modules\Circle\Support\CircleRequestContext;
use App\Modules\Task\Models\Task;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * L1 绑定校验中间件：已登录但未绑校或档案不完整 → 403
 */
class RequireBoundCampus
{
    public function handle(Request $request, Closure $next): Response
    {
        // 口令圈成员领取本圈任务、报名圈内课程、投喂资料：不要求绑校
        $circleTask = $this->isCircleTaskRequest($request);
        $circleWhitelist = $circleTask || $this->isCircleWhitelistRequest($request);

        $bound = (bool) $request->attributes->get('campus_scope_bound', false);
        if (! $bound && ! $circleWhitelist) {
            return ApiResponse::error(
                'CAMPUS_NOT_BOUND',
                '请先绑定学校。',
                403,
                ['select_url' => '/api/v1/campuses'],
            );
        }

        // 档案完整性检查：已绑校但 grade_year/major 为空
        $user = $request->user();
        if (! $circleWhitelist && $user !== null && ($user->grade_year === null || $user->major === null)) {
            return ApiResponse::error(
                'CAMPUS_PROFILE_INCOMPLETE',
                '请补全年级和专业信息。',
                403,
                ['missing_fields' => array_filter([
                    $user->grade_year === null ? 'grade_year' : null,
                    $user->major === null ? 'major' : null,
                ]), 'bind_url' => '/api/v1/me/campus'],
            );
        }

        return $next($request);
    }

    /**
     * 当前请求是否为「口令圈成员 + 本圈任务」组合。
     */
    private function isCircleTaskRequest(Request $request): bool
    {
        if (! $request->attributes->get('circle_member', false)) {
            return false;
        }
        $circleId = $request->attributes->get('circle_database_id');
        $task = $request->route('task');
        // 领取接口手动解析任务（字符串路由参数），这里按 public_id 还原，避免被校区可见范围过滤。
        if (is_string($task) && $task !== '') {
            $task = Task::query()->withoutGlobalScope('campus_context')->where('public_id', $task)->first();
        }

        return is_int($circleId) && $task instanceof Task && (int) $task->circle_id === $circleId;
    }

    /**
     * 圈子白名单（课程报名、课程包报名、资料投喂）：
     * 仅对挂了 circle.context 且确为活跃圈成员的未绑校用户放行。
     * 任务类路由始终走 isCircleTaskRequest，避免领取非本圈任务。
     */
    private function isCircleWhitelistRequest(Request $request): bool
    {
        if ($request->route('task') !== null) {
            return false;
        }
        if (! CircleRequestContext::isActiveMember($request) || $request->user()?->campus_id !== null) {
            return false;
        }
        // 圈子壳内发动态：必须发布到当前圈子，避免未绑校用户借圈子通道发布平台级内容。
        if ($request->isMethod('post') && $request->is('api/v1/community/posts')) {
            $activeCircle = $request->attributes->get('circle_public_id');
            $targets = array_filter(array_merge(
                [$request->input('circle_id')],
                (array) $request->input('circle_ids', []),
            ));

            return is_string($activeCircle) && in_array($activeCircle, $targets, true);
        }

        return true;
    }
}
