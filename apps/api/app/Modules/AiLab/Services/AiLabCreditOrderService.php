<?php

namespace App\Modules\AiLab\Services;

use App\Models\User;
use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Models\AiLabCreditAccount;
use App\Modules\AiLab\Models\AiLabCreditLedger;
use App\Modules\AiLab\Models\AiLabCreditOrder;
use App\Modules\AiLab\Models\AiLabCreditPackage;
use App\Modules\AiLab\Support\AiLabErrorCode;
use App\Modules\Assets\Services\AssetLedgerService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AiLabCreditOrderService
{
    public function __construct(
        private readonly AiLabCreditService $credits,
        private readonly AssetLedgerService $assets,
    ) {}

    /** @return array<int, array<string, mixed>> */
    public function packages(bool $onlyActive = true): array
    {
        $query = AiLabCreditPackage::query();
        if ($onlyActive) {
            $query->where('status', 'active');
        }

        return $query->orderByDesc('sort_weight')->orderBy('id')
            ->get()
            ->map(fn (AiLabCreditPackage $package) => $this->presentPackage($package))
            ->all();
    }

    public function createOrder(string $buyerScopeType, int $buyerScopeId, string $packageCode, ?string $idempotencyKey = null, ?string $remark = null): AiLabCreditOrder
    {
        $package = AiLabCreditPackage::query()
            ->where('code', $packageCode)
            ->where('status', 'active')
            ->first();
        if ($package === null) {
            throw new AiLabException(AiLabErrorCode::INVALID_INPUT, '套餐不存在或已下架。', 422);
        }

        $keyHash = $idempotencyKey !== null && $idempotencyKey !== ''
            ? hash('sha256', $idempotencyKey)
            : null;
        if ($keyHash !== null) {
            $existing = AiLabCreditOrder::query()
                ->where('buyer_scope_type', $buyerScopeType)
                ->where('buyer_scope_id', $buyerScopeId)
                ->where('idempotency_key_hash', $keyHash)
                ->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        try {
            return AiLabCreditOrder::query()->create([
                'buyer_scope_type' => $buyerScopeType,
                'buyer_scope_id' => $buyerScopeId,
                'buyer_admin_id' => $buyerScopeType === 'agent' ? $buyerScopeId : null,
                'package_id' => $package->id,
                'package_code' => $package->code,
                'package_name' => $package->name,
                'price_cents' => $package->price_cents,
                'credits' => $package->credits,
                'bonus_credits' => $package->bonus_credits,
                'total_credits' => $package->totalCredits(),
                'status' => AiLabCreditOrder::STATUS_PENDING,
                'payment_method' => 'offline_transfer',
                'remark' => $remark,
                'idempotency_key_hash' => $keyHash,
            ]);
        } catch (QueryException $exception) {
            // 并发提交相同幂等键时由唯一索引兜底，回查已有订单避免重复下单/重复扣款。
            if ($keyHash !== null) {
                $existing = AiLabCreditOrder::query()
                    ->where('buyer_scope_type', $buyerScopeType)
                    ->where('buyer_scope_id', $buyerScopeId)
                    ->where('idempotency_key_hash', $keyHash)
                    ->first();
                if ($existing !== null) {
                    return $existing;
                }
            }
            throw $exception;
        }
    }

    public function purchaseWithWallet(User $user, string $packageCode, ?string $idempotencyKey = null): AiLabCreditOrder
    {
        try {
            return DB::transaction(function () use ($user, $packageCode, $idempotencyKey): AiLabCreditOrder {
                $order = $this->createOrder('user', (int) $user->id, $packageCode, $idempotencyKey);
                if ($order->status === AiLabCreditOrder::STATUS_CREDITED) {
                    return $order;
                }
                if ($order->status !== AiLabCreditOrder::STATUS_PENDING) {
                    throw new AiLabException(AiLabErrorCode::CREDIT_ORDER_STATE_INVALID, '当前订单状态不可支付。', 409);
                }

                /** @var AiLabCreditOrder $locked */
                $locked = AiLabCreditOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                if ($locked->status === AiLabCreditOrder::STATUS_CREDITED) {
                    return $locked;
                }

                $this->assets->changeWallet(
                    $user,
                    -$locked->price_cents,
                    '购买 AI 创作点：'.$locked->package_name,
                    'ai_lab_credit_order:'.$locked->public_id.':wallet',
                    null,
                    'ai_lab_credit_purchase',
                );

                $locked->payment_method = 'wallet';
                $locked->payment_reference = 'wallet';
                $locked->save();

                return $this->credits->creditPurchase($locked, 0);
            });
        } catch (ValidationException $exception) {
            throw new AiLabException(
                AiLabErrorCode::WALLET_INSUFFICIENT,
                '钱包余额不足，请先充值后再购买创作点。',
                402,
            );
        }
    }

    public function cancelOrder(AiLabCreditOrder $order, int $adminId, bool $platformAdmin): AiLabCreditOrder
    {
        if ($order->status !== AiLabCreditOrder::STATUS_PENDING) {
            throw new AiLabException(AiLabErrorCode::CREDIT_ORDER_STATE_INVALID, '只有待支付订单可取消。', 409);
        }
        if (! $platformAdmin && ! ($order->buyer_scope_type === 'agent' && (int) $order->buyer_scope_id === $adminId)) {
            throw new AiLabException(AiLabErrorCode::INVALID_INPUT, '无权操作该订单。', 403);
        }

        $order->status = AiLabCreditOrder::STATUS_CANCELED;
        $order->canceled_at = now();
        $order->save();

        return $order;
    }

    /** @param array<string, mixed> $filters */
    public function listOrders(array $filters, ?string $buyerScopeType = null, ?int $buyerScopeId = null, int $perPage = 20): LengthAwarePaginator
    {
        $query = AiLabCreditOrder::query();
        if ($buyerScopeType !== null) {
            $query->where('buyer_scope_type', $buyerScopeType);
        }
        if ($buyerScopeId !== null) {
            $query->where('buyer_scope_id', $buyerScopeId);
        }
        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }
        if (! empty($filters['keyword'])) {
            $keyword = '%'.str_replace(['%', '_'], ['\%', '\_'], (string) $filters['keyword']).'%';
            $query->where(function (Builder $builder) use ($keyword): void {
                $builder->where('package_name', 'like', $keyword)
                    ->orWhere('public_id', 'like', $keyword);
            });
        }

        return $query->orderByDesc('id')->paginate(min(100, max(1, $perPage)));
    }

    /** @param array<string, mixed> $filters */
    public function listAccounts(array $filters, ?string $scopeType = null, ?int $scopeId = null, int $perPage = 20): LengthAwarePaginator
    {
        $query = AiLabCreditAccount::query();
        if ($scopeType !== null) {
            $query->where('scope_type', $scopeType);
        }
        if ($scopeId !== null) {
            $query->where('scope_id', $scopeId);
        }
        if (! empty($filters['scope_type'])) {
            $query->where('scope_type', (string) $filters['scope_type']);
        }

        return $query->orderByDesc('balance')->orderByDesc('id')->paginate(min(100, max(1, $perPage)));
    }

    /** @param array<string, mixed> $filters */
    public function listLedger(array $filters, ?string $scopeType = null, ?int $scopeId = null, int $perPage = 20): LengthAwarePaginator
    {
        $query = AiLabCreditLedger::query();
        if ($scopeType !== null) {
            $query->where('scope_type', $scopeType);
        }
        if ($scopeId !== null) {
            $query->where('scope_id', $scopeId);
        }
        if (! empty($filters['type'])) {
            $query->where('type', (string) $filters['type']);
        }
        if (! empty($filters['scope_type'])) {
            $query->where('scope_type', (string) $filters['scope_type']);
        }

        return $query->orderByDesc('id')->paginate(min(100, max(1, $perPage)));
    }

    /** @return array<string, mixed> */
    public function presentPackage(AiLabCreditPackage $package): array
    {
        return [
            'id' => $package->public_id,
            'code' => $package->code,
            'name' => $package->name,
            'description' => $package->description,
            'price_cents' => $package->price_cents,
            'credits' => $package->credits,
            'bonus_credits' => $package->bonus_credits,
            'total_credits' => $package->totalCredits(),
            'validity_days' => $package->validity_days,
            'status' => $package->status,
            'sort_weight' => $package->sort_weight,
        ];
    }

    /** @return array<string, mixed> */
    public function presentOrder(AiLabCreditOrder $order): array
    {
        $buyer = null;
        if ($order->buyer_scope_type === 'agent' && $order->relationLoaded('buyer') && $order->buyer !== null) {
            $buyer = [
                'scope_type' => 'agent',
                'id' => $order->buyer->public_id,
                'account' => $order->buyer->account,
                'display_name' => $order->buyer->display_name,
                'phone' => null,
            ];
        }
        if ($order->buyer_scope_type === 'user' && $order->relationLoaded('buyerUser') && $order->buyerUser !== null) {
            $buyer = [
                'scope_type' => 'user',
                'id' => $order->buyerUser->public_id,
                'account' => null,
                'display_name' => $order->buyerUser->nickname,
                'phone' => $order->buyerUser->phone,
            ];
        }

        return [
            'id' => $order->public_id,
            'buyer_scope_type' => $order->buyer_scope_type,
            'buyer_scope_id' => $order->buyer_scope_id,
            'buyer_admin_id' => $order->buyer_admin_id,
            'buyer' => $buyer,
            'package_code' => $order->package_code,
            'package_name' => $order->package_name,
            'price_cents' => $order->price_cents,
            'credits' => $order->credits,
            'bonus_credits' => $order->bonus_credits,
            'total_credits' => $order->total_credits,
            'status' => $order->status,
            'payment_method' => $order->payment_method,
            'payment_reference' => $order->payment_reference,
            'remark' => $order->remark,
            'paid_at' => $order->paid_at?->toIso8601String(),
            'credited_at' => $order->credited_at?->toIso8601String(),
            'canceled_at' => $order->canceled_at?->toIso8601String(),
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function presentAccount(AiLabCreditAccount $account): array
    {
        return [
            'id' => $account->public_id,
            'scope_type' => $account->scope_type,
            'scope_id' => $account->scope_id,
            'balance' => $account->balance,
            'reserved' => $account->reserved_units,
            'available' => $account->availableUnits(),
            'total_purchased' => $account->total_purchased,
            'total_allocated_in' => $account->total_allocated_in,
            'total_allocated_out' => $account->total_allocated_out,
            'total_consumed' => $account->total_consumed,
            'updated_at' => $account->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function presentLedger(AiLabCreditLedger $entry): array
    {
        return [
            'id' => $entry->public_id,
            'scope_type' => $entry->scope_type,
            'scope_id' => $entry->scope_id,
            'type' => $entry->type,
            'units' => $entry->units,
            'balance_after' => $entry->balance_after,
            'task_id' => $entry->task_id,
            'order_id' => $entry->order_id,
            'allocation_id' => $entry->allocation_id,
            'reason' => $entry->reason,
            'created_at' => $entry->created_at?->toIso8601String(),
        ];
    }

    public function creditService(): AiLabCreditService
    {
        return $this->credits;
    }
}
