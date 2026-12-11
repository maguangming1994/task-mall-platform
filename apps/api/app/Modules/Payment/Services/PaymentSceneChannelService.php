<?php

namespace App\Modules\Payment\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Payment\Models\PaymentCashierSetting;
use App\Modules\Payment\Models\PaymentSceneChannel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentSceneChannelService
{
    /** 场景目录：渠道列表即该场景允许配置的支付方式。 */
    public const SCENES = [
        'mall_order' => ['name' => '商城 / 门店订单', 'channels' => ['wechat', 'saobei', 'wallet']],
        'second_hand_order' => ['name' => '二手闲置', 'channels' => ['wechat', 'saobei', 'wallet']],
        'express_pickup' => ['name' => '快递跑腿', 'channels' => ['wechat', 'saobei', 'wallet']],
        'course_enrollment' => ['name' => '课程报名', 'channels' => ['wechat', 'saobei', 'wallet']],
        'course_package' => ['name' => '课程包报名', 'channels' => ['wechat', 'wallet']],
        'community_promotion' => ['name' => '社区置顶 / 广告', 'channels' => ['wechat', 'saobei', 'wallet']],
        'wallet_recharge' => ['name' => '余额充值', 'channels' => ['wechat', 'saobei']],
    ];

    public function __construct(
        private readonly PaymentCapabilityService $capabilities,
    ) {}

    /** 后台配置目录（原始存储值 + 默认文案）。 */
    public function catalog(): array
    {
        return collect(self::SCENES)
            ->map(fn (array $meta, string $scene): array => $this->scenePayload($scene))
            ->values()
            ->all();
    }

    public function scenePayload(string $scene): array
    {
        $this->assertScene($scene);
        // 后台矩阵不区分端，统一按小程序端展示全局就绪状态，便于判断“场景开了但 C 端不显示”的原因。
        $global = $this->capabilities->forPlatform('wechat-mini');

        return [
            'scene' => $scene,
            'name' => self::SCENES[$scene]['name'],
            'channels' => array_map(fn (array $row): array => [
                'channel' => $row['channel'],
                'enabled' => $row['enabled'],
                'is_default' => $row['is_default'],
                'sort_order' => $row['sort_order'],
                'label' => $row['label'],
                'subtitle' => $row['subtitle'],
                'unavailable_reason' => $row['unavailable_reason'],
                'default_label' => $this->defaultLabel($row['channel'], 'wechat-mini'),
                'global_enabled' => (bool) ($global[$row['channel']]['enabled'] ?? false),
                'global_reason' => $global[$row['channel']]['reason'] ?? null,
            ], $this->rows($scene)),
        ];
    }

    /**
     * C 端场景支付能力：最终可用性 = 全局渠道能力 && 场景启用。
     *
     * @return array{default: ?string, channels: array<int,array{code: string, label: string, subtitle: ?string, enabled: bool, reason: ?string}>}
     */
    public function forScene(string $scene, string $platform, ?array $global = null): array
    {
        $this->assertScene($scene);
        $global ??= $this->capabilities->forPlatform($platform);
        $channels = [];
        foreach ($this->rows($scene) as $row) {
            $code = $row['channel'];
            $sceneEnabled = $row['enabled'];
            $globallyEnabled = (bool) ($global[$code]['enabled'] ?? false);
            $enabled = $sceneEnabled && $globallyEnabled;
            $reason = null;
            if (! $enabled) {
                $reason = filled($row['unavailable_reason'])
                    ? $row['unavailable_reason']
                    : ($sceneEnabled
                        ? ($global[$code]['reason'] ?? '该支付方式暂不可用。')
                        : '该业务暂不支持此支付方式。');
            }
            $channels[] = [
                'code' => $code,
                'label' => filled($row['label']) ? $row['label'] : $this->defaultLabel($code, $platform),
                'subtitle' => $row['subtitle'],
                'enabled' => $enabled,
                'reason' => $reason,
                'sort_order' => $row['sort_order'],
                'is_default' => $row['is_default'],
            ];
        }
        usort($channels, fn (array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']);

        $default = null;
        foreach ($channels as $channel) {
            if ($channel['is_default'] && $channel['enabled']) {
                $default = $channel['code'];
                break;
            }
        }
        if ($default === null) {
            $firstEnabled = collect($channels)->firstWhere('enabled', true);
            $default = $firstEnabled !== null ? $firstEnabled['code'] : null;
        }

        return [
            'default' => $default,
            'channels' => array_map(fn (array $channel): array => [
                'code' => $channel['code'],
                'label' => $channel['label'],
                'subtitle' => $channel['subtitle'],
                'enabled' => $channel['enabled'],
                'reason' => $channel['reason'],
            ], $channels),
        ];
    }

    /** 全场景能力，用于客户端能力一次性下发。 */
    public function scenesForPlatform(string $platform): array
    {
        $global = $this->capabilities->forPlatform($platform);
        $result = [];
        foreach (array_keys(self::SCENES) as $scene) {
            $result[$scene] = $this->forScene($scene, $platform, $global);
        }

        return $result;
    }

    /** 下单/支付入口的场景层校验；全局参数完整性仍由各支付服务自身保证。 */
    public function assertAllowed(string $scene, string $channel): void
    {
        $this->assertScene($scene);
        if (! in_array($channel, self::SCENES[$scene]['channels'], true)) {
            throw ValidationException::withMessages(['payment_method' => '该业务不支持此支付方式。']);
        }
        $row = collect($this->rows($scene))->firstWhere('channel', $channel);
        if ($row !== null && ! $row['enabled']) {
            throw ValidationException::withMessages(['payment_method' => filled($row['unavailable_reason']) ? $row['unavailable_reason'] : '该业务暂不支持此支付方式。']);
        }
    }

    public function updateScene(string $scene, array $channels, AdminUser $actor): array
    {
        $this->assertScene($scene);
        $allowed = self::SCENES[$scene]['channels'];
        $byChannel = [];
        foreach ($channels as $channel) {
            $code = (string) ($channel['channel'] ?? '');
            if (! in_array($code, $allowed, true)) {
                throw ValidationException::withMessages(['channels' => '包含该场景不支持的支付渠道。']);
            }
            if (isset($byChannel[$code])) {
                throw ValidationException::withMessages(['channels' => '支付渠道重复提交。']);
            }
            $byChannel[$code] = $channel;
        }
        if (count($byChannel) !== count($allowed)) {
            throw ValidationException::withMessages(['channels' => '请提交该场景完整的支付渠道配置。']);
        }
        $defaults = collect($byChannel)->filter(fn (array $channel): bool => (bool) ($channel['is_default'] ?? false));
        if ($defaults->count() > 1) {
            throw ValidationException::withMessages(['channels' => '每个场景只能设置一个默认支付方式。']);
        }

        DB::transaction(function () use ($scene, $byChannel): void {
            foreach ($byChannel as $code => $channel) {
                PaymentSceneChannel::query()->updateOrCreate(
                    ['scene' => $scene, 'channel' => $code],
                    [
                        'enabled' => (bool) ($channel['enabled'] ?? true),
                        'is_default' => (bool) ($channel['is_default'] ?? false),
                        'sort_order' => (int) ($channel['sort_order'] ?? 0),
                        'label' => $this->copy($channel['label'] ?? null, 40),
                        'subtitle' => $this->copy($channel['subtitle'] ?? null, 120),
                        'unavailable_reason' => $this->copy($channel['unavailable_reason'] ?? null, 120),
                    ],
                );
            }
        });

        return $this->scenePayload($scene);
    }

    public function cashier(): array
    {
        return PaymentCashierSetting::current()->only(['brand_name', 'payment_description', 'footer_tip']);
    }

    public function updateCashier(array $input): array
    {
        $setting = PaymentCashierSetting::current();
        $setting->fill([
            'brand_name' => (string) ($input['brand_name'] ?? $setting->brand_name),
            'payment_description' => (string) ($input['payment_description'] ?? $setting->payment_description),
            'footer_tip' => (string) ($input['footer_tip'] ?? $setting->footer_tip),
        ])->save();

        return $this->cashier();
    }

    public function defaultLabel(string $channel, string $platform): string
    {
        return match ($channel) {
            'wallet' => '余额支付',
            'wechat' => '微信支付',
            'saobei' => $platform === 'wechat-mini' || $platform === 'h5-wechat' ? '扫呗支付' : '扫呗支付（微信/支付宝）',
            default => $channel,
        };
    }

    /** 读取场景配置；缺失行回退内置默认，保证未 seed 的部署也可运行。 */
    private function rows(string $scene): array
    {
        $stored = PaymentSceneChannel::query()->where('scene', $scene)->get()->keyBy('channel');
        $rows = [];
        foreach (self::SCENES[$scene]['channels'] as $index => $code) {
            $row = $stored->get($code);
            $rows[] = [
                'channel' => $code,
                'enabled' => $row?->enabled ?? true,
                'is_default' => $row?->is_default ?? ($index === 0),
                'sort_order' => $row?->sort_order ?? (($index + 1) * 10),
                'label' => $row?->label,
                'subtitle' => $row?->subtitle,
                'unavailable_reason' => $row?->unavailable_reason,
            ];
        }

        return $rows;
    }

    private function assertScene(string $scene): void
    {
        if (! array_key_exists($scene, self::SCENES)) {
            throw ValidationException::withMessages(['scene' => '未知支付场景。']);
        }
    }

    private function copy(mixed $value, int $limit): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : mb_substr($value, 0, $limit);
    }
}
