<?php

namespace App\Modules\Ai\Services\Providers;

use App\Modules\Ai\Exceptions\AiCallFailedException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * OpenAI 兼容协议的通用适配器：覆盖阿里云百炼、DeepSeek、火山方舟、智谱等。
 * 换厂商只需改 base_url 与 model，不需要新增适配器类。
 */
class OpenAiCompatibleProvider implements ProviderContract
{
    public function __construct(
        private readonly string $name,
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly string $model,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function model(): string
    {
        return $this->model;
    }

    public function chat(array $messages, array $options): array
    {
        $timeout = max(1, (int) ($options['timeout'] ?? 30));

        try {
            $response = Http::withToken($this->apiKey)
                ->acceptJson()
                ->connectTimeout(min(5, $timeout))
                ->timeout($timeout)
                ->post(rtrim($this->baseUrl, '/').'/chat/completions', array_filter([
                    'model' => $this->model,
                    'messages' => $messages,
                    'temperature' => $options['temperature'] ?? null,
                    'max_tokens' => $options['max_tokens'] ?? null,
                ], static fn (mixed $value): bool => $value !== null));
        } catch (Throwable $exception) {
            throw new AiCallFailedException('AI 请求失败：'.mb_substr($exception->getMessage(), 0, 300), 'network');
        }

        if (! $response->successful()) {
            // 带上厂商返回的错误摘要（如 model_not_found / 图片格式不支持），否则线上只能看到 HTTP 状态码。
            $detail = (string) ($response->json('error.message') ?? '');
            throw new AiCallFailedException(
                'AI 返回异常：HTTP '.$response->status().($detail !== '' ? '，'.mb_substr($detail, 0, 200) : ''),
                'http_'.$response->status()
            );
        }

        $payload = $response->json();
        $content = trim((string) data_get($payload, 'choices.0.message.content', ''));
        if ($content === '') {
            throw new AiCallFailedException('AI 返回内容为空，请重试。', 'empty_content');
        }

        return [
            'content' => $content,
            'prompt_tokens' => (int) data_get($payload, 'usage.prompt_tokens', 0),
            'completion_tokens' => (int) data_get($payload, 'usage.completion_tokens', 0),
        ];
    }
}
