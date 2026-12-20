<?php

namespace App\Modules\Task\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Assets\Models\CouponTemplate;
use App\Modules\Assets\Services\AssetLedgerService;
use App\Modules\Task\Models\RewardBudgetPool;
use App\Modules\Task\Models\TaskClaim;
use App\Modules\Task\Models\TaskRewardBudget;
use App\Modules\Task\Models\TaskRewardDelivery;
use App\Modules\Task\Models\TaskRewardReservation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class TaskRewardDeliveryService
{
    /** pending 投递单的悬挂窗口（分钟）：超过该时间仍未推进视为进程中断遗留，纳入对账重试。 */
    private const STALE_PENDING_MINUTES = 10;

    public function __construct(
        private readonly AssetLedgerService $assets,
        private readonly RewardBudgetService $budgets,
        private readonly PublisherDepositService $deposits,
    ) {}

    public function prepare(TaskClaim $claim): void
    {
        $this->prepareMissing($claim);
    }

    /** @return list<TaskRewardDelivery> */
    private function prepareMissing(TaskClaim $claim): array
    {
        $created = [];
        $rewards = collect($claim->task_snapshot['rewards'] ?? [])->values();
        $claim->reservations()->where('status', 'reserved')->orderBy('reward_sequence')->get()->each(function (TaskRewardReservation $reservation) use ($claim, $rewards, &$created): void {
            $delivery = TaskRewardDelivery::query()->firstOrCreate(
                ['task_reward_reservation_id' => $reservation->id],
                [
                    'task_claim_id' => $claim->id,
                    'asset_type' => $reservation->asset_type,
                    'amount' => $reservation->amount,
                    'reward_snapshot' => $rewards->get($reservation->reward_sequence - 1, ['type' => $reservation->asset_type]),
                ],
            );
            if ($delivery->wasRecentlyCreated) {
                $created[] = $delivery;
            }
        });

        return $created;
    }

    public function deliverForClaim(TaskClaim $claim): TaskClaim
    {
        $this->prepare($claim);
        TaskRewardDelivery::query()->where('task_claim_id', $claim->id)->whereIn('status', ['pending', 'failed'])->orderBy('id')->get()
            ->each(fn (TaskRewardDelivery $delivery) => $this->attempt($delivery));
        $this->syncClaimRewardStatus($claim);

        return $claim->fresh('rewardDeliveries');
    }

    /**
     * 奖励投递对账：以 approved 的领取记录为准补建缺失投递单，并重试失败与悬挂的投递。
     *
     * 只扫 status=failed 会让「审核通过但从未建投递单」和「停在 pending」的记录永远得不到修复，
     * 因此这里分两段处理，两段都有条数上限避免一次扫全表，所有动作保持幂等。
     *
     * @return int 本次实际发起投递尝试的条数
     */
    public function retryDue(int $limit = 100): int
    {
        $limit = max(1, $limit);
        $processed = 0;

        // 1) 对账补建：approved 但仍有预留缺少投递单的领取记录（审核通过后进程中断 / 历史数据缺失）。
        $this->missingClaims()
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->each(function (TaskClaim $claim) use (&$processed): void {
                // 只尝试本轮补建的单，其他失败单仍遵守各自的重试时间。
                foreach ($this->prepareMissing($claim) as $delivery) {
                    $this->attempt($delivery);
                    $processed++;
                }
                $this->syncClaimRewardStatus($claim->fresh());
            });

        // 2) 重试：failed 已到重试时间，或 pending 超过等待窗口仍未推进的投递单。
        $this->dueDeliveries()
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->each(function (TaskRewardDelivery $delivery) use (&$processed): void {
                $this->attempt($delivery);
                $this->syncClaimRewardStatus(TaskClaim::query()->findOrFail($delivery->task_claim_id));
                $processed++;
            });

        return $processed;
    }

    public function missingClaims(): Builder
    {
        return TaskClaim::query()
            ->where('status', 'approved')
            ->whereDoesntHave('frozenRiskCases')
            ->whereHas('reservations', fn ($rows) => $rows->where('status', 'reserved')
                ->whereNotExists(fn ($query) => $query->select(DB::raw(1))
                    ->from('task_reward_deliveries')
                    ->whereColumn('task_reward_deliveries.task_reward_reservation_id', 'task_reward_reservations.id')));
    }

    /** failed 已到重试时间、或 pending 超过等待窗口仍未推进（进程中断遗留）的投递单。 */
    public function dueDeliveries(): Builder
    {
        $staleBefore = now()->subMinutes(self::STALE_PENDING_MINUTES);

        return TaskRewardDelivery::query()
            // attempt 只对 approved 的领取记录发奖，非 approved 的投递单重试只会持续报错。
            ->whereHas('claim', fn (Builder $query) => $query->where('status', 'approved')->whereDoesntHave('frozenRiskCases'))
            ->where(function (Builder $query) use ($staleBefore): void {
                $query->where(function (Builder $failed): void {
                    $failed->where('status', 'failed')
                        ->where(fn (Builder $due) => $due->whereNull('next_retry_at')->orWhere('next_retry_at', '<=', now()));
                })->orWhere(function (Builder $pending) use ($staleBefore): void {
                    $pending->where('status', 'pending')
                        ->where(function (Builder $stale) use ($staleBefore): void {
                            $stale->where(fn (Builder $never) => $never->whereNull('last_attempted_at')->where('created_at', '<=', $staleBefore))
                                ->orWhere(fn (Builder $tried) => $tried->whereNotNull('last_attempted_at')->where('last_attempted_at', '<=', $staleBefore));
                        });
                });
            });
    }

    public function attempt(TaskRewardDelivery $delivery): TaskRewardDelivery
    {
        if ($delivery->status === 'delivered') {
            return $delivery;
        }

        try {
            DB::transaction(function () use ($delivery): void {
                $locked = TaskRewardDelivery::query()->lockForUpdate()->findOrFail($delivery->id);
                if ($locked->status === 'delivered') {
                    return;
                }
                $claim = TaskClaim::query()->lockForUpdate()->findOrFail($locked->task_claim_id);
                if ($claim->frozenRiskCases()->exists()) {
                    return;
                }
                if ($claim->status !== 'approved') {
                    throw new \RuntimeException('Only approved task claims can receive rewards.');
                }
                $reservation = TaskRewardReservation::query()->lockForUpdate()->findOrFail($locked->task_reward_reservation_id);
                if ($reservation->status !== 'reserved') {
                    throw new \RuntimeException('Reward reservation is no longer available.');
                }
                $budget = TaskRewardBudget::query()->lockForUpdate()->findOrFail($reservation->task_reward_budget_id);
                $pool = RewardBudgetPool::query()->lockForUpdate()->findOrFail($budget->reward_budget_pool_id);
                if ($reservation->task_claim_id !== $claim->id
                    || $budget->task_id !== $claim->task_id || $budget->task_version_id !== $claim->task_version_id
                    || $budget->reward_sequence !== $reservation->reward_sequence
                    || $locked->asset_type !== $reservation->asset_type || $budget->asset_type !== $reservation->asset_type
                    || $pool->asset_type !== $budget->asset_type
                    || $locked->amount <= 0 || $locked->amount !== $reservation->amount || $budget->unit_amount !== $reservation->amount
                    || $budget->reserved_amount < $reservation->amount || $pool->locked_amount < $reservation->amount
                    || $budget->reserved_amount + $budget->issued_amount + $budget->released_amount > $budget->locked_amount
                    || $pool->locked_amount + $pool->issued_amount > $pool->total_amount) {
                    throw new \RuntimeException('Reward budget settlement mismatch.');
                }
                $user = User::query()->findOrFail($claim->user_id);
                $eventKey = 'task-reward:'.$locked->public_id;

                match ($locked->asset_type) {
                    'points' => $this->assets->grantPoints($user, $locked->amount, 'task_reward', $claim->public_id, '任务完成奖励', $eventKey),
                    'wallet_cash' => $this->assets->changeWallet($user, $locked->amount, '任务完成奖励', $eventKey, null, 'task_reward'),
                    'coupon' => $this->assets->issueCoupons(
                        $user,
                        CouponTemplate::query()->where('public_id', $pool->coupon_template_public_id)->firstOrFail(),
                        $locked->amount,
                        '任务完成奖励',
                        $eventKey,
                    ),
                    default => throw new \RuntimeException('Unsupported reward asset type.'),
                };

                $budget->update([
                    'reserved_amount' => $budget->reserved_amount - $reservation->amount,
                    'issued_amount' => $budget->issued_amount + $reservation->amount,
                    'version' => $budget->version + 1,
                ]);
                $pool->update([
                    'locked_amount' => $pool->locked_amount - $reservation->amount,
                    'issued_amount' => $pool->issued_amount + $reservation->amount,
                    'version' => $pool->version + 1,
                ]);
                $reservation->update(['status' => 'issued', 'settled_at' => now()]);
                $locked->update([
                    'status' => 'delivered', 'attempt_count' => $locked->attempt_count + 1,
                    'last_error_code' => null, 'last_error_message' => null, 'last_attempted_at' => now(),
                    'next_retry_at' => null, 'delivered_at' => now(),
                ]);
                $this->budgets->record(
                    $pool->fresh(), $claim->task_id, $budget->id, 'task_issue', $reservation->amount,
                    hash('sha256', 'task-issue:'.$reservation->id), null, '任务奖励发放',
                );
            });
        } catch (Throwable $exception) {
            TaskRewardDelivery::query()->whereKey($delivery->id)->where('status', '!=', 'delivered')->update([
                'status' => 'failed',
                'attempt_count' => DB::raw('attempt_count + 1'),
                'last_error_code' => class_basename($exception),
                'last_error_message' => mb_substr($exception->getMessage(), 0, 500),
                'last_attempted_at' => now(),
                'next_retry_at' => now()->addMinutes(min(60, 2 ** min(5, $delivery->attempt_count + 1))),
                'updated_at' => now(),
            ]);
        }

        $fresh = $delivery->fresh();

        return $fresh ?? $delivery;
    }

    public function manualRetry(TaskRewardDelivery $delivery, AdminUser $admin, string $reason, string $idempotencyKey, ?int $expectedAttempts = null): TaskRewardDelivery
    {
        $hash = hash_hmac('sha256', 'task-reward-retry:'.$delivery->id.':'.$idempotencyKey, hash('sha256', (string) config('admin_auth.hash_secret')));
        $retried = DB::transaction(function () use ($delivery, $admin, $reason, $hash, $expectedAttempts) {
            $current = TaskRewardDelivery::query()->lockForUpdate()->findOrFail($delivery->id);
            if ($current->status === 'delivered'
                || DB::table('task_reward_delivery_attempts')->where('idempotency_key_hash', $hash)->exists()) {
                return $current;
            }
            if ($expectedAttempts !== null && ($current->status !== 'failed' || $current->attempt_count !== $expectedAttempts)) {
                throw ValidationException::withMessages(['delivery' => ['投递状态已变化，请刷新后核对。']]);
            }
            $claim = TaskClaim::query()->lockForUpdate()->findOrFail($current->task_claim_id);
            if ($claim->status !== 'approved') {
                throw ValidationException::withMessages(['claim' => ['领取记录未通过审核，不能补发。']]);
            }
            if ($claim->frozenRiskCases()->exists()) {
                throw ValidationException::withMessages(['risk' => ['奖励已冻结，暂不能补发。']]);
            }
            DB::table('task_reward_delivery_attempts')->insert([
                'task_reward_delivery_id' => $current->id, 'source' => 'admin', 'idempotency_key_hash' => $hash,
                'admin_user_id' => $admin->id, 'reason' => $reason, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $this->attempt($current);
        });
        $this->syncClaimRewardStatus(TaskClaim::query()->findOrFail($retried->task_claim_id));

        return $retried;
    }

    private function syncClaimRewardStatus(TaskClaim $claim): void
    {
        $statuses = TaskRewardDelivery::query()->where('task_claim_id', $claim->id)->pluck('status');
        $status = $statuses->isNotEmpty() && ! $claim->reservations()->where('status', 'reserved')->exists()
            && $statuses->every(fn (string $value): bool => $value === 'delivered')
            ? 'delivered'
            : ($statuses->contains('delivered') ? 'partially_delivered' : 'delivery_failed');
        $claim->update(['reward_status' => $status]);

        if ($status === 'delivered') {
            // 保证金退还属于附加动作，失败不能影响已经完成的奖励发放
            try {
                $this->deposits->releaseIfRewardsCompleted($claim->task_id);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}
