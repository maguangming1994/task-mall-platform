<?php

namespace App\Modules\Ai\Services;

use App\Modules\Ai\Exceptions\AiCallFailedException;
use App\Modules\Ai\Exceptions\AiNotConfiguredException;
use App\Modules\Ai\Services\Providers\ProviderContract;
use App\Modules\Ai\Services\Providers\ProviderFactory;
use App\Modules\Settings\Services\SystemSettingService;
use Throwable;

/**
 * AI 网关：所有 AI 调用的唯一出口。
 * 统一负责场景开关、配额、provider 主备切换、JSON 解析与调用记账。
 */
class AiGateway
{
    private const SCENE_DEFAULTS = [
        'enabled' => true,
        'temperature' => 0.7,
        'max_tokens' => 800,
        'timeout' => 20,
        'daily_calls' => 0,
        'fail_mode' => 'open',
    ];

    public function __construct(
        private readonly ProviderFactory $providers,
        private readonly AiUsageRecorder $usage,
        private readonly SystemSettingService $settings,
    ) {}

    /** 总闸 + 场景开关 + 至少一个可用 provider。 */
    public function enabled(?string $scene = null): bool
    {
        $flag = config('services.ai.enabled');
        if ($flag !== null && ! (bool) $flag) {
            return false;
        }

        if ($scene !== null && (bool) ($this->sceneConfig($scene)['enabled'] ?? true) === false) {
            return false;
        }

        return $this->providers->chain() !== [];
    }

    /**
     * @param  list<array{role:string,content:string}>  $messages
     * @param  array<string,mixed>  $context  user_id / admin_user_id / subject_type / subject_id / prompt_version
     */
    public function text(string $scene, array $messages, array $context = []): string
    {
        return $this->complete($scene, $messages, $context)['content'];
    }

    /**
     * @param  list<array{role:string,content:string}>  $messages
     * @param  array<string,mixed>  $context
     * @return array<string,mixed>
     *
     * @throws AiCallFailedException 输出不是可解析的 JSON 对象
     */
    public function json(string $scene, array $messages, array $context = []): array
    {
        $decoded = self::decodeJson($this->complete($scene, $messages, $context)['content']);
        if ($decoded === null) {
            throw new AiCallFailedException('AI 未返回可解析的 JSON，请重试。', 'bad_json');
        }

        return $decoded;
    }

    /**
     * 语义分类：给定候选标签，要求模型只能返回其中之一。
     *
     * @param  list<string>  $labels
     * @param  array<string,mixed>  $context
     * @return array{label:string,reason:string}
     */
    public function classify(string $scene, string $text, array $labels, array $context = []): array
    {
        $allowed = implode('、', $labels);
        $messages = [
            ['role' => 'system', 'content' => '你是内容审核助手，只输出 JSON，不要解释。'],
            ['role' => 'user', 'content' => "判断以下校园社区内容的语义风险，只能从这些值中选一个：{$allowed}。\n"
                ."soft_ad（软广引流）、联系方式、擦边暗示、校园贷或刷单招募、无意义刷帖、引战辱骂判为 risky；正常校园交流判为 safe。\n"
                ."只输出 JSON：{\"label\":\"可选值之一\",\"reason\":\"不超过 50 字\"}\n"
                ."内容：\n".mb_substr($text, 0, 2000)],
        ];

        $decoded = $this->json($scene, $messages, $context);
        $label = trim((string) ($decoded['label'] ?? ''));
        if (! in_array($label, $labels, true)) {
            throw new AiCallFailedException('AI 返回的判定不在允许范围内。', 'bad_label');
        }

        return [
            'label' => $label,
            'reason' => mb_substr(trim((string) ($decoded['reason'] ?? '')), 0, 200),
        ];
    }

    /**
     * @param  list<array{role:string,content:string}>  $messages
     * @param  array<string,mixed>  $context
     * @return array{content:string,prompt_tokens:int,completion_tokens:int}
     */
    private function complete(string $scene, array $messages, array $context): array
    {
        $sceneConfig = $this->sceneConfig($scene);

        if (! $this->enabled($scene)) {
            throw new AiNotConfiguredException('AI 未配置或场景已关闭（'.$scene.'）。');
        }

        $this->usage->assertWithinQuota($scene, $sceneConfig);

        $context['input_hash'] = hash('sha256', (string) json_encode($messages));
        $options = [
            'temperature' => $sceneConfig['temperature'] ?? null,
            'max_tokens' => $sceneConfig['max_tokens'] ?? null,
            'timeout' => $sceneConfig['timeout'] ?? null,
        ];

        $lastError = null;
        foreach ($this->providers->chain() as $provider) {
            $startedAt = microtime(true);
            try {
                $result = $provider->chat($messages, $options);
            } catch (AiCallFailedException $exception) {
                $lastError = $exception;
                $this->recordSafely($scene, $provider, 'failed', [
                    'latency_ms' => $this->elapsedMs($startedAt),
                ], $context, $exception->errorCode(), $exception->getMessage());

                continue;
            }

            $this->recordSafely($scene, $provider, 'success', [
                'prompt_tokens' => $result['prompt_tokens'],
                'completion_tokens' => $result['completion_tokens'],
                'latency_ms' => $this->elapsedMs($startedAt),
            ], $context);

            return $result;
        }

        throw $lastError ?? new AiNotConfiguredException('AI 未配置或场景已关闭（'.$scene.'）。');
    }

    /**
     * @param  array<string,mixed>  $usage
     * @param  array<string,mixed>  $context
     */
    private function recordSafely(
        string $scene,
        ProviderContract $provider,
        string $status,
        array $usage,
        array $context,
        ?string $errorCode = null,
        ?string $errorMessage = null,
    ): void {
        try {
            $this->usage->record($scene, $provider->name(), $provider->model(), $status, $usage, $context, $errorCode, $errorMessage);
        } catch (Throwable) {
            // 记账已在内部兜底，这里再兜一层，保证主流程不被观测逻辑影响。
        }
    }

    /** @return array<string,mixed> */
    private function sceneConfig(string $scene): array
    {
        $config = array_merge(self::SCENE_DEFAULTS, (array) config('services.ai.scenes.'.$scene, []));

        // 后台配置中心发布过的每日上限优先于环境变量，实现无需重启的热更新。
        try {
            $resolved = $this->settings->read('ai.scene.'.$scene.'.daily_calls');
            if (($resolved['source'] ?? '') === 'published' && is_numeric($resolved['value'])) {
                $config['daily_calls'] = max(0, (int) $resolved['value']);
            }
        } catch (Throwable) {
            // 配置项缺失或读取失败时沿用环境变量配置。
        }

        return $config;
    }

    /** @return array<string,mixed>|null */
    private static function decodeJson(string $text): ?array
    {
        if (preg_match('/\{.*\}/s', $text, $matches) !== 1) {
            return null;
        }

        $decoded = json_decode($matches[0], true);

        return is_array($decoded) ? $decoded : null;
    }

    private function elapsedMs(float $startedAt): int
    {
        return max(0, (int) round((microtime(true) - $startedAt) * 1000));
    }
}
