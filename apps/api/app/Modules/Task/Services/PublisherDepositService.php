<?php

namespace App\Modules\Task\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Assets\Services\AssetLedgerService;
use App\Modules\Settings\Exceptions\SettingException;
use App\Modules\Settings\Services\SystemSettingService;
use App\Modules\Task\Models\PublisherDepositAccount;
use App\Modules\Task\Models\PublisherDepositTransaction;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskClaim;
use App\Modules\Task\Models\TaskPublishCharge;
use App\Modules\Task\Models\TaskRewardBudget;
use App\Modules\Task\Models\TaskRewardDelivery;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PublisherDepositService
{
    private const DEFAULT_FEE_CENTS = 9900;

    private const DEFAULT_DEPOSIT_CENTS = 50000;

    public function __construct(
        private readonly AssetLedgerService $assets,
        private readonly SystemSettingService $settings,
    ) {}

    public function feeCents(): int
    {
        return $this->moneySetting('tasks.talent_publish_fee_cents', self::DEFAULT_FEE_CENTS);
    }

    public function depositCents(): int
    {
        return $this->moneySetting('tasks.talent_publish_deposit_cents', self::DEFAULT_DEPOSIT_CENTS);
    }

    /** @return array<string, mixed> */
    public function present(User $user): array
    {
        $account = PublisherDepositAccount::query()->firstOrCreate(['user_id' => $user->id]);
        $wallet = $this->assets->account($user);
        $configuredDeposit = $this->depositCents();
        $depositExempt = (bool) $user->talent_publish_deposit_exempt;
        $transactions = PublisherDepositTransaction::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn (PublisherDepositTransaction $transaction): array => [
                'id' => $transaction->public_id,
                'type' => $transaction->transaction_type,
                'change_held_cents' => $transaction->change_held_cents,
                'held_after_cents' => $transaction->held_after_cents,
                'reason' => $transaction->reason,
                'created_at' => $transaction->created_at?->toIso8601String(),
            ]);

        return [
            'fee_cents' => $this->feeCents(),
            'deposit_exempt' => $depositExempt,
            'configured_deposit_cents' => $configuredDeposit,
            'deposit_cents' => $depositExempt ? 0 : $configuredDeposit,
            'wallet_available_cents' => $wallet->wallet_available_cents,
            'held_cents' => $account->held_cents,
            'total_held_cents' => $account->total_held_cents,
            'total_released_cents' => $account->total_released_cents,
            'total_refunded_cents' => $account->total_refunded_cents,
            'transactions' => $transactions,
        ];
    }

    /**
     * 达人任务发布时收取固定服务费，并把保证金从钱包转入保证金账户冻结。
     */
    public function holdForPublish(User $user, Task $task): TaskPublishCharge
    {
        $fee = $this->feeCents();
        $configuredDeposit = $this->depositCents();

        return DB::transaction(function () use ($user, $task, $fee, $configuredDeposit): TaskPublishCharge {
            $existing = TaskPublishCharge::query()->where('task_id', $task->id)->lockForUpdate()->first();
            if ($existing !== null) {
                return $existing;
            }
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $deposit = $lockedUser->talent_publish_deposit_exempt ? 0 : $configuredDeposit;
            if ($fee + $deposit > 0 && $this->assets->account($lockedUser)->wallet_available_cents < $fee + $deposit) {
                $message = $deposit > 0 ? '钱包可用余额不足以支付达人任务发布服务费与保证金。' : '钱包可用余额不足以支付达人任务发布服务费。';
                throw ValidationException::withMessages(['wallet' => [$message]]);
            }

            if ($fee > 0) {
                $this->assets->changeWallet($lockedUser, -$fee, '达人任务发布服务费', 'talent-publish-fee:'.$task->public_id, null, 'talent_publish_fee');
            }
            if ($deposit > 0) {
                $this->assets->changeWallet($lockedUser, -$deposit, '达人任务发布保证金', 'talent-publish-deposit:'.$task->public_id, null, 'talent_publish_deposit');
                $account = PublisherDepositAccount::query()->firstOrCreate(['user_id' => $lockedUser->id]);
                $account = PublisherDepositAccount::query()->lockForUpdate()->findOrFail($account->id);
                $heldAfter = $account->held_cents + $deposit;
                $account->update([
                    'held_cents' => $heldAfter,
                    'total_held_cents' => $account->total_held_cents + $deposit,
                    'version' => $account->version + 1,
                ]);
                $transactionHash = $this->fingerprint('publisher-deposit-hold:'.$task->id);
                if (! PublisherDepositTransaction::query()->where('event_key_hash', $transactionHash)->exists()) {
                    PublisherDepositTransaction::query()->create([
                        'user_id' => $lockedUser->id,
                        'task_id' => $task->id,
                        'transaction_type' => 'hold',
                        'change_held_cents' => $deposit,
                        'held_after_cents' => $heldAfter,
                        'event_key_hash' => $transactionHash,
                        'reason' => '发布达人任务，冻结保证金。',
                    ]);
                }
            }

            return TaskPublishCharge::query()->create([
                'task_id' => $task->id,
                'publisher_user_id' => $lockedUser->id,
                'fee_cents' => $fee,
                'deposit_cents' => $deposit,
                'status' => 'held',
                'held_at' => now(),
                'event_key_hash' => $this->fingerprint('task-publish-charge:'.$task->id),
            ]);
        });
    }

    /**
     * 发布复核被驳回时，全额退还服务费与保证金。
     */
    public function refundRejectedPublish(Task $task, AdminUser $admin, string $reason): void
    {
        $this->refund($task, $reason, $admin);
    }

    /**
     * 发布过程异常时回滚已收取的费用，避免任务未上线却扣款。
     */
    public function refundPublishFailure(Task $task, string $reason): void
    {
        $this->refund($task, $reason, null);
    }

    /**
     * 后台关闭任务（终止在途领取）时，任务不会再自然走完奖励发放，
     * 需主动把发布人冻结的保证金退还，避免资金锁死。
     */
    public function releaseForClosedTask(Task $task, AdminUser $admin, string $reason): void
    {
        $this->release($task, $reason, $admin);
    }

    /**
     * 任务奖励全部发放完成后自动退还保证金。
     */
    public function releaseIfRewardsCompleted(int $taskId): void
    {
        $charge = TaskPublishCharge::query()->where('task_id', $taskId)->where('status', 'held')->first();
        if ($charge === null) {
            return;
        }
        $quota = (int) TaskRewardBudget::query()->where('task_id', $taskId)->max('max_deliveries_total');
        if ($quota <= 0) {
            return;
        }
        $claims = TaskClaim::query()->where('task_id', $taskId)->where('status', 'approved')->get(['id', 'reward_status']);
        if ($claims->isEmpty()) {
            return;
        }
        $pending = TaskRewardDelivery::query()
            ->whereIn('task_claim_id', $claims->pluck('id'))
            ->whereIn('status', ['pending', 'failed'])
            ->exists();
        if ($pending) {
            return;
        }
        $delivered = $claims->where('reward_status', 'delivered')->count();
        if ($delivered < $quota) {
            return;
        }
        $task = Task::query()->find($taskId);
        if ($task !== null) {
            $this->release($task, '达人任务奖励全部发放完毕，自动退还保证金。', null);
        }
    }

    private function release(Task $task, string $reason, ?AdminUser $admin): void
    {
        DB::transaction(function () use ($task, $reason, $admin): void {
            $charge = TaskPublishCharge::query()->where('task_id', $task->id)->lockForUpdate()->first();
            if ($charge === null || $charge->status !== 'held') {
                return;
            }
            $user = User::query()->findOrFail($charge->publisher_user_id);
            if ($charge->deposit_cents > 0) {
                $this->assets->changeWallet(
                    $user,
                    $charge->deposit_cents,
                    $reason,
                    'talent-deposit-release:'.$task->public_id,
                    $admin,
                    'talent_deposit_release',
                );
                $account = PublisherDepositAccount::query()->where('user_id', $user->id)->lockForUpdate()->firstOrFail();
                $heldAfter = max(0, $account->held_cents - $charge->deposit_cents);
                $account->update([
                    'held_cents' => $heldAfter,
                    'total_released_cents' => $account->total_released_cents + $charge->deposit_cents,
                    'version' => $account->version + 1,
                ]);
                $transactionHash = $this->fingerprint('publisher-deposit-release:'.$task->id);
                if (! PublisherDepositTransaction::query()->where('event_key_hash', $transactionHash)->exists()) {
                    PublisherDepositTransaction::query()->create([
                        'user_id' => $user->id,
                        'task_id' => $task->id,
                        'transaction_type' => 'release',
                        'change_held_cents' => -$charge->deposit_cents,
                        'held_after_cents' => $heldAfter,
                        'event_key_hash' => $transactionHash,
                        'reason' => $reason,
                    ]);
                }
            }
            $charge->update(['status' => 'released', 'released_at' => now()]);
        });
    }

    private function refund(Task $task, string $reason, ?AdminUser $admin): void
    {
        DB::transaction(function () use ($task, $reason, $admin): void {
            $charge = TaskPublishCharge::query()->where('task_id', $task->id)->lockForUpdate()->first();
            if ($charge === null || $charge->status !== 'held') {
                return;
            }
            $user = User::query()->findOrFail($charge->publisher_user_id);
            if ($charge->fee_cents > 0) {
                $this->assets->changeWallet(
                    $user,
                    $charge->fee_cents,
                    $reason,
                    'talent-publish-refund-fee:'.$task->public_id,
                    $admin,
                    'talent_publish_refund',
                );
            }
            if ($charge->deposit_cents > 0) {
                $this->assets->changeWallet(
                    $user,
                    $charge->deposit_cents,
                    $reason,
                    'talent-publish-refund-deposit:'.$task->public_id,
                    $admin,
                    'talent_publish_refund',
                );
                $account = PublisherDepositAccount::query()->where('user_id', $user->id)->lockForUpdate()->firstOrFail();
                $heldAfter = max(0, $account->held_cents - $charge->deposit_cents);
                $account->update([
                    'held_cents' => $heldAfter,
                    'total_refunded_cents' => $account->total_refunded_cents + $charge->deposit_cents,
                    'version' => $account->version + 1,
                ]);
                $transactionHash = $this->fingerprint('publisher-deposit-refund:'.$task->id);
                if (! PublisherDepositTransaction::query()->where('event_key_hash', $transactionHash)->exists()) {
                    PublisherDepositTransaction::query()->create([
                        'user_id' => $user->id,
                        'task_id' => $task->id,
                        'transaction_type' => 'refund',
                        'change_held_cents' => -$charge->deposit_cents,
                        'held_after_cents' => $heldAfter,
                        'event_key_hash' => $transactionHash,
                        'reason' => $reason,
                    ]);
                }
            }
            $charge->update(['status' => 'refunded', 'released_at' => now()]);
        });
    }

    private function moneySetting(string $key, int $fallback): int
    {
        try {
            return max(0, (int) $this->settings->read($key)['value']);
        } catch (SettingException) {
            return $fallback;
        }
    }

    private function fingerprint(string $value): string
    {
        return hash_hmac('sha256', $value, hash('sha256', (string) config('admin_auth.hash_secret')));
    }
}
