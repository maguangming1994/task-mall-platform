<?php

namespace App\Modules\Task\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Task\Services\AliyunDriveAccountService;
use App\Modules\Task\Services\AliyunDriveAuthCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminNetdiskAccountController extends Controller
{
    public function show(AliyunDriveAccountService $accounts): JsonResponse
    {
        return ApiResponse::success($accounts->snapshot());
    }

    /** 授权向导第 1 步：生成阿里云盘官方登录链接（新窗口扫码/登录）。 */
    public function authorizeUrl(AliyunDriveAuthCodeService $auth): JsonResponse
    {
        return ApiResponse::success($auth->authorizeUrl());
    }

    /** 授权向导第 2 步：粘贴回调链接/code，服务端换 token 并加密入库。 */
    public function exchange(Request $request, AliyunDriveAuthCodeService $auth, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'state' => ['required', 'string', 'max:64'],
            'code' => ['required', 'string', 'max:4000'],
            'reason' => ['required', 'string', 'min:4', 'max:500'],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $snapshot = $auth->exchange($data['state'], $data['code']);
        $audit->record($admin, 'netdisk.alipan.authorize', 'netdisk_account', AliyunDriveAccountService::PROVIDER, null, $snapshot, $data['reason']);

        return ApiResponse::success($snapshot, 200, '授权成功，token 已加密保存。');
    }

    public function connect(Request $request, AliyunDriveAccountService $accounts, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'access_token' => ['required', 'string', 'max:8000'],
            'refresh_token' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'client_id' => ['sometimes', 'nullable', 'string', 'max:200'],
            'client_secret' => ['sometimes', 'nullable', 'string', 'max:200'],
            'expires_in' => ['sometimes', 'integer', 'min:300', 'max:86400'],
            'reason' => ['required', 'string', 'min:4', 'max:500'],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $reason = $data['reason'];
        unset($data['reason']);

        $snapshot = $accounts->connect($data);
        // 快照只含掩码，审计不记录任何 token 明文。
        $audit->record($admin, 'netdisk.alipan.connect', 'netdisk_account', AliyunDriveAccountService::PROVIDER, null, $snapshot, $reason);

        return ApiResponse::success($snapshot, 200, '网盘账号已绑定，素材包分析可以用它转存下载。');
    }

    public function disconnect(Request $request, AliyunDriveAccountService $accounts, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:4', 'max:500']]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $before = $accounts->snapshot();
        $accounts->disconnect();
        $audit->record($admin, 'netdisk.alipan.disconnect', 'netdisk_account', AliyunDriveAccountService::PROVIDER, $before, null, $data['reason']);

        return ApiResponse::success($accounts->snapshot(), 200, '已解绑网盘账号，本地凭证已删除。');
    }
}
