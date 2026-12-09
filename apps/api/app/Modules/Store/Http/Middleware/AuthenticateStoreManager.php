<?php

namespace App\Modules\Store\Http\Middleware;

use App\Common\Support\ApiResponse;
use App\Models\User;
use App\Modules\Admin\Models\AdminSession;
use App\Modules\Admin\Services\AdminAccessTokenService;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreManagerSession;
use App\Modules\Store\Models\StoreMember;
use App\Modules\Store\Services\StoreConsoleAccessService;
use App\Modules\Store\Services\StoreManagerAuthService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AuthenticateStoreManager
{
    public function __construct(
        private readonly StoreManagerAuthService $auth,
        private readonly AdminAccessTokenService $adminTokens,
        private readonly StoreConsoleAccessService $consoleAccess,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if ($token === null || $token === '') {
            return ApiResponse::error('STORE_AUTH_REQUIRED', '门店工作台登录已过期，请重新进入。', 401);
        }

        $session = StoreManagerSession::query()
            ->with(['store'])
            ->where('token_hash', $this->auth->tokenHash($token))
            ->first();

        // 手机端门店会话不存在时，尝试按后台管理员访问令牌（店长PC工作台）解析。
        if ($session === null) {
            return $this->handleAdminToken($request, $token, $next);
        }

        if ($session->expires_at->isPast() || $session->revoked_at !== null) {
            return ApiResponse::error('STORE_AUTH_REQUIRED', '门店工作台登录已过期，请重新进入。', 401);
        }

        $user = User::query()->find($session->user_id);
        if ($user === null || $user->status !== 'active') {
            return ApiResponse::error('STORE_AUTH_REQUIRED', '账号状态异常，请重新登录。', 401);
        }

        $session->update(['last_active_at' => now()]);
        $request->attributes->set('store_session', $session);

        return $this->bindStore($request, $session->store, $user, $next);
    }

    private function handleAdminToken(Request $request, string $token, Closure $next): Response
    {
        try {
            $payload = $this->adminTokens->decode($token);
        } catch (Throwable) {
            return ApiResponse::error('STORE_AUTH_REQUIRED', '门店工作台登录已过期，请重新进入。', 401);
        }

        $session = AdminSession::query()
            ->with('adminUser')
            ->where('public_id', $payload['sid'])
            ->first();

        if ($session === null
            || $session->adminUser === null
            || $session->adminUser->public_id !== $payload['sub']
            || $session->revoked_at !== null
            || $session->expires_at->isPast()
            || $session->idle_expires_at->isPast()
            || $session->adminUser->status !== 'active'
            || $session->adminUser->is_service_account) {
            return ApiResponse::error('STORE_AUTH_REQUIRED', '门店工作台登录已过期，请重新登录。', 401);
        }

        $admin = $session->adminUser;
        $admin->loadMissing('roles');
        $isStoreManagerAccount = $admin->roles->contains(fn ($role): bool => $role->code === 'store_manager');
        $isPlatformConsole = $admin->hasPermission('store.manage');

        if (! $isStoreManagerAccount && ! $isPlatformConsole) {
            return ApiResponse::error('STORE_AUTH_REQUIRED', '当前账号没有门店工作台权限。', 403);
        }
        if ((bool) $admin->must_change_password) {
            return ApiResponse::error('ADMIN_PASSWORD_CHANGE_REQUIRED', '首次登录请先修改密码后再继续操作。', 403);
        }

        $storePublicId = trim((string) ($request->header('X-Store-Id') ?? $request->input('store_id', '')));
        if ($storePublicId === '') {
            return ApiResponse::error('STORE_REQUIRED', '请先选择要操作的门店。', 400);
        }
        $store = Store::query()->where('public_id', $storePublicId)->first();
        if ($store === null) {
            return ApiResponse::error('STORE_NOT_FOUND', '门店不存在或已被移除。', 404);
        }

        $requireActive = true;

        if ($isPlatformConsole && ! $isStoreManagerAccount) {
            if (! $this->consoleAccess->allows($admin, $store)) {
                return ApiResponse::error('STORE_OUT_OF_SCOPE', '该门店不在当前账号的校区管理范围内。', 403);
            }
            // 非营业状态门店允许平台查看，但禁止写入。
            if (! $store->isActive()) {
                if (! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
                    return ApiResponse::error('STORE_NOT_ACTIVE', '门店当前状态不可编辑，仅支持查看。', 403);
                }
                $requireActive = false;
            }
            $request->attributes->set('store_console_admin', $admin);
            $request->attributes->set('store_console_capabilities', [
                'manage' => true,
                'settle' => $admin->hasPermission('store.settle'),
                'print' => $admin->hasPermission('store.printer_manage'),
            ]);
        }

        // 店长账号按自身用户绑定；平台控制台以门店店主作为业务上下文执行。
        $actingUserId = $isStoreManagerAccount ? $admin->user_id : $store->owner_user_id;
        if ($actingUserId === null) {
            return ApiResponse::error('STORE_CONSOLE_NO_OWNER', '门店缺少店主账号，无法进入管理控制台。', 422);
        }
        $user = User::query()->withoutGlobalScope('admin_campus')->find($actingUserId);
        if ($user === null || $user->status !== 'active') {
            return ApiResponse::error('STORE_AUTH_REQUIRED', '门店店主账号状态异常，请联系平台处理。', 403);
        }

        // 沿用后台会话的空闲续期规则，避免PC工作台在使用中被误判过期。
        $idleConfig = $session->remembered
            ? 'admin_auth.remember_idle_ttl_seconds'
            : 'admin_auth.idle_ttl_seconds';
        $idleExpiry = now()->addSeconds(max(60, (int) config($idleConfig)));
        if ($idleExpiry->greaterThan($session->expires_at)) {
            $idleExpiry = $session->expires_at;
        }
        $session->update(['last_active_at' => now(), 'idle_expires_at' => $idleExpiry]);

        return $this->bindStore(
            $request,
            $store,
            $user,
            $next,
            [StoreMember::ROLE_OWNER, StoreMember::ROLE_MANAGER],
            $requireActive,
        );
    }

    /** @param list<string>|null $roles 限定可进入的门店角色；为空表示沿用原有全部有效成员规则。 */
    private function bindStore(
        Request $request,
        ?Store $store,
        User $user,
        Closure $next,
        ?array $roles = null,
        bool $requireActive = true,
    ): Response {
        if ($store === null || ($requireActive && ! $store->isActive())) {
            return ApiResponse::error('STORE_NOT_ACTIVE', '门店当前不可用，请联系平台运营。', 403);
        }

        $member = StoreMember::query()
            ->where('store_id', $store->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->when($roles !== null, fn ($query) => $query->whereIn('role', $roles))
            ->first();

        // 店长PC入口：历史门店只有 owner_user_id、缺少成员记录时，由店主访问自动补齐。
        if ($member === null && $roles !== null && (int) $store->owner_user_id === (int) $user->id) {
            $member = StoreMember::query()->updateOrCreate(
                ['store_id' => $store->id, 'user_id' => $user->id],
                ['role' => StoreMember::ROLE_OWNER, 'status' => 'active'],
            );
        }

        if ($member === null) {
            return ApiResponse::error('STORE_MEMBER_DISABLED', '当前账号的门店权限已被移除。', 403);
        }

        $request->setUserResolver(fn (): User => $user);
        $request->attributes->set('store', $store);
        $request->attributes->set('store_member', $member);

        return $next($request);
    }
}
