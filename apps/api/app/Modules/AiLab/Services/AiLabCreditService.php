<?php

namespace App\Modules\AiLab\Services;

use App\Models\User;
use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Models\AiLabCreditAccount;
use App\Modules\AiLab\Models\AiLabCreditAllocation;
use App\Modules\AiLab\Models\AiLabCreditLedger;
use App\Modules\AiLab\Models\AiLabCreditOrder;
use App\Modules\AiLab\Support\AiLabErrorCode;
use App\Modules\Assets\Services\AssetLedgerService;
use App\Modules\Store\Models\Store;
use Illuminate\Support\Facades\DB;

class AiLabCreditService
{
    public function __construct(private readonly AssetLedgerService $assets) {}

    public function account(string $scopeType, int $scopeId, bool $create = true): ?AiLabCreditAccount
    {
        $query = AiLabCreditAccount::query()
            ->where('scope_type', $scopeType)
            ->where('scope_id', $scopeId);

        if (! $create) {
            return $query->first();
        }

        $account = $query->first();
        if ($account !== null) {
            return $account;
        }

        return AiLabCreditAccount::query()->firstOrCreate(
            ['scope_type' => $scopeType, 'scope_id' => $scopeId],
            ['balance' => 0, 'reserved_units' => 0, 'version' => 1],
        );
    }

    /** @return array<string, int|string> */
    public function snapshot(string $scopeType, int $scopeId): array
    {
        $account = $this->account($scopeType, $scopeId, false);

        return [
            'scope_type' => $scopeType,
            'scope_id' => $scopeId,
            'balance' => $account?->balance ?? 0,
            'reserved' => $account?->reserved_units ?? 0,
            'available' => $account?->availableUnits() ?? 0,
        ];
    }

    public function reserve(string $scopeType, int $scopeId, int $units, string $idempotencyKey): void
    {
        if ($units <= 0) {
            return;
        }

        DB::transaction(function () use ($scopeType, $scopeId, $units, $idempotencyKey): void {
            if ($this->ledgerExists($idempotencyKey)) {
                return;
            }

            $account = $this->lockedAccount($scopeType, $scopeId);
            if ($account->availableUnits() < $units) {
                throw new AiLabException(
                    AiLabErrorCode::CREDITS_EXHAUSTED,
                    '创作点不足，请联系上级代理分配或购买套餐。',
                    402,
                );
            }

            $account->reserved_units += $units;
            $account->version += 1;
            $account->save();

            $this->record($account, 'reserve', 0, $idempotencyKey, null, null, null, null, null, "预占 {$units} 点");
        });
    }

    public function consume(
        string $scopeType,
        int $scopeId,
        int $units,
        string $idempotencyKey,
        ?int $taskId = null,
        ?int $costMicros = null,
    ): void {
        if ($units <= 0) {
            return;
        }

        DB::transaction(function () use ($scopeType, $scopeId, $units, $idempotencyKey, $taskId, $costMicros): void {
            if ($this->ledgerExists($idempotencyKey)) {
                return;
            }

            $account = $this->lockedAccount($scopeType, $scopeId);
            if ($account->balance < $units) {
                throw new AiLabException(
                    AiLabErrorCode::CREDITS_EXHAUSTED,
                    '创作点不足，请联系上级代理分配或购买套餐。',
                    402,
                );
            }

            $account->reserved_units = max(0, $account->reserved_units - $units);
            $account->balance -= $units;
            $account->total_consumed += $units;
            $account->version += 1;
            $account->save();

            $this->record(
                $account,
                'consume',
                -$units,
                $idempotencyKey,
                $taskId,
                null,
                null,
                null,
                null,
                $costMicros !== null ? "生成消耗，成本 {$costMicros} 微元" : '生成消耗',
            );
        });
    }

    public function refund(string $scopeType, int $scopeId, int $units, string $idempotencyKey, ?int $taskId = null, ?string $reason = null): void
    {
        if ($units <= 0) {
            return;
        }

        DB::transaction(function () use ($scopeType, $scopeId, $units, $idempotencyKey, $taskId, $reason): void {
            if ($this->ledgerExists($idempotencyKey)) {
                return;
            }

            $account = $this->lockedAccount($scopeType, $scopeId);
            $account->reserved_units = max(0, $account->reserved_units - $units);
            $account->version += 1;
            $account->save();

            $this->record($account, 'refund', 0, $idempotencyKey, $taskId, null, null, null, null, $reason ?? "退回预占 {$units} 点");
        });
    }

