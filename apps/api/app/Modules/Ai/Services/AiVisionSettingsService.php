<?php

namespace App\Modules\Ai\Services;

use App\Modules\Robot\Models\RobotXpCredential;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * AI 视觉模型（素材包图片分类）后台热更新配置。
 *
 * 与云喇叭等第三方服务同一套模式：配置加密存库、后台只回显掩码、
 * 超级管理员可核对明文；保存即生效，不需要改 .env 或重启服务。
 * 后台未保存过时回退到环境变量 services.ai.vision / services.ai.providers.primary。
 */
class AiVisionSettingsService
{
    private const PROVIDER = 'ai_vision';

    private const FIELDS = ['enabled', 'base_url', 'api_key', 'model', 'timeout_seconds'];

    /** @return array{enabled:bool,base_url:string,api_key:string,model:string,timeout_seconds:int} */
    public function effective(): array
    {
        $stored = $this->stored();
        $vision = (array) config('services.ai.vision', []);
        $primary = (array) config('services.ai.providers.primary', []);

        return [
            'enabled' => (bool) ($stored['enabled'] ?? config('services.ai.scenes.material_classify.enabled', true)),
            'base_url' => rtrim((string) ($stored['base_url'] ?? $this->firstFilled($vision['base_url'] ?? null, $primary['base_url'] ?? null, config('services.ai.base_url'))), '/'),
            'api_key' => trim((string) ($stored['api_key'] ?? $this->firstFilled($vision['api_key'] ?? null, $primary['api_key'] ?? null, config('services.ai.api_key')))),
            'model' => trim((string) ($stored['model'] ?? $this->firstFilled($vision['model'] ?? null, $primary['model'] ?? null, config('services.ai.model')))),
            'timeout_seconds' => max(5, min(120, (int) ($stored['timeout_seconds'] ?? 45))),
        ];
    }

    public function ready(): bool
    {
        $settings = $this->effective();

        return $settings['enabled']
            && $settings['base_url'] !== ''
            && $settings['api_key'] !== ''
            && $settings['model'] !== '';
    }

    /** @return array<string,mixed> */
    public function snapshot(): array
    {
        $effective = $this->effective();
        $stored = $this->stored();
        $record = $this->record();

        return [
            ...Arr::except($effective, ['api_key']),
            'api_key' => [
                'configured' => $effective['api_key'] !== '',
                'masked' => $this->mask($effective['api_key']),
                'source' => array_key_exists('api_key', $stored) ? 'backend' : ($effective['api_key'] !== '' ? 'env' : 'none'),
            ],
            'ready' => $this->ready(),
            'last_test_status' => $record?->last_test_status,
            'last_test_message' => $record?->last_test_message,
            'last_tested_at' => $record?->last_tested_at?->toIso8601String(),
        ];
    }

    /**
     * 明文回显，仅供 AdminSecretRevealController 调用；禁止进入普通快照与审计载荷。
     *
     * @return array<string,array{value:?string,source:string}>
     */
    public function revealSecrets(): array
    {
        $effective = $this->effective();
        $stored = $this->stored();

        return [
            'base_url' => ['value' => $effective['base_url'], 'source' => 'configuration'],
            'model' => ['value' => $effective['model'], 'source' => 'configuration'],
            'api_key' => [
                'value' => $effective['api_key'],
                'source' => array_key_exists('api_key', $stored) ? 'backend' : ($effective['api_key'] !== '' ? 'env' : 'none'),
            ],
        ];
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public function update(array $input): array
    {
        $unknown = array_diff(array_keys($input), [...self::FIELDS, 'clear_secret']);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['settings' => '包含不支持的 AI 视觉配置字段。']);
        }

        $current = $this->effective();
        $next = [...$current, ...Arr::only($input, self::FIELDS)];
        // 密钥留空 = 保留原值，避免每次保存都被掩码覆盖。
        if (! array_key_exists('api_key', $input) || $input['api_key'] === '') {
            $next['api_key'] = $current['api_key'];
        }
        if (($input['clear_secret'] ?? false) === true) {
            $next['api_key'] = '';
        }
        $next['enabled'] = filter_var($next['enabled'], FILTER_VALIDATE_BOOL);
        $next['base_url'] = rtrim(trim((string) $next['base_url']), '/');
        $next['model'] = trim((string) $next['model']);
        $next['timeout_seconds'] = max(5, min(120, (int) $next['timeout_seconds']));
        if ($next['enabled'] && ($next['base_url'] === '' || $next['model'] === '' || $next['api_key'] === '')) {
            throw ValidationException::withMessages(['settings' => '启用素材包 AI 分类前，需要完整填写服务地址、模型名称和 API Key。']);
        }

        $record = $this->record() ?? new RobotXpCredential(['provider' => self::PROVIDER]);
        $record->api_key = json_encode(Arr::only($next, self::FIELDS), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $record->save();

        return $this->snapshot();
    }

    /** 用当前生效配置发一次最小请求，验证地址 / 密钥 / 模型是否可用。 */
    public function test(): array
    {
        if (! $this->ready()) {
            throw ValidationException::withMessages(['settings' => '请先完整填写并启用 AI 视觉配置，再测试连接。']);
        }
        $settings = $this->effective();
        $record = $this->record() ?? new RobotXpCredential(['provider' => self::PROVIDER]);

        try {
            $response = Http::withToken($settings['api_key'])
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout($settings['timeout_seconds'])
                ->post($settings['base_url'].'/chat/completions', [
                    'model' => $settings['model'],
                    'messages' => [['role' => 'user', 'content' => 'ping']],
                    'max_tokens' => 1,
                ]);
            $ok = $response->successful() && filled($response->json('choices.0.message.content'));
            $message = $ok
                ? '连接成功，模型 '.$settings['model'].' 可用。'
                : '接口返回 HTTP '.$response->status().'：'.mb_substr((string) ($response->json('error.message') ?? $response->body()), 0, 200);
        } catch (Throwable $exception) {
            $ok = false;
            $message = '请求失败：'.mb_substr($exception->getMessage(), 0, 200);
        }

        $record->last_tested_at = now();
        $record->last_test_status = $ok ? 'success' : 'failed';
        $record->last_test_message = $message;
        $record->save();

        return ['ok' => $ok, 'message' => $message, 'tested_at' => now()->toIso8601String()];
    }

    /** @return array<string,mixed> */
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

    private function firstFilled(mixed ...$values): string
    {
        foreach ($values as $value) {
            $text = trim((string) $value);
            if ($text !== '') {
                return $text;
            }
        }

        return '';
    }

    private function mask(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        return strlen($value) <= 4 ? '****' : str_repeat('*', max(4, strlen($value) - 4)).substr($value, -4);
    }
}
