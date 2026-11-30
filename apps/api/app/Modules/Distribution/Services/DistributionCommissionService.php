<?php

namespace App\Modules\Distribution\Services;

use App\Models\User;
use App\Modules\Account\Models\UserAssetAccount;
use App\Modules\Assets\Services\AssetLedgerService;
use App\Modules\Distribution\Models\DistributionCommission;
use App\Modules\Distribution\Models\DistributionCommissionReversal;
use App\Modules\Order\Models\Order;
use App\Modules\Refund\Models\Refund;
use App\Modules\Saobei\Models\PaymentSplitItem;
use Illuminate\Support\Facades\DB;

class DistributionCommissionService
{
    public function __construct(
        private readonly AssetLedgerService $assets,
        private readonly DistributionDistributorService $distributors,
        private readonly DistributionLevelService $levels,
    ) {}

    public function settle(Order $order): void
    {
        $order->loadMissing('items');
        foreach ($order->items as $item) {
            $snapshot = $item->distribution_snapshot;
            if (! is_array($snapshot)) {
                continue;
            }
            $basis = max(0, (int) $item->paid_cash_amount - (int) $item->refunded_cash_amount);
            if ($basis <= 0) {
                continue;
            }
            foreach ([1, 2] as $level) {
                $beneficiaryId = (int) ($snapshot["l{$level}_user_id"] ?? 0);
                // 兼容手写/历史快照：优先取生效比例，缺失时回退商品原始比例
                $baseBps = (int) ($snapshot["l{$level}_bps"] ?? 0);
                $rateBps = (int) ($snapshot["l{$level}_rate_bps"] ?? $baseBps);
                $coefficientMilli = (int) ($snapshot["l{$level}_coefficient_milli"] ?? 1000);
                $levelCode = $snapshot["l{$level}_level_code"] ?? null;
                $amount = $beneficiaryId > 0 && $rateBps > 0 ? intdiv($basis * $rateBps, 10000) : 0;
                if ($amount <= 0) {
                    continue;
                }
                // 分销员被停用/过期后不再产生新佣金
                if (! $this->distributors->payable($beneficiaryId)) {
                    continue;
                }
                $commission = DistributionCommission::query()->firstOrCreate(
                    ['order_item_id' => $item->id, 'level' => $level],
                    [
                        'order_id' => $order->id,
                        'attribution_id' => (int) ($snapshot['attribution_id'] ?? 0) ?: null,
                        'beneficiary_user_id' => $beneficiaryId,
                        'rate_bps' => $rateBps,
                        'base_rate_bps' => $baseBps,
                        'coefficient_milli' => $coefficientMilli,
                        'beneficiary_level_code' => $levelCode,
                        'basis_cash_amount' => $basis,
                        'commission_amount' => $amount,
                        'status' => 'settled',
                        'settled_at' => now(),
                    ],
                );
                if (! $commission->wasRecentlyCreated) {
                    continue;
                }
                // 已通过扫呗 CBK 分账直接发放的佣金不再重复入钱包。
                if (PaymentSplitItem::query()
                    ->where('business_item_id', $item->id)
                    ->whereIn('status', [PaymentSplitItem::STATUS_FROZEN, PaymentSplitItem::STATUS_SETTLED])
                    ->where('wallet_fallback', false)
                    ->exists()) {
                    $commission->update(['status' => 'settled_by_cbk', 'wallet_credited_amount' => 0]);

                    continue;
                }

                $beneficiary = User::query()->withoutGlobalScopes()->findOrFail($beneficiaryId);
                $offset = $this->offsetOutstandingDebts($beneficiary, $amount);
                $credit = $amount - $offset;
                if ($credit > 0) {
                    $this->assets->changeWallet($beneficiary, $credit, '商品分销佣金到账。', 'distribution-commission:'.$commission->public_id, null, 'distribution_commission');
                }
                $commission->update(['debt_offset_amount' => $offset, 'wallet_credited_amount' => $credit]);
                $this->levels->accumulate($beneficiary, $amount);
            }
        }
    }

