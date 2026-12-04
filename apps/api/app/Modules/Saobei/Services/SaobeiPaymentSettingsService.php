<?php

namespace App\Modules\Saobei\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Saobei\Contracts\SaobeiCbkGateway;
use App\Modules\Saobei\Models\SaobeiAccount;
use App\Modules\Saobei\Models\SaobeiSetting;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Throwable;

class SaobeiPaymentSettingsService
{
    private const FIELDS = [
        'driver', 'inst_no', 'merchant_no', 'terminal_id', 'brand_no', 'split_channel',
        'platform_account_no', 'notify_url', 'refund_notify_url',
        'split_enabled', 'enabled', 'timeout_seconds', 'degrade_days',
    ];

    /** @var array<string,mixed>|null */
    private ?array $cache = null;

    /** @return array<string,mixed> */
    public function effective(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }
        $setting = SaobeiSetting::current();

        return $this->cache = [
            ...$setting->only(self::FIELDS),
            'terminal_key' => (string) $setting->terminal_key,
        ];
    }

    /** @return array<string,mixed> */
    public function snapshot(): array
    {
        $setting = SaobeiSetting::current();
        $effective = $this->effective();

        return [
            ...$setting->only([...self::FIELDS, 'last_tested_at', 'last_test_status', 'last_test_message']),
            // 收款模式：normal 普通收款（全额进平台商户），split 支付后冻结、业务完成再分账。
            'mode' => $setting->split_enabled ? 'split' : 'normal',
            'terminal_key' => [
                'configured' => filled($effective['terminal_key']),
                'masked' => $this->mask((string) $effective['terminal_key']),
            ],
            'ready' => $this->ready(),
        ];
    }

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function update(array $input, AdminUser $actor): array
    {
        $unknown = array_diff(array_keys($input), [...self::FIELDS, 'terminal_key']);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['settings' => '包含不支持的扫呗支付配置字段。']);
        }
        $setting = SaobeiSetting::current();
        $data = Arr::only($input, self::FIELDS);
        if (array_key_exists('terminal_key', $input) && filled($input['terminal_key'])) {
            $data['terminal_key'] = (string) $input['terminal_key'];
        }
        if (($data['driver'] ?? $setting->driver) === 'local' && ! app()->environment(['local', 'testing'])) {
            throw ValidationException::withMessages(['driver' => '生产环境不能使用本地模拟支付通道。']);
        }
        // 只有真正启用真实通道时才强制要求回调地址；单纯关闭扫呗支付不应被拦截。
        $willEnable = filter_var($data['enabled'] ?? $setting->enabled, FILTER_VALIDATE_BOOLEAN);
        if (($data['driver'] ?? $setting->driver) === 'saobei' && $willEnable && ! filled($data['notify_url'] ?? $setting->notify_url)) {
            throw ValidationException::withMessages(['notify_url' => '启用扫呗支付前需要先配置支付结果回调地址。']);
        }
        // 分账模式必须配置平台 CBK 总户，否则保存后退化为普通收款，容易误判资金去向。
        if (($data['split_enabled'] ?? $setting->split_enabled)
            && ! filled($data['platform_account_no'] ?? $setting->platform_account_no)) {
            throw ValidationException::withMessages(['platform_account_no' => '分账模式需要先配置平台 CBK 总户。']);
        }
        $setting->fill($data)->save();
        $this->syncPlatformAccount($setting);
        $this->cache = null;

        return $this->snapshot();
    }

    /**
     * 设置里的平台 CBK 总户必须同步为收款账户，否则分账计划会因找不到平台户而整体降级。
     */
    private function syncPlatformAccount(SaobeiSetting $setting): void
    {
        $accountNo = trim((string) $setting->platform_account_no);
        $account = SaobeiAccount::query()
            ->where('owner_type', SaobeiAccount::OWNER_PLATFORM)
            ->whereNull('owner_id')
            ->first();
        if ($accountNo === '') {
            $account?->update(['status' => 'disabled']);

            return;
        }
        $attributes = [
            'cbk_account_no' => $accountNo,
            'account_name' => '平台 CBK 总户',
            'channel' => 'platform',
            'status' => 'active',
            'verified_at' => now(),
        ];
        $account === null
            ? SaobeiAccount::query()->create([...$attributes, 'owner_type' => SaobeiAccount::OWNER_PLATFORM, 'owner_id' => null])
            : $account->update($attributes);
    }

    public function ready(): bool
    {
        $configuration = $this->effective();
        if (($configuration['driver'] ?? 'local') === 'local') {
            return app()->environment(['local', 'testing']);
        }
        if (($configuration['driver'] ?? '') !== 'saobei') {
            return false;
        }

        return filled($configuration['inst_no'] ?? null)
            && filled($configuration['merchant_no'] ?? null)
            && filled($configuration['terminal_id'] ?? null)
            && filled($configuration['terminal_key'] ?? null)
            && filled($configuration['notify_url'] ?? null);
    }

    public function enabledFor(string $platform): bool
    {
        // H5 浏览器收银台（wappay）的接口参数尚未按官方 WAP 章节确认，先不对外开放，避免出现支付到一半失败。
        return in_array($platform, ['wechat-mini', 'h5-wechat'], true)
            && (bool) ($this->effective()['enabled'] ?? false)
            && $this->ready();
    }

    public function splitEnabled(): bool
    {
        $configuration = $this->effective();

        return (bool) ($configuration['split_enabled'] ?? false)
            && filled($configuration['platform_account_no'] ?? null);
    }

    public function markTest(bool $ok, string $message): void
    {
        SaobeiSetting::current()->update([
            'last_tested_at' => now(),
            'last_test_status' => $ok ? 'ok' : 'failed',
            'last_test_message' => mb_substr($message, 0, 255),
        ]);
        $this->cache = null;
    }

    public function testSignature(): void
    {
        if (! $this->ready()) {
            throw ValidationException::withMessages(['settings' => '扫呗支付参数尚未配置完整。']);
        }
        if (($this->effective()['driver'] ?? 'local') === 'saobei') {
            try {
                app(SaobeiCbkGateway::class)->queryBalance((string) ($this->effective()['platform_account_no'] ?? ''));
            } catch (Throwable $exception) {
                throw ValidationException::withMessages(['settings' => '扫呗连通性测试失败：'.$exception->getMessage()]);
            }
        }
    }

    private function mask(string $value): ?string
    {
        $length = strlen($value);
        if ($length === 0) {
            return null;
        }

        return substr($value, 0, 4).str_repeat('*', max(4, $length - 8)).substr($value, -4);
    }
}
