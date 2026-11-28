<?php

namespace App\Modules\Store\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class StoreActivity extends Model
{
    public const TYPE_FULL_REDUCTION = 'full_reduction';

    public const TYPE_NEW_CUSTOMER = 'new_customer';

    public const TYPE_PICKUP_DISCOUNT = 'pickup_discount';

    public const TYPES = [self::TYPE_FULL_REDUCTION, self::TYPE_NEW_CUSTOMER, self::TYPE_PICKUP_DISCOUNT];

    protected $fillable = [
        'public_id', 'store_id', 'type', 'title', 'threshold_amount', 'discount_amount',
        'enabled', 'starts_at', 'ends_at',
    ];

    protected $attributes = ['enabled' => true, 'threshold_amount' => 0];

    protected static function booted(): void
    {
        static::creating(fn (self $activity) => $activity->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'threshold_amount' => 'integer',
            'discount_amount' => 'integer',
            'enabled' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function isRunning(): bool
    {
        if (! $this->enabled) {
            return false;
        }
        if ($this->starts_at !== null && $this->starts_at->isFuture()) {
            return false;
        }

        return $this->ends_at === null || ! $this->ends_at->isPast();
    }
}
