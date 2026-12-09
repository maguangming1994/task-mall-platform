<?php

namespace App\Modules\AiLab\Services;

use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Models\AiLabQuota;
use App\Modules\AiLab\Support\AiLabErrorCode;
use Illuminate\Support\Facades\DB;

class AiLabQuotaService
{
    public function __construct(private readonly AiLabUsageLedgerService $ledger) {}

    public function period(): string
    {
        return now()->format('Y-m');
    }

    public function quota(string $scopeType, int $scopeId, string $capability): AiLabQuota
    {
        $period = $this->period();
        $quota = AiLabQuota::query()
            ->where('scope_type', $scopeType)
            ->where('scope_id', $scopeId)
            ->where('capability', $capability)
            ->where('period', $period)
            ->first();

        if ($quota !== null) {
            return $quota;
        }

        $default = (int) config("services.ai_lab.defaults.{$scopeType}.{$capability}", 0);

        return AiLabQuota::query()->create([
            'scope_type' => $scopeType,
            'scope_id' => $scopeId,
            'capability' => $capability,
            'period' => $period,
            'monthly_limit' => max(0, $default),
        ]);
    }

    /** @return array<string, mixed> */
    public function snapshot(string $scopeType, int $scopeId, string $capability): array
    {
        $quota = $this->quota($scopeType, $scopeId, $capability);

        return [
            'period' => $quota->period,
            'limit' => $quota->monthly_limit,
            'bonus' => $quota->bonus_units,
            'used' => $quota->used_units,
            'reserved' => $quota->reserved_units,
            'available' => $quota->availableUnits(),
        ];
    }

    public function reserve(string $scopeType, int $scopeId, string $capability, int $units, string $idempotencyKey): AiLabQuota
    {
        return DB::transaction(function () use ($scopeType, $scopeId, $capability, $units, $idempotencyKey): AiLabQuota {
            $this->quota($scopeType, $scopeId, $capability);
            /** @var AiLabQuota $quota */
            $quota = AiLabQuota::query()
                ->where('scope_type', $scopeType)
                ->where('scope_id', $scopeId)
                ->where('capability', $capability)
                ->where('period', $this->period())
                ->lockForUpdate()
                ->firstOrFail();

            if ($quota->availableUnits() < $units) {
                throw new AiLabException(
                    AiLabErrorCode::QUOTA_EXHAUSTED,
                    '本月 AI 额度已用完，请联系管理员或下月再试。',
                    409,
                );
            }

            $quota->reserved_units += $units;
            $quota->version += 1;
            $quota->save();

            $this->ledger->record(
                $scopeType,
                $scopeId,
                $capability,
                'reserve',
                $units,
                $idempotencyKey,
            );

            return $quota;
        });
    }

    public function consume(string $scopeType, int $scopeId, string $capability, int $units, string $idempotencyKey, ?int $taskId = null, int $costMicros = 0): void
    {
        DB::transaction(function () use ($scopeType, $scopeId, $capability, $units, $idempotencyKey, $taskId, $costMicros): void {
            $quota = AiLabQuota::query()
                ->where('scope_type', $scopeType)
                ->where('scope_id', $scopeId)
                ->where('capability', $capability)
                ->where('period', $this->period())
                ->lockForUpdate()
                ->first();

            if ($quota === null) {
                return;
            }

            $quota->reserved_units = max(0, $quota->reserved_units - $units);
            $quota->used_units += $units;
            $quota->version += 1;
            $quota->save();

            $this->ledger->record(
                $scopeType,
                $scopeId,
                $capability,
                'consume',
                $units,
                $idempotencyKey,
                $taskId,
                $costMicros,
            );
        });
    }

    public function refund(string $scopeType, int $scopeId, string $capability, int $units, string $idempotencyKey, ?int $taskId = null, ?string $reason = null): void
    {
        DB::transaction(function () use ($scopeType, $scopeId, $capability, $units, $idempotencyKey, $taskId, $reason): void {
            $quota = AiLabQuota::query()
                ->where('scope_type', $scopeType)
                ->where('scope_id', $scopeId)
                ->where('capability', $capability)
                ->where('period', $this->period())
                ->lockForUpdate()
                ->first();

            if ($quota === null) {
                return;
            }

            $quota->reserved_units = max(0, $quota->reserved_units - $units);
            $quota->version += 1;
            $quota->save();

            $this->ledger->record(
                $scopeType,
                $scopeId,
                $capability,
                'refund',
                $units,
                $idempotencyKey,
                $taskId,
                0,
                null,
                $reason,
            );
        });
    }
}
