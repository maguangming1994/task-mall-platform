<?php

namespace App\Modules\Cps\Services;

use App\Modules\Cps\Models\CpsSetting;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class CpsSettingsService
{
    private const PROVIDER = 'yunzhan';

    private const FIELDS = [
        'enabled', 'mode', 'app_key', 'app_secret', 'promotion_id',
        'base_url', 'alliance_base_url', 'timeout_seconds',
    ];

    /** @return array<string, mixed> */
    public function effective(): array
    {
        $stored = $this->stored();
        $mode = $stored['mode'] ?? 'mock';

        return [
            'enabled' => (bool) ($stored['enabled'] ?? false),
            'mode' => in_array($mode, ['live', 'mock'], true) ? $mode : 'mock',
            'app_key' => trim((string) ($stored['app_key'] ?? '')),
            'app_secret' => trim((string) ($stored['app_secret'] ?? '')),
            'promotion_id' => trim((string) ($stored['promotion_id'] ?? '')),
            'base_url' => rtrim((string) ($stored['base_url'] ?? 'https://openapi.yunzhanxinxi.com'), '/'),
            'alliance_base_url' => rtrim((string) ($stored['alliance_base_url'] ?? 'https://alliance.yunzhanxinxi.com'), '/'),
            'timeout_seconds' => max(1, min(120, (int) ($stored['timeout_seconds'] ?? 15))),
        ];
    }

    /** @return array<string, mixed> */
    public function snapshot(): array
    {
        $effective = $this->effective();
        $record = $this->record();

        return [
            ...Arr::except($effective, ['app_secret']),
            'app_secret' => [
                'configured' => filled($effective['app_secret']),
                'masked' => $this->mask($effective['app_secret']),
            ],
            'ready' => $this->ready(),
            'callback_url' => rtrim((string) config('app.url'), '/').'/api/v1/cps/callback',
            'last_tested_at' => $record?->last_tested_at?->toIso8601String(),
            'last_test_result' => $record?->last_test_result,
        ];
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update(array $input): array
    {
        $unknown = array_diff(array_keys($input), [...self::FIELDS, 'clear_secret']);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['settings' => '包含不支持的 CPS 配置字段。']);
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
        $next['mode'] = in_array($next['mode'], ['live', 'mock'], true) ? $next['mode'] : 'mock';
        $next['timeout_seconds'] = max(1, min(120, (int) $next['timeout_seconds']));
        if ($next['mode'] === 'live' && (! filled($next['app_key']) || ! filled($next['app_secret']))) {
            throw ValidationException::withMessages(['settings' => '切换到真实模式前需要配置 app_key 与 app_secret。']);
        }

        $record = $this->record() ?? new CpsSetting(['provider' => self::PROVIDER]);
        $record->fill(Arr::only($next, self::FIELDS));
        $record->provider = self::PROVIDER;
        $record->save();

        return $this->snapshot();
    }

    public function ready(): bool
    {
        $settings = $this->effective();
        if ($settings['mode'] === 'mock') {
            return true;
        }

        return $settings['enabled']
            && filled($settings['app_key'])
            && filled($settings['app_secret']);
    }

    public function markTested(bool $ok, string $message): void
    {
        $record = $this->record() ?? new CpsSetting(['provider' => self::PROVIDER]);
        $record->provider = self::PROVIDER;
        $record->last_tested_at = now();
        $record->last_test_result = mb_substr(($ok ? '成功：' : '失败：').$message, 0, 500);
        $record->save();
    }

    /** @return array<string, mixed> */
    private function stored(): array
    {
        $record = $this->record();
        if ($record === null) {
            return [];
        }

        return [
            'enabled' => $record->enabled,
            'mode' => $record->mode,
            'app_key' => $record->app_key,
            'app_secret' => $record->app_secret,
            'promotion_id' => $record->promotion_id,
            'base_url' => $record->base_url,
            'alliance_base_url' => $record->alliance_base_url,
            'timeout_seconds' => $record->timeout_seconds,
        ];
    }

    private function record(): ?CpsSetting
    {
        return CpsSetting::query()->where('provider', self::PROVIDER)->first();
    }

    private function mask(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        return strlen($value) <= 4 ? '****' : str_repeat('*', max(4, strlen($value) - 4)).substr($value, -4);
    }
}
