<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Ai\Services\AiVisionSettingsService;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Auth\Services\SmsProviderSettingsService;
use App\Modules\Auth\Services\WechatProviderSettingsService;
use App\Modules\Community\Services\CommunityContentSecuritySettingsService;
use App\Modules\Identity\Services\IdentityVerificationSettingsService;
use App\Modules\Media\Models\MediaStorageProvider;
use App\Modules\Media\Services\AgentMediaStorageService;
use App\Modules\Media\Services\MediaStorageService;
use App\Modules\Payment\Services\WechatPaymentSettingsService;
use App\Modules\Robot\Services\XpRobotSettingsService;
use App\Modules\Yunlaba\Services\YunlabaSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 第三方服务密钥明文回显。
 *
 * 后台设置页默认只返回掩码；超级管理员点按“查看完整密钥”时才通过本接口
 * 读取明文，用于核对并以本地环境变量测试。每次调用写入审计日志，
 * 审计载荷只记录字段名，绝不记录密钥值。
 */
class AdminSecretRevealController extends Controller
{
    public function __invoke(
        Request $request,
        AuditLogger $audit,
        WechatPaymentSettingsService $wechatPay,
        WechatProviderSettingsService $wechatProvider,
        SmsProviderSettingsService $sms,
        IdentityVerificationSettingsService $identity,
        MediaStorageService $mediaStorage,
        AgentMediaStorageService $agentStorage,
        CommunityContentSecuritySettingsService $contentSecurity,
        YunlabaSettingsService $yunlaba,
        XpRobotSettingsService $xpRobot,
        AiVisionSettingsService $aiVision,
    ): JsonResponse {
        $admin = $request->user();
        if (! $this->isSuperAdmin($admin)) {
            return ApiResponse::error('ADMIN_PERMISSION_DENIED', '仅超级管理员可查看完整密钥。', 403);
        }

        $data = $request->validate([
            'provider' => ['required', 'in:wechat_pay,wechat_mini,wechat_official_account,sms_aliyun,identity_aliyun,media_cos,agent_cos,content_security_aliyun,yunlaba,xp_robot,ai_vision'],
            'storage_provider' => ['required_if:provider,media_cos', 'string', 'max:32'],
            'agent' => ['required_if:provider,agent_cos', 'string', 'max:64'],
        ]);
        $provider = (string) $data['provider'];

        $fields = match ($provider) {
            'wechat_pay' => $wechatPay->revealSecrets(),
            'wechat_mini' => $wechatProvider->revealSecrets('mini'),
            'wechat_official_account' => $wechatProvider->revealSecrets('official_account'),
            'sms_aliyun' => $sms->revealSecrets(),
            'identity_aliyun' => $identity->revealSecrets(),
            'content_security_aliyun' => $contentSecurity->revealSecrets(),
            'yunlaba' => $yunlaba->revealSecrets(),
            'xp_robot' => $xpRobot->revealSecrets(),
            'ai_vision' => $aiVision->revealSecrets(),
            'media_cos' => $mediaStorage->revealProviderSecrets(
                MediaStorageProvider::query()->where('provider', (string) $data['storage_provider'])->firstOrFail()
            ),
            'agent_cos' => $agentStorage->revealSecrets(
                AdminUser::query()->where('public_id', (string) $data['agent'])->firstOrFail()
            ),
        };

        $audit->record($admin, 'settings.secrets.reveal', 'admin_secret', $provider, null, [
            'provider' => $provider,
            'agent' => $data['agent'] ?? null,
            'storage_provider' => $data['storage_provider'] ?? null,
            'fields' => array_keys(array_filter(
                $fields,
                static fn (array $field): bool => filled($field['value'] ?? null),
            )),
        ], '超级管理员查看第三方服务完整密钥。');

        return ApiResponse::success(['provider' => $provider, 'fields' => $fields]);
    }

    private function isSuperAdmin(mixed $admin): bool
    {
        return $admin instanceof AdminUser
            && $admin->hasPermission('settings.manage')
            && $admin->roles()->where('code', 'super_admin')->exists();
    }
}