    public function allocate(
        int $fromAdminId,
        int $toStoreId,
        int $units,
        ?int $operatorAdminId = null,
        ?string $idempotencyKey = null,
        ?string $remark = null,
    ): AiLabCreditAllocation {
        if ($units <= 0) {
            throw new AiLabException(AiLabErrorCode::CREDIT_ALLOCATION_INVALID, '分配点数必须大于 0。', 422);
        }

        $store = Store::query()->withoutGlobalScope('campus_context')->whereKey($toStoreId)->first();
        if ($store === null || $store->status !== Store::STATUS_ACTIVE) {
            throw new AiLabException(AiLabErrorCode::CREDIT_ALLOCATION_INVALID, '目标门店不存在或未启用。', 422);
        }

        $keyHash = $idempotencyKey !== null && $idempotencyKey !== ''
            ? hash('sha256', $idempotencyKey)
            : null;

        return DB::transaction(function () use ($fromAdminId, $toStoreId, $units, $operatorAdminId, $keyHash, $remark): AiLabCreditAllocation {
            if ($keyHash !== null) {
                $existing = AiLabCreditAllocation::query()
                    ->where('from_admin_id', $fromAdminId)
                    ->where('idempotency_key_hash', $keyHash)
                    ->first();
                if ($existing !== null) {
                    return $existing;
                }
            }

            $agent = $this->lockedAccount('agent', $fromAdminId);
            $storeAccount = $this->lockedAccount('store', $toStoreId);

            if ($agent->availableUnits() < $units) {
                throw new AiLabException(
                    AiLabErrorCode::CREDIT_ALLOCATION_INVALID,
                    '可分配创作点不足。',
                    422,
                );
            }

            $agent->balance -= $units;
            $agent->total_allocated_out += $units;
            $agent->version += 1;
            $agent->save();

            $storeAccount->balance += $units;
            $storeAccount->total_allocated_in += $units;
            $storeAccount->version += 1;
            $storeAccount->save();

            $allocation = AiLabCreditAllocation::query()->create([
                'from_admin_id' => $fromAdminId,
                'to_store_id' => $toStoreId,
                'units' => $units,
                'status' => 'completed',
                'remark' => $remark,
                'operator_admin_id' => $operatorAdminId,
                'idempotency_key_hash' => $keyHash,
            ]);

            $this->record(
                $agent,
                'allocate_out',
                -$units,
                'allocation:'.$allocation->public_id.':out',
                null,
                null,
                $allocation->id,
                'store',
                $toStoreId,
                $remark ?? '分配给门店',
            );
            $this->record(
                $storeAccount,
                'allocate_in',
                $units,
                'allocation:'.$allocation->public_id.':in',
                null,
                null,
                $allocation->id,
                'agent',
                $fromAdminId,
                $remark ?? '代理分配',
            );

            return $allocation;
        });
    }

