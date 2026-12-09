<?php

namespace App\Modules\AiLab\Services;

use App\Modules\AiLab\Models\AiLabUsageLedger;
use Illuminate\Database\QueryException;

class AiLabUsageLedgerService
{
    /** @param array<string, mixed> $attributes */
    public function record(
        string $scopeType,
        int $scopeId,
        string $capability,
        string $type,
        int $units,
        string $idempotencyKey,
        ?int $taskId = null,
        int $costMicros = 0,
        ?int $operatorAdminId = null,
        ?string $reason = null,
    ): AiLabUsageLedger {
        $existing = AiLabUsageLedger::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing !== null) {
            return $existing;
        }

        try {
            return AiLabUsageLedger::query()->create([
                'scope_type' => $scopeType,
                'scope_id' => $scopeId,
                'capability' => $capability,
                'task_id' => $taskId,
                'type' => $type,
                'units' => $units,
                'cost_micros' => max(0, $costMicros),
                'idempotency_key' => $idempotencyKey,
                'operator_admin_id' => $operatorAdminId,
                'reason' => $reason,
                'created_at' => now(),
            ]);
        } catch (QueryException) {
            // 并发下唯一键冲突视为已记账，直接返回已有流水。
            return AiLabUsageLedger::query()->where('idempotency_key', $idempotencyKey)->firstOrFail();
        }
    }
}
