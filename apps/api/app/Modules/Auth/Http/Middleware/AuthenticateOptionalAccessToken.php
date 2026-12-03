<?php

namespace App\Modules\Auth\Http\Middleware;

use App\Models\User;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AuthenticateOptionalAccessToken
{
    public function __construct(private readonly AccessTokenService $tokens) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if ($token === null) {
            return $next($request);
        }

        try {
            $payload = $this->tokens->decode($token);
        } catch (Throwable) {
            // 公开内容允许游客浏览：本地残留的过期/无效登录态不应阻断阅读，
            // 按游客继续处理，写操作仍由 auth 中间件要求重新登录。
            return $next($request);
        }

        $session = UserSession::query()->with(['user', 'device', 'identity'])->where('public_id', $payload['sid'])->first();
        if ($session === null
            || $session->user === null
            || $session->user->public_id !== $payload['sub']
            || $session->revoked_at !== null
            || $session->expires_at->isPast()
            || $session->device === null
            || $session->device->revoked_at !== null
            || $session->user->status !== 'active') {
            return $next($request);
        }

        if ($session->user->phone_verified_at === null
            && str_starts_with($session->identity?->provider ?? '', 'wechat_')) {
            return $next($request);
        }

        $request->setUserResolver(fn (): User => $session->user);
        $request->attributes->set('auth_session', $session);

        return $next($request);
    }
}
