<?php

namespace App\Modules\Circle\Http\Middleware;

use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleMember;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 圈子上下文：请求头 X-Circle-Id 为圈子 public_id。
 * 解析后写入 circle_database_id / circle_public_id / circle_role，
 * 供圈子壳接口与 client-capabilities 判断当前入口通道。
 */
class ResolveCircleContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $publicId = trim((string) $request->header('X-Circle-Id', ''));
        if ($publicId === '') {
            return $next($request);
        }

        $circle = Circle::query()
            ->where('public_id', $publicId)
            ->where('is_published', true)
            ->first();
        if ($circle === null) {
            return $next($request);
        }

        $request->attributes->set('circle_database_id', $circle->id);
        $request->attributes->set('circle_public_id', $circle->public_id);
        // 口令圈可能不挂校区，这里允许为 null，供课程可见性与报名归属使用
        $request->attributes->set('circle_campus_id', $circle->campus_id);

        $user = $request->user();
        $member = $user === null ? null : CircleMember::query()
            ->where('circle_id', $circle->id)
            ->where('user_id', $user->id)
            ->where('status', CircleMember::STATUS_ACTIVE)
            ->first();

        $request->attributes->set('circle_role', $member?->role);
        $request->attributes->set('circle_member', $member !== null);

        return $next($request);
    }
}
