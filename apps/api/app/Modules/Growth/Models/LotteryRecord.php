<?php

namespace App\Modules\Growth\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class LotteryRecord extends Model
{
    public const COST_FREE = 'free';

    public const COST_POINTS = 'points';

    // 积分/优惠券/谢谢参与：发奖完成即终态
    public const STATUS_ISSUED = 'issued';

    // 实物奖品履约状态机
    public const STATUS_PENDING_ADDRESS = 'pending_address';

    public const STATUS_PENDING_SHIPMENT = 'pending_shipment';

    public const STATUS_SHIPPED = 'shipped';

    public const STATUS_COMPLETED = 'completed';

    // 发奖失败（如券模板已领完），运营可线下补发
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'public_id', 'user_id', 'prize_id', 'prize_snapshot', 'prize_type',
        'cost_type', 'cost_points', 'status', 'reward_event_key',
        'shipping_address', 'logistics_company', 'tracking_no', 'shipped_at', 'completed_at',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'prize_snapshot' => 'array',
            'cost_points' => 'integer',
            'shipping_address' => 'array',
            'shipped_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function prize(): BelongsTo
    {
        return $this->belongsTo(LotteryPrize::class);
    }
}
