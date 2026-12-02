<?php

namespace App\Modules\Ai\Services;

use App\Modules\Ai\Exceptions\AiQuotaExceededException;
use App\Modules\Ai\Models\AiCallLog;
use Illuminate\Support\Facades\Log;
use Throwable;

/** AI 调用记账与配额：所有调用都落 ai_call_logs，配额按场景当日累计。 */
class AiUsageRecorder
{
    /**
     * @param  array<string,mixed>  $sceneConfig
     *
     * @throws AiQuotaExceededException
     */
    public function assertWithinQuota(string $scene, array $sceneConfig): void
    {
        $daily = (int) ($sceneConfig['daily_calls'] ?? 0);
        if ($daily <= 0) {
            return;
        }

        $used = AiCallLog::query()
            ->where('scene', $scene)
            ->where('created_at', '>=', now()->startOfDay())
            ->count();

        if ($used >= $daily) {
            throw new AiQuotaExceededException('AI 调用已超出当日配额（'.$scene.'），请稍后重试。');
        }
    }

    /**
     * @param  array{prompt_tokens?:int,completion_tokens?:int,latency_ms?:int}  $usage
     * @param  array<string,mixed>  $context
     */
    public function record(
        string $scene,
        string $provider,
        string $model,
        string $status,
        array $usage,
        array $context = [],
        ?string $errorCode = null,
        ?string $errorMessage = null,
    ): ?AiCallLog {
        $promptTokens = max(0, (int) ($usage['prompt_tokens'] ?? 0));
        $completionTokens = max(0, (int) ($usage['completion_tokens'] ?? 0));
        $costMicros = (int) round(
            ($promptTokens * (int) config('services.ai.pricing.input_micros_per_1k', 0)
                + $completionTokens * (int) config('services.ai.pricing.output_micros_per_1k', 0)) / 1000
        );

        try {
            return AiCallLog::query()->create([
                'scene' => $scene,
                'provider' => $provider,
                'model' => mb_substr($model, 0, 80),
                'prompt_version' => isset($context['prompt_version']) ? mb_substr((string) $context['prompt_version'], 0, 40) : null,
                'status' => $status,
                'error_code' => $errorCode === null ? null : mb_substr($errorCode, 0, 40),
                'error_message' => $errorMessage === null ? null : mb_substr($errorMessage, 0, 500),
                'user_id' => $context['user_id'] ?? null,
                'admin_user_id' => $context['admin_user_id'] ?? null,
                'subject_type' => isset($context['subject_type']) ? mb_substr((string) $context['subject_type'], 0, 60) : null,
                'subject_id' => isset($context['subject_id']) ? mb_substr((string) $context['subject_id'], 0, 60) : null,
                'prompt_tokens' => $promptTokens,
                'completion_tokens' => $completionTokens,
                'cost_micros' => $costMicros,
                'latency_ms' => max(0, (int) ($usage['latency_ms'] ?? 0)),
                'input_hash' => $context['input_hash'] ?? null,
                'created_at' => now(),
            ]);
        } catch (Throwable $exception) {
            // 记账失败不允许影响业务调用。
            Log::warning('AI 调用日志写入失败', ['scene' => $scene, 'reason' => $exception->getMessage()]);

            return null;
        }
    }
}
