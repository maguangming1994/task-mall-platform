<?php

namespace App\Modules\Yunlaba\Services;

use App\Modules\Robot\Models\RobotXpCredential;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class YunlabaSettingsService
{
    private const PROVIDER = 'yunlaba';

    private const FIELDS = [
        'enabled', 'express_external_enabled', 'store_external_enabled',
        'source', 'app_id', 'app_secret', 'base_url', 'timeout_seconds', 'retry_limit', 'urge_cooldown_seconds',
    ];

    /** @return array<string, mixed> */
    public function effective(): array
    {
        $stored = $this->stored();
        $defaults = config('services.yunlaba');

        return [
            'enabled' => (bool) ($stored['enabled'] ?? $defaults['enabled'] ?? false),
            // 各业务是否使用云喇叭外部配送；关闭后跑腿走校内接单，门店配送不再外推。
            'express_external_enabled' => (bool) ($stored['express_external_enabled'] ?? $defaults['express_external_enabled'] ?? true),
            'store_external_enabled' => (bool) ($stored['store_external_enabled'] ?? $defaults['store_external_enabled'] ?? true),
            'source' => trim((string) ($stored['source'] ?? $defaults['source'] ?? '')),
            'app_id' => trim((string) ($stored['app_id'] ?? $defaults['app_id'] ?? '')),
            'app_secret' => trim((string) ($stored['app_secret'] ?? $defaults['app_secret'] ?? '')),
            'base_url' => rtrim((string) ($stored['base_url'] ?? $defaults['base_url'] ?? 'https://pao.ylb.io'), '/'),
            'timeout_seconds' => max(1, min(120, (int) ($stored['timeout_seconds'] ?? $defaults['timeout_seconds'] ?? 15))),
            'retry_limit' => max(1, min(30, (int) ($stored['retry_limit'] ?? $defaults['retry_limit'] ?? 8))),
            'urge_cooldown_seconds' => max(0, min(3600, (int) ($stored['urge_cooldown_seconds'] ?? $defaults['urge_cooldown_seconds'] ?? 300))),
        ];
    }

    /**
     * 返回明文凭据供超级管理员核对并复制到本地环境。
     * 仅供 AdminSecretRevealController 调用，禁止进入普通快照与审计载荷。
     *
     * @return array<string, array{value: ?string, source: string}>
     */
    public function revealSecrets(): array
    {
        $effective = $this->effective();
        $stored = $this->stored();

        return [
            'app_id' => [
                'value' => $effective['app_id'],
                'source' => array_key_exists('app_id', $stored) ? 'backend' : (filled($effective['app_id']) ? 'env' : 'none'),
            ],
            'app_secret' => [
                'value' => $effective['app_secret'],
                'source' => array_key_exists('app_secret', $stored) ? 'backend' : (filled($effective['app_secret']) ? 'env' : 'none'),
            ],
            'source' => ['value' => $effective['source'], 'source' => 'configuration'],
            'base_url' => ['value' => $effective['base_url'], 'source' => 'configuration'],
        ];
    }

    /** @return array<string, mixed> */
    public function snapshot(): array
    {
        $effective = $this->effective();
        $stored = $this->stored();

        return [
            ...Arr::except($effective, ['app_secret']),
            'app_secret' => [
                'configured' => filled($effective['app_secret']),
                'masked' => $this->mask($effective['app_secret']),
                'source' => array_key_exists('app_secret', $stored) ? 'backend' : (filled($effective['app_secret']) ? 'env' : 'none'),
            ],
            'ready' => $this->ready(),
            'authorize_url' => rtrim((string) config('app.url'), '/').'/#/pages-store/yunlaba-authorize',
            'callback_url' => rtrim((string) config('app.url'), '/').'/api/v1/yunlaba/callback',
        ];
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update(array $input): array
    {
        $unknown = array_diff(array_keys($input), [...self::FIELDS, 'clear_secret']);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['settings' => '包含不支持的云喇叭配置字段。']);
        }

        $current = $this->effective();
        $next = [...$current, ...Arr::only($input, self::FIELDS)];
        if (! array_key_exists('app_secret', $input) || $input['app_secret'] === '') {
            $next['app_secret'] = $current['app_secret'];
        }
        if (($input['clear_secret'] ?? false) === true) {
            $next['app_secret'] = '';
        }
        $next['enabled'] = filter_var($next['enabled'], FILTER_VALIDATE_BOOL);
        $next['express_external_enabled'] = filter_var($next['express_external_enabled'], FILTER_VALIDATE_BOOL);
        $next['store_external_enabled'] = filter_var($next['store_external_enabled'], FILTER_VALIDATE_BOOL);
        $next['timeout_seconds'] = max(1, min(120, (int) $next['timeout_seconds']));
        $next['retry_limit'] = max(1, min(30, (int) $next['retry_limit']));
        $next['urge_cooldown_seconds'] = max(0, min(3600, (int) $next['urge_cooldown_seconds']));
        if ($next['enabled'] && (! filled($next['source']) || ! filled($next['app_id']) || ! filled($next['app_secret']))) {
            throw ValidationException::withMessages(['settings' => '启用云喇叭前需要完整配置 source、AppId 和 Secret。']);
        }

        $record = $this->record() ?? new RobotXpCredential(['provider' => self::PROVIDER]);
        $record->api_key = json_encode(Arr::only($next, self::FIELDS), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $record->save();

        return $this->snapshot();
    }

    public function ready(): bool
    {
        $settings = $this->effective();

        return $settings['enabled']
            && filled($settings['source'])
            && filled($settings['app_id'])
            && filled($settings['app_secret']);
    }

    /** @return array<string, mixed> */
    private function stored(): array
    {
        $value = $this->record()?->api_key;
        if (! filled($value)) {
            return [];
        }
        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function record(): ?RobotXpCredential
    {
        return RobotXpCredential::query()->where('provider', self::PROVIDER)->first();
    }

    private function mask(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        return strlen($value) <= 4 ? '****' : str_repeat('*', max(4, strlen($value) - 4)).substr($value, -4);
    }
}
