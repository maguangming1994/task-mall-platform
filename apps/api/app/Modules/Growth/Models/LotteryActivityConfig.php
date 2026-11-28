<?php

namespace App\Modules\Growth\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 活动配置单例（id 固定为 1，迁移中已插入默认行）。
 */
class LotteryActivityConfig extends Model
{
    public const SINGLETON_ID = 1;

    protected $fillable = [
        'daily_free_times', 'point_cost_per_spin', 'starts_at', 'ends_at', 'rule_text',
    ];

    protected function casts(): array
    {
        return [
            'daily_free_times' => 'integer',
            'point_cost_per_spin' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }
}
