<?php

namespace App\Modules\Saobei\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class PaymentSplitPlan extends Model
{
    public const STATUS_NOT_APPLICABLE = 'not_applicable';

    public const STATUS_PENDING_FREEZE = 'pending_freeze';

    public const STATUS_FROZEN = 'frozen';

    public const STATUS_SETTLING = 'settling';

    public const STATUS_SETTLED = 'settled';

    public const STATUS_REVERSING = 'reversing';

    public const STATUS_REVERSED = 'reversed';

    public const STATUS_DEGRADED = 'degraded';

    public const STATUS_FAILED = 'failed';

    public const STATUS_MANUAL = 'manual';

    protected $fillable = [
        'public_id', 'payment_id', 'business_type', 'business_id', 'channel',
        'total_cents', 'platform_cents', 'status', 'frozen_at', 'settled_at',
        'retry_count', 'next_retry_at', 'degrade_reason', 'provider_split_no', 'provider_finish_no',
    ];

    protected function casts(): array
    {
        return [
            'frozen_at' => 'datetime',
            'settled_at' => 'datetime',
            'next_retry_at' => 'datetime',
            'retry_count' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            if ($model->getAttribute('public_id') === null) {
                $model->setAttribute('public_id', (string) Str::ulid());
            }
        });
    }

    public function items(): HasMany
    {
        return $this->hasMany(PaymentSplitItem::class, 'plan_id');
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentSplitEvent::class, 'plan_id');
    }
}
