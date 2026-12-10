<?php

namespace App\Modules\AiLab\Services;

use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Models\AiLabTask;
use App\Modules\AiLab\Support\AiLabCapability;
use App\Modules\AiLab\Support\AiLabErrorCode;

class AiLabBillingService
{
    public function __construct(
        private readonly AiLabQuotaService $quotas,
        private readonly AiLabCreditService $credits,
    ) {}

    /** @param array<string, mixed> $input */
    public function unitsFor(string $capability, array $input = []): int
    {
        $prices = config('services.ai_lab.credits.prices', []);

        if ($capability === AiLabCapability::COPY) {
            return max(1, (int) ($prices['copy'] ?? 1));
        }
        if ($capability === AiLabCapability::IMAGE) {
            return max(1, (int) ($prices['image'] ?? 10));
        }

        $base = max(1, (int) ($prices['video_base_5s'] ?? 100));
        $resolution = (string) ($input['resolution'] ?? '480P');
        $multipliers = config('services.ai_lab.credits.resolution_multiplier', []);
        $multiplier = (float) ($multipliers[$resolution] ?? 1.0);
        $duration = max(1, (int) ($input['duration'] ?? 5));

        return max(1, (int) ceil($base * $multiplier * $duration / 5));
    }

    /**
     * 免费额度优先；额度用完后，门店才使用创作点。
     *
     * @param  array<string, mixed>  $input
     * @return array{mode: string, quota_units: int, credit_units: int, price_units: int}
     */
    public function resolve(string $scopeType, int $scopeId, string $capability, array $input): array
    {
        $quota = $this->quotas->snapshot($scopeType, $scopeId, $capability);
        if ($quota['available'] >= 1) {
            return [
                'mode' => 'free_quota',
                'quota_units' => 1,
                'credit_units' => 0,
                'price_units' => 1,
            ];
        }

        $units = $this->unitsFor($capability, $input);
        if (! in_array($scopeType, ['store', 'user'], true)) {
            throw new AiLabException(
                AiLabErrorCode::QUOTA_EXHAUSTED,
                '本月 AI 额度已用完，请下月再试。',
                409,
            );
        }

        $credits = $this->credits->snapshot($scopeType, $scopeId);
        if ((int) $credits['available'] < $units) {
            throw new AiLabException(
                AiLabErrorCode::CREDITS_EXHAUSTED,
                '创作点不足，请联系上级代理分配或购买套餐。',
                402,
            );
        }

        return [
            'mode' => 'credit',
            'quota_units' => 0,
            'credit_units' => $units,
            'price_units' => $units,
        ];
    }

    public function reserve(string $scopeType, int $scopeId, string $capability, string $mode, int $quotaUnits, int $creditUnits, string $taskPublicId): void
    {
        if ($mode === 'free_quota' && $quotaUnits > 0) {
            $this->quotas->reserve($scopeType, $scopeId, $capability, $quotaUnits, 'task:'.$taskPublicId.':reserve');
        }
        if ($mode === 'credit' && $creditUnits > 0) {
            $this->credits->reserve($scopeType, $scopeId, $creditUnits, 'task:'.$taskPublicId.':credit:reserve');
        }
    }

    public function consumeTask(AiLabTask $task, int $costMicros = 0): void
    {
        if ($task->billing_mode === 'free_quota' && $task->quota_units > 0) {
            $this->quotas->consume(
                $task->scope_type,
                $task->scope_id,
                $task->capability,
                $task->quota_units,
                'task:'.$task->public_id.':consume',
                $task->id,
                $costMicros,
            );
        }
        if ($task->billing_mode === 'credit' && $task->credit_units > 0) {
            $this->credits->consume(
                $task->scope_type,
                $task->scope_id,
                $task->credit_units,
                'task:'.$task->public_id.':credit:consume',
                $task->id,
                $costMicros,
            );
        }
    }

    public function refundTask(AiLabTask $task, string $reason): void
    {
        if ($task->billing_mode === 'free_quota' && $task->quota_units > 0) {
            $this->quotas->refund(
                $task->scope_type,
                $task->scope_id,
                $task->capability,
                $task->quota_units,
                'task:'.$task->public_id.':refund',
                $task->id,
                $reason,
            );
        }
        if ($task->billing_mode === 'credit' && $task->credit_units > 0) {
            $this->credits->refund(
                $task->scope_type,
                $task->scope_id,
                $task->credit_units,
                'task:'.$task->public_id.':credit:refund',
                $task->id,
                $reason,
            );
        }
    }
}
