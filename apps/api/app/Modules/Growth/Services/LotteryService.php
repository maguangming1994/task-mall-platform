<?php

namespace App\Modules\Growth\Services;

use App\Models\User;
use App\Modules\Account\Models\UserAssetAccount;
use App\Modules\Assets\Services\AssetLedgerService;
use App\Modules\Growth\Models\LotteryActivityConfig;
use App\Modules\Growth\Models\LotteryPrize;
use App\Modules\Growth\Models\LotteryRecord;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class LotteryService
{
    private ?Closure $randomSource = null;

    public function __construct(private readonly AssetLedgerService $ledger) {}

    /**
     * 注入确定性随机源（仅用于测试），返回 [0,1) 区间浮点数。
     */
    public function setRandomSource(?Closure $source): void
    {
        $this->randomSource = $source;
    }

    private function randomFloat(): float
    {
        if ($this->randomSource !== null) {
            return (float) ($this->randomSource)();
        }

        return mt_rand() / mt_getrandmax();
    }

    /**
     * 活动配置 + 启用奖项 + 活动状态（用于前端展示）。
     */
    public function config(): array
    {
        $config = $this->singletonConfig();
        $prizes = LotteryPrize::query()
            ->where('is_enabled', true)
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        return [
            'daily_free_times' => $config->daily_free_times,
            'point_cost_per_spin' => $config->point_cost_per_spin,
            'starts_at' => $config->starts_at?->toIso8601String(),
            'ends_at' => $config->ends_at?->toIso8601String(),
            'rule_text' => $config->rule_text,
            'activity_status' => $this->activityStatus($config),
            'prizes' => $prizes->map(fn (LotteryPrize $p): array => $this->prizeToArray($p))->all(),
        ];
    }

    /**
     * 用户当前抽奖状态：今日已用免费次数、剩余、积分余额、单次消耗。
     */
    public function userState(User $user): array
    {
        $config = $this->singletonConfig();
        $usedFree = LotteryRecord::query()
            ->where('user_id', $user->id)
            ->where('cost_type', LotteryRecord::COST_FREE)
            ->whereDate('created_at', today())
            ->count();

        return [
            'daily_free_times' => $config->daily_free_times,
            'free_used' => $usedFree,
            'free_remaining' => max(0, $config->daily_free_times - $usedFree),
            'point_cost_per_spin' => $config->point_cost_per_spin,
            'points_available' => $this->ledger->account($user)->points_available,
        ];
    }

    /**
     * 执行一次抽奖：服务端加权随机决定结果，事务内扣减/发奖，保证并发安全与幂等。
     *
     * @return array{record: LotteryRecord, user_state: array}
     */
    public function draw(User $user): array
    {
        return DB::transaction(function () use ($user): array {
            $config = $this->singletonConfig();

            $status = $this->activityStatus($config);
            if ($status !== 'active') {
                throw ValidationException::withMessages([
                    'activity' => [$status === 'not_started' ? '活动尚未开始。' : '活动已结束。'],
                ]);
            }

            // 锁定用户资产账户行，将同一用户的并发抽奖串行化，避免超额扣减/重复发奖。
            $account = UserAssetAccount::query()->firstOrCreate(['user_id' => $user->id]);
            $account = UserAssetAccount::query()->where('user_id', $user->id)->lockForUpdate()->firstOrFail();

            // 同一用户的并发抽奖已由上面的账户行锁串行化；
            // PostgreSQL 不允许 FOR UPDATE 与聚合函数同用，这里只做普通计数。
            $usedFree = LotteryRecord::query()
                ->where('user_id', $user->id)
                ->where('cost_type', LotteryRecord::COST_FREE)
                ->whereDate('created_at', today())
                ->count();

            $costType = LotteryRecord::COST_FREE;
            $costPoints = 0;
            if ($usedFree >= $config->daily_free_times) {
                // 免费次数已用尽，改用积分兑换
                if ($account->points_available < $config->point_cost_per_spin) {
                    throw ValidationException::withMessages(['points' => ['可用积分不足，无法继续抽奖。']]);
                }
                $costType = LotteryRecord::COST_POINTS;
                $costPoints = $config->point_cost_per_spin;
            }

            // 今日记录序号，构造唯一幂等键（计数不加 FOR UPDATE，理由同上）
            $seq = LotteryRecord::query()
                ->where('user_id', $user->id)
                ->whereDate('created_at', today())
                ->count() + 1;
            $eventKey = sprintf('lottery:%d:%s:%d', $user->id, today()->format('Ymd'), $seq);

            // 先扣减（免费则跳过）；扣款失败抛异常会回滚整个事务
            if ($costType === LotteryRecord::COST_POINTS) {
                $this->ledger->debitPoints(
                    $user,
                    $costPoints,
                    '大转盘抽奖消耗',
                    $eventKey.':debit',
                );
            }

            $prize = $this->pickPrize();

            $record = LotteryRecord::query()->create([
                'user_id' => $user->id,
                'prize_id' => $prize->id,
                'prize_snapshot' => $this->prizeSnapshot($prize),
                'prize_type' => $prize->prize_type,
                'cost_type' => $costType,
                'cost_points' => $costPoints,
                'status' => $this->initialStatusFor($prize),
                'reward_event_key' => $eventKey,
            ]);

            $this->award($user, $prize, $record, $eventKey);

            // 扣减奖项库存（若配置了有限库存）
            if ($prize->stock !== null && $prize->stock > 0) {
                $prize->decrement('stock');
            }

            return [
                'record' => $record->fresh(),
                'user_state' => $this->userState($user),
            ];
        });
    }

    private function singletonConfig(): LotteryActivityConfig
    {
        return LotteryActivityConfig::query()->firstOrCreate(
            ['id' => LotteryActivityConfig::SINGLETON_ID],
            ['daily_free_times' => 3, 'point_cost_per_spin' => 20],
        );
    }

    private function activityStatus(LotteryActivityConfig $config): string
    {
        $now = now();
        if ($config->starts_at !== null && $now->lt($config->starts_at)) {
            return 'not_started';
        }
        if ($config->ends_at !== null && $now->gt($config->ends_at)) {
            return 'ended';
        }

        return 'active';
    }

    /**
     * 服务端加权随机抽取一个奖项（忽略客户端任何传入参数）。
     */
    private function pickPrize(): LotteryPrize
    {
        $prizes = LotteryPrize::query()
            ->where('is_enabled', true)
            ->where(function ($q): void {
                $q->whereNull('stock')->orWhere('stock', '>', 0);
            })
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        if ($prizes->isEmpty()) {
            throw ValidationException::withMessages(['prize' => ['暂无可抽取的奖项。']]);
        }

        $totalWeight = (int) $prizes->sum('weight');
        if ($totalWeight <= 0) {
            throw ValidationException::withMessages(['prize' => ['奖项概率配置无效。']]);
        }

        $target = $this->randomFloat() * $totalWeight;
        $accum = 0;
        $pick = $prizes->last();
        foreach ($prizes as $prize) {
            $accum += (int) $prize->weight;
            if ($target < $accum) {
                $pick = $prize;
                break;
            }
        }

        return $pick;
    }

    private function initialStatusFor(LotteryPrize $prize): string
    {
        return $prize->prize_type === LotteryPrize::TYPE_PHYSICAL
            ? LotteryRecord::STATUS_PENDING_ADDRESS
            : LotteryRecord::STATUS_ISSUED;
    }

    private function award(User $user, LotteryPrize $prize, LotteryRecord $record, string $eventKey): void
    {
        try {
            switch ($prize->prize_type) {
                case LotteryPrize::TYPE_POINTS:
                    $this->ledger->grantPoints(
                        $user,
                        (int) $prize->points_amount,
                        'lottery',
                        (string) $record->id,
                        '大转盘中奖-积分',
                        $eventKey.':grant',
                    );
                    break;

                case LotteryPrize::TYPE_COUPON:
                    $template = $prize->couponTemplate;
                    if ($template === null) {
                        throw ValidationException::withMessages(['coupon_template_id' => ['奖项未关联优惠券模板。']]);
                    }
                    $this->ledger->issueCoupons($user, $template, 1, '大转盘中奖-优惠券', $eventKey.':coupon');
                    break;

                case LotteryPrize::TYPE_PHYSICAL:
                    // 实物奖品不产生资产变动，状态为 pending_address，等待用户填写地址
                    break;

                case LotteryPrize::TYPE_NONE:
                default:
                    // 谢谢参与：不发奖
                    break;
            }
        } catch (ValidationException $e) {
            // 发奖失败（如券模板已领完）：降级为 failed，不回滚已消耗的抽奖次数，由运营线下补发
            $record->update(['status' => LotteryRecord::STATUS_FAILED]);
            Log::warning('lottery award failed', [
                'record_id' => $record->id,
                'user_id' => $user->id,
                'prize_id' => $prize->id,
                'errors' => $e->errors(),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function prizeSnapshot(LotteryPrize $prize): array
    {
        return [
            'name' => $prize->name,
            'prize_type' => $prize->prize_type,
            'points_amount' => $prize->points_amount,
            'image' => $prize->image,
            'icon' => $prize->icon,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function prizeToArray(LotteryPrize $prize): array
    {
        return [
            'public_id' => $prize->public_id,
            'name' => $prize->name,
            'prize_type' => $prize->prize_type,
            'points_amount' => $prize->points_amount,
            'coupon_template_id' => $prize->coupon_template_id,
            'image' => $prize->image,
            'icon' => $prize->icon,
            'weight' => $prize->weight,
            'sort' => $prize->sort,
            'is_enabled' => $prize->is_enabled,
            'stock' => $prize->stock,
        ];
    }
}