    public function creditPurchase(AiLabCreditOrder $order, int $operatorAdminId): AiLabCreditOrder
    {
        return DB::transaction(function () use ($order, $operatorAdminId): AiLabCreditOrder {
            /** @var AiLabCreditOrder $locked */
            $locked = AiLabCreditOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === AiLabCreditOrder::STATUS_CREDITED) {
                return $locked;
            }
            if (! in_array($locked->status, [AiLabCreditOrder::STATUS_PENDING, AiLabCreditOrder::STATUS_PAID], true)) {
                throw new AiLabException(AiLabErrorCode::CREDIT_ORDER_STATE_INVALID, '当前订单状态不可确认收款。', 409);
            }

            $account = $this->lockedAccount(
                $locked->buyer_scope_type ?: 'agent',
                (int) ($locked->buyer_scope_id ?: $locked->buyer_admin_id),
            );
            $account->balance += $locked->total_credits;
            $account->total_purchased += $locked->total_credits;
            $account->version += 1;
            $account->save();

            $locked->status = AiLabCreditOrder::STATUS_CREDITED;
            $locked->paid_at ??= now();
            $locked->credited_at = now();
            $locked->operator_admin_id = $operatorAdminId;
            $locked->save();

            $this->record(
                $account,
                'purchase',
                $locked->total_credits,
                'order:'.$locked->public_id.':credit',
                null,
                $locked->id,
                null,
                null,
                null,
                '购买套餐：'.$locked->package_name,
                $operatorAdminId,
            );

            return $locked;
        });
    }

    public function refundOrder(AiLabCreditOrder $order, int $operatorAdminId, string $reason): AiLabCreditOrder
    {
        return DB::transaction(function () use ($order, $operatorAdminId, $reason): AiLabCreditOrder {
            /** @var AiLabCreditOrder $locked */
            $locked = AiLabCreditOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== AiLabCreditOrder::STATUS_CREDITED) {
                throw new AiLabException(AiLabErrorCode::CREDIT_ORDER_STATE_INVALID, '只有已入账订单可退款。', 409);
            }

            $account = $this->lockedAccount(
                $locked->buyer_scope_type ?: 'agent',
                (int) ($locked->buyer_scope_id ?: $locked->buyer_admin_id),
            );
            if ($account->balance < $locked->total_credits || $account->balance - $locked->total_credits < $account->reserved_units) {
                throw new AiLabException(AiLabErrorCode::CREDIT_ORDER_STATE_INVALID, '当前账户可用余额不足，无法原路退回该订单。', 409);
            }

            $account->balance -= $locked->total_credits;
            $account->version += 1;
            $account->save();

            // 钱包购买的订单退款时把现金原路退回，避免出现“积分收回但钱不退”。
            if ($locked->payment_method === 'wallet' && (int) $locked->price_cents > 0) {
                $buyer = User::query()->find((int) $locked->buyer_scope_id);
                if ($buyer !== null) {
                    $this->assets->changeWallet(
                        $buyer,
                        (int) $locked->price_cents,
                        'AI 创作点退款：'.$locked->package_name,
                        'ai_lab_credit_order:'.$locked->public_id.':refund',
                    );
                }
            }

            $locked->status = AiLabCreditOrder::STATUS_REFUNDED;
            $locked->operator_admin_id = $operatorAdminId;
            $locked->save();

            $this->record(
                $account,
                'refund_order',
                -$locked->total_credits,
                'order:'.$locked->public_id.':refund',
                null,
                $locked->id,
                null,
                null,
                null,
                $reason,
                $operatorAdminId,
            );

            return $locked;
        });
    }

    public function adjust(AiLabCreditAccount $account, int $units, int $operatorAdminId, string $reason): AiLabCreditAccount
    {
        if ($units === 0) {
            throw new AiLabException(AiLabErrorCode::CREDIT_ALLOCATION_INVALID, '调整点数不能为 0。', 422);
        }

        return DB::transaction(function () use ($account, $units, $operatorAdminId, $reason): AiLabCreditAccount {
            /** @var AiLabCreditAccount $locked */
            $locked = AiLabCreditAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
            if ($locked->balance + $units < 0 || $locked->balance + $units < $locked->reserved_units) {
                throw new AiLabException(AiLabErrorCode::CREDIT_ALLOCATION_INVALID, '调整后余额不能低于已预占点数。', 422);
            }

            $locked->balance += $units;
            $locked->version += 1;
            $locked->save();

            $this->record(
                $locked,
                'adjust',
                $units,
                'adjust:'.$locked->public_id.':'.now()->format('YmdHisv'),
                null,
                null,
                null,
                null,
                null,
                $reason,
                $operatorAdminId,
            );

            return $locked;
        });
    }

    private function lockedAccount(string $scopeType, int $scopeId): AiLabCreditAccount
    {
        $this->account($scopeType, $scopeId);

        /** @var AiLabCreditAccount $account */
        $account = AiLabCreditAccount::query()
            ->where('scope_type', $scopeType)
            ->where('scope_id', $scopeId)
            ->lockForUpdate()
            ->firstOrFail();

        return $account;
    }

    private function ledgerExists(string $idempotencyKey): bool
    {
        return AiLabCreditLedger::query()->where('idempotency_key', $idempotencyKey)->exists();
    }

    private function record(
        AiLabCreditAccount $account,
        string $type,
        int $units,
        string $idempotencyKey,
        ?int $taskId = null,
        ?int $orderId = null,
        ?int $allocationId = null,
        ?string $counterpartyScopeType = null,
        ?int $counterpartyScopeId = null,
        ?string $reason = null,
        ?int $operatorAdminId = null,
    ): void {
        AiLabCreditLedger::query()->create([
            'account_id' => $account->id,
            'scope_type' => $account->scope_type,
            'scope_id' => $account->scope_id,
            'type' => $type,
            'units' => $units,
            'balance_after' => $account->balance,
            'task_id' => $taskId,
            'order_id' => $orderId,
            'allocation_id' => $allocationId,
            'counterparty_scope_type' => $counterpartyScopeType,
            'counterparty_scope_id' => $counterpartyScopeId,
            'operator_admin_id' => $operatorAdminId,
            'idempotency_key' => $idempotencyKey,
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }
}
