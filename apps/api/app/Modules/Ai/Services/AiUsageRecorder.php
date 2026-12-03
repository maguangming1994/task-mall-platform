<?php

namespace App\Modules\Ai\Services;

use App\Modules\Ai\Exceptions\AiQuotaExceededException;
use App\Modules\Ai\Models\AiCallLog;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/** AI 调用记账与配额：所有调用都落 ai_call_logs，同一逻辑调用的多次 provider 尝试共用 call_id。 */
class AiUsageRecorder
{
    /**
     * 配额预留：Cache::lock 只包裹「计数 + 插入 reserved 行」的短临界区，不锁住实际 AI 请求。
     *
     * @param  array<string,mixed>  $sceneConfig
     * @param  array<string,mixed>  $context
     *
     * @throws AiQuotaExceededException
     */
    public function reserve(
        string $scene,
        array $sceneConfig,
        string $callId,
        array $context,
        string $provider,
        string $model,
    ): AiCallLog {
        $daily = (int) ($sceneConfig['daily_calls'] ?? 0);
        $attributes = $this->attributes($scene, $provider, $model, 'reserved', [], $context, null, null);
        $attributes['call_id'] = $callId;

        if ($daily <= 0) {
            return AiCallLog::query()->create($attributes);
        }

        $lock = Cache::lock('ai-quota:'.$scene, 10);

        try {
            return $lock->block(5, function () use ($scene, $daily, $attributes): AiCallLog {
                // 只统计当日仍占用额度的逻辑调用：reserved（进行中）与 success（已完成）。
                $used = AiCallLog::query()
                    ->where('scene', $scene)
                    ->where('created_at', '>=', now()->startOfDay())
                    ->whereIn('status', ['reserved', 'success'])
                    ->distinct()
                    ->count('call_id');

                if ($used >= $daily) {
                    throw new AiQuotaExceededException('AI 调用已超出当日配额（'.$scene.'），请稍后重试。');
                }

                return AiCallLog::query()->create($attributes);
            });
        } catch (LockTimeoutException) {
            throw new AiQuotaExceededException('AI 调用排队超时，请稍后重试。');
        }
    }

    /** 首选 provider 成功：直接把 reserved 行落定为 success（计入配额）。 */
    public function markSuccess(AiCallLog $log, string $provider, string $model, array $usage): void
    {
        $this->settle($log, 'success', $provider, $model, $usage, null, null);
    }

    /** reserved 行落定为 failed（不计配额），用于首个 provider 失败或全部失败。 */
    public function markFailed(
        AiCallLog $log,
        ?string $errorCode,
        ?string $errorMessage,
        array $usage = [],
    ): void {
        $this->settle($log, 'failed', $log->provider, $log->model, $usage, $errorCode, $errorMessage);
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
        try {
            return AiCallLog::query()->create(
                $this->attributes($scene, $provider, $model, $status, $usage, $context, $errorCode, $errorMessage)
            );
        } catch (Throwable $exception) {
            // 记账失败不允许影响业务调用。
            Log::warning('AI 调用日志写入失败', ['scene' => $scene, 'reason' => $exception->getMessage()]);

            return null;
        }
    }

    /**
     * @param  array{prompt_tokens?:int,completion_tokens?:int,latency_ms?:int}  $usage
     */
    private function settle(
        AiCallLog $log,
        string $status,
        string $provider,
        string $model,
        array $usage,
        ?string $errorCode,
        ?string $errorMessage,
    ): void {
        $promptTokens = max(0, (int) ($usage['prompt_tokens'] ?? 0));
        $completionTokens = max(0, (int) ($usage['completion_tokens'] ?? 0));

        try {
            $log->forceFill([
                'provider' => mb_substr($provider, 0, 20),
                'model' => mb_substr($model, 0, 80),
                'status' => $status,
                'error_code' => $errorCode === null ? null : mb_substr($errorCode, 0, 40),
                'error_message' => $errorMessage === null ? null : mb_substr($errorMessage, 0, 500),
                'prompt_tokens' => $promptTokens,
                'completion_tokens' => $completionTokens,
                'cost_micros' => $this->costMicros($promptTokens, $completionTokens),
                'latency_ms' => max(0, (int) ($usage['latency_ms'] ?? 0)),
            ])->save();
        } catch (Throwable $exception) {
            Log::warning('AI 调用日志落定失败', ['scene' => $log->scene, 'reason' => $exception->getMessage()]);
        }
    }

    /**
     * @param  array{prompt_tokens?:int,completion_tokens?:int,latency_ms?:int}  $usage
     * @param  array<string,mixed>  $context
     * @return array<string,mixed>
     */
    private function attributes(
        string $scene,
        string $provider,
        string $model,
        string $status,
        array $usage,
        array $context,
        ?string $errorCode,
        ?string $errorMessage,
    ): array {
        $promptTokens = max(0, (int) ($usage['prompt_tokens'] ?? 0));
        $completionTokens = max(0, (int) ($usage['completion_tokens'] ?? 0));

        return [
            'call_id' => $context['call_id'] ?? null,
            'scene' => $scene,
            'provider' => mb_substr($provider, 0, 20),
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
            'cost_micros' => $this->costMicros($promptTokens, $completionTokens),
            'latency_ms' => max(0, (int) ($usage['latency_ms'] ?? 0)),
            'input_hash' => $context['input_hash'] ?? null,
            'created_at' => now(),
        ];
    }

    private function costMicros(int $promptTokens, int $completionTokens): int
    {
        return (int) round(
            ($promptTokens * (int) config('services.ai.pricing.input_micros_per_1k', 0)
                + $completionTokens * (int) config('services.ai.pricing.output_micros_per_1k', 0)) / 1000
        );
    }
}
