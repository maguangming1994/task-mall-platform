<?php

namespace App\Modules\Growth\Models;

use App\Modules\Assets\Models\CouponTemplate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class LotteryPrize extends Model
{
    public const TYPE_POINTS = 'points';

    public const TYPE_COUPON = 'coupon';

    public const TYPE_PHYSICAL = 'physical';

    public const TYPE_NONE = 'none';

    /** @return list<string> */
    public static function types(): array
    {
        return [self::TYPE_POINTS, self::TYPE_COUPON, self::TYPE_PHYSICAL, self::TYPE_NONE];
    }

    protected $fillable = [
        'public_id', 'name', 'prize_type', 'points_amount', 'coupon_template_id',
        'image', 'icon', 'weight', 'sort', 'is_enabled', 'stock',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'points_amount' => 'integer',
            'coupon_template_id' => 'integer',
            'weight' => 'integer',
            'sort' => 'integer',
            'is_enabled' => 'boolean',
            'stock' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function couponTemplate(): BelongsTo
    {
        return $this->belongsTo(CouponTemplate::class);
    }
}
