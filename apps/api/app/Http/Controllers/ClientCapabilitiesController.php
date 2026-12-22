<?php

namespace App\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Modules\Auth\Services\WechatIdentityProvider;
use App\Modules\Auth\Services\WechatProviderSettingsService;
use App\Modules\Campus\Models\CampusMembershipChange;
use App\Modules\CampusChannel\CampusChannelSwitch;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleMember;
use App\Modules\Notification\Services\NotificationSceneConfigService;
use App\Modules\Operations\Services\ModuleGateService;
use App\Modules\Operations\Services\ReleaseControlService;
use App\Modules\Payment\Services\PaymentCapabilityService;
use App\Modules\Payment\Services\PaymentSceneChannelService;
use App\Modules\Settings\Services\SystemSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientCapabilitiesController extends Controller
{
    /**
     * 非模块的实验性开关：仍走全局灰度，不受校区覆盖影响。
     */
    private const EXPERIMENTAL_FLAG_CODES = ['checkout_v2', 'community_video', 'external_notifications'];

    /**
     * 圈子通道可用模块：口令入圈用户不绑校，仅保留圈内与学习成长类模块。
     * 交易类（商城/跑腿/拼车等）仍需绑定校区，不在白名单内。
     */
    private const CIRCLE_ALLOWED_MODULE_CODES = [
        'module_circle',
        'module_tasks',
        'module_course',
        'module_exam',
        'module_material',
        'module_material_post',
        'module_talent',
        'module_referrals',
        'module_ai_lab',
    ];

    public function show(
        Request $request,
        WechatIdentityProvider $wechat,
        ReleaseControlService $releases,
        ModuleGateService $gates,
        PaymentCapabilityService $payments,
        PaymentSceneChannelService $paymentScenes,
        WechatProviderSettingsService $wechatSettings,
        NotificationSceneConfigService $notificationScenes,
        SystemSettingService $settings,
    ): JsonResponse {
        $data = validator([
            'client_platform' => $request->header('X-Client-Platform'),
        ], [
            'client_platform' => ['required', 'in:wechat-mini,h5-wechat,h5-browser'],
        ])->validate();
        $platform = $data['client_platform'];
        $loginMethods = ['phone'];
        if ($platform === 'wechat-mini' && $wechat->available('wechat_mini')) {
            array_unshift($loginMethods, 'wechat_mini');
        }
        if ($platform === 'h5-wechat' && $wechat->available('wechat_oa')) {
            array_unshift($loginMethods, 'wechat_oa');
        }
        $paymentCapabilities = $payments->forPlatform($platform);
        $cashPaymentMethods = collect(['wechat', 'saobei', 'wallet'])
            ->filter(fn (string $method) => $paymentCapabilities[$method]['enabled'])
            ->values()
            ->all();
        $notificationChannels = ['in_app'];
        if ($platform === 'wechat-mini' && collect($notificationScenes->catalog())->contains(fn (array $scene): bool => $scene['enabled'] && in_array('wechat_mini', $scene['channels'], true) && $scene['templates']['wechat_mini']['ready'])) {
            $notificationChannels[] = 'wechat_mini';
        }

        $subject = (string) ($request->header('X-Device-Id') ?: 'anonymous');
        $reviewing = $releases->enabled('review_in_progress', $subject, $platform);
        $reviewStatus = $reviewing ? 'reviewing' : 'reviewed';

        // 13 个功能模块按「全局开关 × 校区覆盖 × 父链」合并（与后端门禁同一口径）；
        // 校区上下文与门禁中间件一致：登录用户 campus_id 优先，否则取 X-Campus-Id 解析值。
        $resolvedCampusId = $gates->campusIdFromRequest($request);
        $moduleFlags = $gates->allEffective($resolvedCampusId, $subject, $platform);
        $experimentalFlags = collect(self::EXPERIMENTAL_FLAG_CODES)
            ->mapWithKeys(fn (string $code) => [$code => $releases->enabled($code, $subject, $platform)])
            ->all();

        // 校园档案完整性：登录用户未绑校或档案不完整（grade_year/major 为空）时前端弹门禁
        $user = $request->user();
        $campusRequired = $user !== null && (
            $user->campus_id === null
            || $user->grade_year === null
            || $user->major === null
        );

        // 校区隔离：当前学校档案 + 换校冷却状态（供换校页与阻断态直接渲染）
        $campus = null;
        $campusChange = null;
        if ($user !== null && $user->campus_id !== null) {
            $campusModel = $user->campus;
            if ($campusModel !== null) {
                $campus = [
                    'id' => $campusModel->public_id,
                    'name' => $campusModel->name,
                    'isolation_mode' => $campusModel->isolation_mode ?? 'legacy',
                ];
            }
            try {
                $cooldownDays = (int) ($settings->read('campus.change_cooldown_days')['value'] ?? 30);
            } catch (\Throwable) {
                $cooldownDays = 30;
            }
            $lastChange = CampusMembershipChange::query()
                ->where('user_id', $user->id)
                ->whereNull('changed_by_admin_id')
                ->where('reason', '!=', 'backfill_default')
                ->latest('created_at')
                ->first();
            $boundAt = CampusMembershipChange::query()
                ->where('user_id', $user->id)
                ->where('to_campus_id', $user->campus_id)
                ->latest('created_at')
                ->first(['created_at'])?->created_at;
            $nextChangeAt = $lastChange === null
                ? null
                : $lastChange->created_at->copy()->addDays(max(0, $cooldownDays));
            $campusChange = [
                'cooldown_days' => $cooldownDays,
                'bound_at' => $boundAt?->toIso8601String(),
                'next_available_at' => $nextChangeAt?->toIso8601String(),
                'can_change' => $nextChangeAt === null || $nextChangeAt->isPast(),
            ];
        }

        // 圈子壳入口：请求头 X-Circle-Id 表示当前处于圈子上下文，
        // 只有真实活跃成员才把入口通道切换为 circle，避免仅带 header 绕过绑校。
        $entryChannel = 'campus';
        $circlePayload = null;
        $circlePublicId = trim((string) $request->header('X-Circle-Id', ''));
        if ($circlePublicId !== '' && $user !== null) {
            $activeCircle = Circle::query()
                ->where('public_id', $circlePublicId)
                ->where('is_published', true)
                ->first();
            if ($activeCircle !== null) {
                $activeMember = CircleMember::query()
                    ->where('circle_id', $activeCircle->id)
                    ->where('user_id', $user->id)
                    ->where('status', CircleMember::STATUS_ACTIVE)
                    ->first();
                if ($activeMember !== null) {
                    $entryChannel = 'circle';
                }
                $circlePayload = [
                    'id' => $activeCircle->public_id,
                    'name' => $activeCircle->name,
                    'access_mode' => $activeCircle->access_mode,
                    'is_member' => $activeMember !== null,
                    'my_role' => $activeMember?->role,
                ];
            }
        }

        return ApiResponse::success([
            'campus_channel' => ['enabled' => app(CampusChannelSwitch::class)->enabled()],
            'version' => 8,
            'entry_channel' => $entryChannel,
            'circle' => $circlePayload,
            'circle_allowed_modules' => self::CIRCLE_ALLOWED_MODULE_CODES,
            // 本次模块判定实际使用的校区（public_id；登录用户以账号校区为准），无校区上下文时为 null
            'campus_id' => $gates->campusPublicIdFromRequest($request),
            'campus_required' => $campusRequired,
            'campus' => $campus,
            'campus_change' => $campusChange,
            'campus_profile' => $user !== null ? [
                'grade_year' => $user->grade_year,
                'major' => $user->major,
                'college' => $user->college,
            ] : null,
            'platform' => $platform,
            'visitor_browsing' => true,
            'login_methods' => $loginMethods,
            'wechat_official_account_app_id' => $platform === 'h5-wechat'
                ? $wechatSettings->effective('official_account')['app_id']
                : null,
            'share_methods' => match ($platform) {
                'wechat-mini' => ['mini_card', 'qr_code'],
                'h5-wechat' => ['wechat_js', 'copy_link'],
                default => ['web_share', 'copy_link'],
            },
            'cash_payment_methods' => $cashPaymentMethods,
            'payment_methods' => [
                ['code' => 'wechat', 'label' => '微信全额支付', ...$paymentCapabilities['wechat']],
                ['code' => 'saobei', 'label' => $platform === 'wechat-mini' ? '扫呗支付' : '扫呗支付（微信/支付宝）', ...$paymentCapabilities['saobei']],
                ['code' => 'wallet', 'label' => '余额全额支付', ...$paymentCapabilities['wallet']],
            ],
            'wechat_payment_enabled' => $paymentCapabilities['wechat']['enabled'],
            'saobei_payment_enabled' => $paymentCapabilities['saobei']['enabled'],
            'wallet_payment_enabled' => $paymentCapabilities['wallet']['enabled'],
            // 场景化支付配置（渠道开关/文案/默认渠道）与收银台展示模板；旧字段保留兼容。
            'payment_scenes' => $paymentScenes->scenesForPlatform($platform),
            'payment_cashier' => $paymentScenes->cashier(),
            'external_task_publishing_enabled' => false,
            'external_task_publishing_stage' => 'closed',
            'h5_payment_status' => $platform === 'wechat-mini' ? 'not_applicable' : ($paymentCapabilities['wechat']['enabled'] ? 'enabled' : 'unavailable'),
            'payment_unavailable_message' => $cashPaymentMethods === [] ? '当前没有可用的现金支付方式，请联系平台管理员。' : null,
            'wechat_payment_unavailable_message' => $paymentCapabilities['wechat']['reason'],
            'saobei_payment_unavailable_message' => $paymentCapabilities['saobei']['reason'],
            'wallet_payment_unavailable_message' => $paymentCapabilities['wallet']['reason'],
            'open_in_wechat_url' => null,
            'notification_channels' => $notificationChannels,
            'review_status' => $reviewStatus,
            'feature_flags' => $moduleFlags + $experimentalFlags,
            'module_placeholders' => $releases->modulePlaceholders($reviewStatus),
        ]);
    }
}
