<?php

namespace App\Modules\Admin\Http\Middleware;

use App\Common\Support\ApiResponse;
use App\Modules\Admin\Models\AdminUser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminPasswordChanged
{
    /** 首次登录强制改密期间仍允许访问账号自身状态与改密接口。 */
    private const ALLOWED_PATHS = [
        'api/v1/admin/auth/me',
        'api/v1/admin/auth/navigation',
        'api/v1/admin/auth/password',
        'api/v1/admin/auth/logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user();
        if ($admin instanceof AdminUser
            && (bool) $admin->must_change_password
            && ! in_array($request->path(), self::ALLOWED_PATHS, true)) {
            return ApiResponse::error('ADMIN_PASSWORD_CHANGE_REQUIRED', '首次登录请先修改密码后再继续操作。', 403);
        }

        return $next($request);
    }
}
