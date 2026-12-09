<?php

namespace App\Modules\AiLab\Services\Providers;

use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Support\AiLabErrorCode;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

class DashScopeVideoProvider implements VideoProviderContract
{
    public function name(): string
    {
        return 'dashscope';
    }

    public function model(): string
    {
        return (string) $this->config('model');
    }

    public function configured(): bool
    {
        foreach (['base_url', 'api_key', 'model'] as $key) {
            if (trim((string) $this->config($key)) === '') {
                return false;
            }
        }

        return true;
    }

    public function submit(array $payload): array
    {
        $body = $this->request('post', (string) $this->config('submit_path'), $payload);
        $taskId = $body['output']['task_id'] ?? $body['task_id'] ?? null;
        $url = $body['output']['video_url'] ?? null;

        if ($taskId === null && $url === null) {
            throw new AiLabException(AiLabErrorCode::PROVIDER_FAILED, '视频服务未返回任务号或结果。', 502, ['raw' => $body]);
        }

        return [
            'provider_task_id' => $taskId,
            'status' => $url !== null ? 'succeeded' : 'pending',
            'url' => $url,
            'raw' => $body,
        ];
    }

    public function fetch(string $providerTaskId): array
    {
        $body = $this->request('get', str_replace('{taskId}', $providerTaskId, (string) $this->config('task_path')));
        $status = $this->normalizeStatus($body);
        $url = $body['output']['video_url'] ?? $body['output']['results'][0]['url'] ?? null;

        return [
            'status' => $url !== null && $status === 'unknown' ? 'succeeded' : $status,
            'progress' => $this->progress($status),
            'url' => $url,
            'error_code' => $body['output']['code'] ?? $body['code'] ?? null,
            'error_message' => $body['output']['message'] ?? $body['message'] ?? null,
            'usage' => is_array($body['usage'] ?? null) ? $body['usage'] : [],
            'raw' => $body,
        ];
    }

    public function cancel(string $providerTaskId): bool
    {
        // 万相暂未提供稳定的取消接口，取消以本地状态为准，这里保持 best-effort。
        return true;
    }

    /** @return array<string, mixed> */
    private function request(string $method, string $path, array $payload = []): array
    {
        $headers = [
            'Authorization' => 'Bearer '.$this->config('api_key'),
            'X-DashScope-Async' => 'enable',
        ];

        try {
            $client = Http::withHeaders($headers)
                ->timeout((int) $this->config('timeout_seconds', 30))
                ->acceptJson();
            $response = $method === 'post'
                ? $client->post(rtrim((string) $this->config('base_url'), '/').$path, $payload)
                : $client->get(rtrim((string) $this->config('base_url'), '/').$path);
        } catch (ConnectionException $exception) {
            throw new AiLabException(AiLabErrorCode::PROVIDER_FAILED, '视频服务连接失败，请稍后重试。', 502, null, $exception);
        } catch (Throwable $exception) {
            throw new AiLabException(AiLabErrorCode::PROVIDER_FAILED, '视频服务请求失败，请稍后重试。', 502, null, $exception);
        }

        $body = $response->json();
        if (! is_array($body)) {
            $body = ['raw' => mb_substr($response->body(), 0, 1000)];
        }

        if (! $response->successful()) {
            throw new AiLabException(
                AiLabErrorCode::PROVIDER_FAILED,
                (string) ($body['message'] ?? '视频服务返回错误。'),
                502,
                ['http_status' => $response->status(), 'code' => $body['code'] ?? null],
            );
        }

        return $body;
    }

    /** @param array<string, mixed> $body */
    private function normalizeStatus(array $body): string
    {
        $status = strtoupper((string) ($body['output']['task_status'] ?? $body['task_status'] ?? ''));

        return match ($status) {
            'PENDING' => 'pending',
            'RUNNING' => 'running',
            'SUCCEEDED' => 'succeeded',
            'FAILED' => 'failed',
            'CANCELED' => 'canceled',
            default => 'unknown',
        };
    }

    private function progress(string $status): int
    {
        return match ($status) {
            'pending' => 10,
            'running' => 45,
            'succeeded' => 80,
            default => 0,
        };
    }

    private function config(string $key, mixed $default = null): mixed
    {
        return config("services.ai_lab.providers.video.{$key}", $default);
    }
}