    public function reverse(Refund $refund): void
    {
        $refundItems = DB::table('refund_items')->where('refund_id', $refund->id)->get();
        foreach ($refundItems as $refundItem) {
            $commissions = DistributionCommission::query()->where('order_item_id', $refundItem->order_item_id)->orderBy('level')->lockForUpdate()->get();
            foreach ($commissions as $commission) {
                if (DistributionCommissionReversal::query()->where('commission_id', $commission->id)->where('refund_item_id', $refundItem->id)->exists()) {
                    continue;
                }
                $basis = (int) $commission->basis_cash_amount;
                if ($basis <= 0) {
                    continue;
                }
                $reversedBasis = min($basis, (int) $commission->reversed_basis_amount + (int) $refundItem->refund_cash_amount);
                $targetReversal = min((int) $commission->commission_amount, intdiv((int) $commission->commission_amount * $reversedBasis, $basis));
                $currentReversal = max(0, $targetReversal - (int) $commission->reversal_amount);
                $beneficiary = User::query()->withoutGlobalScopes()->findOrFail($commission->beneficiary_user_id);
                $available = (int) (UserAssetAccount::query()->where('user_id', $beneficiary->id)->lockForUpdate()->value('wallet_available_cents') ?? 0);
                $recovered = min($currentReversal, max(0, $available));
                if ($recovered > 0) {
                    $this->assets->changeWallet($beneficiary, -$recovered, '订单退款冲回商品分销佣金。', 'distribution-reversal:'.$commission->public_id.':'.$refundItem->id, null, 'distribution_reversal');
                }
                DistributionCommissionReversal::query()->create([
                    'commission_id' => $commission->id,
                    'refund_id' => $refund->id,
                    'refund_item_id' => $refundItem->id,
                    'refund_cash_amount' => (int) $refundItem->refund_cash_amount,
                    'reversal_amount' => $currentReversal,
                    'recovered_amount' => $recovered,
                ]);
                $totalRecovered = (int) $commission->recovered_amount + $recovered;
                $commission->update([
                    'reversed_basis_amount' => $reversedBasis,
                    'reversal_amount' => $targetReversal,
                    'recovered_amount' => $totalRecovered,
                    'unrecovered_amount' => max(0, $targetReversal - $totalRecovered),
                    'status' => $targetReversal >= (int) $commission->commission_amount ? 'reversed' : ($targetReversal > 0 ? 'partially_reversed' : 'settled'),
                ]);
            }
        }
    }

    private function offsetOutstandingDebts(User $beneficiary, int $amount): int
    {
        $remaining = $amount;
        $offset = 0;
        $debts = DistributionCommission::query()
            ->where('beneficiary_user_id', $beneficiary->id)
            ->where('unrecovered_amount', '>', 0)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        foreach ($debts as $debt) {
            if ($remaining <= 0) {
                break;
            }
            $take = min($remaining, (int) $debt->unrecovered_amount);
            $this->recoverDebt($debt, $take);
            $remaining -= $take;
            $offset += $take;
        }

        return $offset;
    }

    private function recoverDebt(DistributionCommission $debt, int $amount): void
    {
        $remaining = $amount;
        $reversals = $debt->reversals()->whereRaw('reversal_amount > recovered_amount')->orderBy('id')->lockForUpdate()->get();
        foreach ($reversals as $reversal) {
            if ($remaining <= 0) {
                break;
            }
            $take = min($remaining, (int) $reversal->reversal_amount - (int) $reversal->recovered_amount);
            $reversal->update(['recovered_amount' => (int) $reversal->recovered_amount + $take]);
            $remaining -= $take;
        }
        $debt->update([
            'recovered_amount' => (int) $debt->recovered_amount + $amount,
            'unrecovered_amount' => max(0, (int) $debt->unrecovered_amount - $amount),
        ]);
    }
}
