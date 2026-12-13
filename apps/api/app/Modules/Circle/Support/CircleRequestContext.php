<?php

namespace App\Modules\Circle\Support;

use Illuminate\Http\Request;

/**
 * 口令圈请求上下文：仅供挂了 circle.context 中间件的「圈子白名单」接口使用。
 *
 * 白名单范围：圈内任务领取、课程/课程包报名、资料投喂。
 * 交易类（商城、跑腿、拼车等）仍必须绑校，不得接入本上下文。
 */
final class CircleRequestContext
{
    /** 当前请求是否处于活跃圈成员上下文 */
    public static function isActiveMember(Request $request): bool
    {
        return $request->attributes->get('circle_member') === true
            && is_int($request->attributes->get('circle_database_id'));
    }

    /** 圈子所属校区；口令圈可以为 null（跨校圈子） */
    public static function campusId(Request $request): ?int
    {
        $value = $request->attributes->get('circle_campus_id');

        return is_int($value) ? $value : null;
    }

    /**
     * 课程报名/课程包报名需要的圈子上文字段。
     *
     * @return array{circle_entry: bool, circle_campus_id: ?int}
     */
    public static function enrollmentOptions(Request $request): array
    {
        $active = self::isActiveMember($request);

        return [
            'circle_entry' => $active,
            'circle_campus_id' => $active ? self::campusId($request) : null,
        ];
    }
}
