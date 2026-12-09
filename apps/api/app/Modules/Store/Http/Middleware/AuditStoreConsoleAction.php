<?php

namespace App\Modules\Store\Http\Middleware;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 平台管理员通过单店控制台产生的写操作统一留痕。
 * 店长手机端/店长PC会话不在此记录（没有 store_console_admin 属性）。
 */
class AuditStoreConsoleAction
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $admin = $request->attributes->get('store_console_admin');
        $store = $request->attributes->get('store');
        if ($admin instanceof AdminUser
            && $store !== null
            && ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            $this->audit->record(
                $admin,
                'store.console.'.mb_strtolower($request->method()),
                'store',
                $store->public_id,
                null,
                [
                    'path' => $request->path(),
                    'status' => $response->getStatusCode(),
                    'payload' => $this->safePayload($request),
                ],
            );
        }

        return $response;
    }

    /** @return array<string, mixed> */
    private function safePayload(Request $request): array
    {
        return collect($request->all())
            ->except(['password', 'current_password', 'new_password', 'password_confirmation'])
            ->all();
    }
}
