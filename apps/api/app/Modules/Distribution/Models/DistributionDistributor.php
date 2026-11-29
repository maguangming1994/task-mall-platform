<?php

namespace App\Modules\Distribution\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class DistributionDistributor extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_DISABLED = 'disabled';

    public const STATUS_EXPIRED = 'expired';

    public const LEVEL_DEFAULT = 'D1';

    protected $fillable = [
        'public_id', 'user_id', 'campus_id', 'parent_user_id', 'invite_code', 'level_code',
        'status', 'approved_at', 'approved_by_admin_id', 'expires_at',
        'total_commission_amount', 'total_order_count', 'level_updated_at',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'campus_id' => 'integer',
            'total_commission_amount' => 'integer',
            'total_order_count' => 'integer',
            'approved_at' => 'datetime',
            'expires_at' => 'datetime',
            'level_updated_at' => 'datetime',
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

    public function parent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_user_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isPayable(): bool
    {
        return $this->status === self::STATUS_ACTIVE && ! $this->isExpired();
    }
}
