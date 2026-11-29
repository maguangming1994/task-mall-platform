<?php

namespace App\Modules\Distribution\Services;

use App\Models\User;
use App\Modules\Distribution\Models\DistributionDistributor;
use App\Modules\Distribution\Models\DistributionLevel;

class DistributionLevelService
{
    public function __construct(private readonly DistributionSettingService $settings) {}

    /**
     * 等级表；无数据时给出确定性兜底，保证计佣不中断（对齐地推 PushLevel 的做法）。
     *
     * @return array<string, DistributionLevel>
     */
    public function levels(): array
    {
        $rows = DistributionLevel::query()->orderBy('sort_order')->orderBy('id')->get();
        $map = [];
        foreach ($rows as $row) {
            $map[$row->code] = $row;
        }
        if ($map !== []) {
            return $map;
        }

        $fallback = [];
        foreach ([
            ['code' => 'D1', 'name' => 'D1 推广员', 'coefficient' => '1.000', 'min_commission_amount' => 0, 'min_order_count' => 0],
            ['code' => 'D2', 'name' => 'D2 资深推广员', 'coefficient' => '1.100', 'min_commission_amount' => 100000, 'min_order_count' => 50],
            ['code' => 'D3', 'name' => 'D3 核心推广员', 'coefficient' => '1.200', 'min_commission_amount' => 500000, 'min_order_count' => 200],
        ] as $index => $attributes) {
            $fallback[$attributes['code']] = new DistributionLevel($attributes + ['sort_order' => $index * 10, 'status' => DistributionLevel::STATUS_ACTIVE]);
        }

        return $fallback;
    }

    public function level(?string $code): DistributionLevel
    {
        $levels = $this->levels();
        $key = (string) ($code ?? '');

        return $levels[$key] ?? $levels[DistributionDistributor::LEVEL_DEFAULT] ?? reset($levels);
    }

    /**
     * 等级系数（千分比）。未启用等级体系时恒为 1000。
     */
    public function coefficientMilli(?string $code): int
    {
        if (! $this->settings->levelsEnabled()) {
            return 1000;
        }

        return (int) round((float) $this->level($code)->coefficient * 1000);
    }

    /**
     * 按累计佣金与订单数评估等级，只升不降。
     */
    public function evaluate(DistributionDistributor $distributor): DistributionDistributor
    {
        $levels = $this->levels();
        $target = null;
        foreach ($levels as $level) {
            if ((int) $distributor->total_commission_amount >= (int) $level->min_commission_amount
                && (int) $distributor->total_order_count >= (int) $level->min_order_count) {
                $target = $level;
            }
        }
        if ($target === null) {
            return $distributor;
        }
        $current = $levels[(string) $distributor->level_code] ?? null;
        if ($current !== null && (int) $target->sort_order <= (int) $current->sort_order) {
            return $distributor;
        }
        $distributor->update(['level_code' => $target->code, 'level_updated_at' => now()]);

        return $distributor->refresh();
    }

    /**
     * 累计佣金与订单数并触发升级评估。
     */
    public function accumulate(User $beneficiary, int $commissionAmount): void
    {
        $distributor = DistributionDistributor::query()->where('user_id', $beneficiary->id)->first();
        if ($distributor === null) {
            return;
        }
        $distributor->total_commission_amount = (int) $distributor->total_commission_amount + max(0, $commissionAmount);
        $distributor->total_order_count = (int) $distributor->total_order_count + 1;
        $distributor->save();
        $this->evaluate($distributor);
    }

    /** @return array<string, mixed> */
    public function presentLevel(DistributionLevel $level): array
    {
        return [
            'code' => $level->code,
            'name' => $level->name,
            'coefficient' => (float) $level->coefficient,
            'min_commission_amount' => (int) $level->min_commission_amount,
            'min_order_count' => (int) $level->min_order_count,
            'sort_order' => (int) $level->sort_order,
            'status' => $level->status,
        ];
    }

    /** @return array<string, mixed> */
    public function progress(?DistributionDistributor $distributor): array
    {
        $levels = array_values($this->levels());
        $currentCode = $distributor?->level_code ?? DistributionDistributor::LEVEL_DEFAULT;
        $next = null;
        foreach ($levels as $index => $level) {
            if ($level->code === $currentCode) {
                $next = $levels[$index + 1] ?? null;
                break;
            }
        }

        return [
            'level_code' => $currentCode,
            'total_commission_amount' => (int) ($distributor->total_commission_amount ?? 0),
            'total_order_count' => (int) ($distributor->total_order_count ?? 0),
            'next_level' => $next === null ? null : $this->presentLevel($next),
            'levels' => array_map(fn (DistributionLevel $level): array => $this->presentLevel($level), $levels),
        ];
    }
}
