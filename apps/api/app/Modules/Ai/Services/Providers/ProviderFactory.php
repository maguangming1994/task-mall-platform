<?php

namespace App\Modules\Ai\Services\Providers;

use App\Modules\Ai\Services\AiVisionSettingsService;

/**
 * 按配置构造 provider 链：primary → fallback。
 * primary 未配置 api_key 时回退读取旧的 services.robot_ai，保证既有部署平滑迁移。
 */
class ProviderFactory
{
    public function __construct(private readonly AiVisionSettingsService $visionSettings) {}

    /** @return list<ProviderContract> */
    public function chain(): array
    {
        $providers = [];

        $primary = $this->resolve((array) config('services.ai.providers.primary', []), true);
        if ($primary !== null) {
            $providers[] = new OpenAiCompatibleProvider('primary', $primary['base_url'], $primary['api_key'], $primary['model']);
        }

        $fallback = $this->resolve((array) config('services.ai.providers.fallback', []), false);
        if ($fallback !== null) {
            $providers[] = new OpenAiCompatibleProvider('fallback', $fallback['base_url'], $fallback['api_key'], $fallback['model']);
        }

        return $providers;
    }

    /**
     * 视觉（多模态）provider 链。
     *
     * 优先使用后台「AI 视觉模型」热更新配置（加密存库、保存即生效）；
     * 后台未配置时由 AiVisionSettingsService 回退到环境变量。
     *
     * @return list<ProviderContract>
     */
    public function visionChain(): array
    {
        $settings = $this->visionSettings->effective();
        if (! $settings['enabled'] || $settings['base_url'] === '' || $settings['api_key'] === '' || $settings['model'] === '') {
            return [];
        }

        return [new OpenAiCompatibleProvider('vision', $settings['base_url'], $settings['api_key'], $settings['model'])];
    }

    /**
     * @param  array<string,mixed>  $config
     * @return array{base_url:string,api_key:string,model:string}|null
     */
    private function resolve(array $config, bool $allowLegacy): ?array
    {
        if ($allowLegacy && trim((string) ($config['api_key'] ?? '')) === '') {
            $legacy = (array) config('services.robot_ai', []);
            if (trim((string) ($legacy['api_key'] ?? '')) !== '') {
                $config = array_merge($config, $legacy);
            }
        }

        $baseUrl = trim((string) ($config['base_url'] ?? ''));
        $apiKey = trim((string) ($config['api_key'] ?? ''));
        $model = trim((string) ($config['model'] ?? ''));

        if ($baseUrl === '' || $apiKey === '' || $model === '') {
            return null;
        }

        return ['base_url' => $baseUrl, 'api_key' => $apiKey, 'model' => $model];
    }
}
