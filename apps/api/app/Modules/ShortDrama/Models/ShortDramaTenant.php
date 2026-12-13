<?php

namespace App\Modules\ShortDrama\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShortDramaTenant extends ShortDramaModel
{
    protected $fillable = [
        'public_id', 'parent_id', 'name', 'type', 'status', 'credit_balance',
        'monthly_quota', 'monthly_used', 'revenue_share', 'region',
    ];

    protected function casts(): array
    {
        return [
            'credit_balance' => 'integer',
            'monthly_quota' => 'integer',
            'monthly_used' => 'integer',
            'revenue_share' => 'decimal:2',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(ShortDramaProject::class, 'tenant_id');
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(ShortDramaJob::class, 'tenant_id');
    }

    public function ledgers(): HasMany
    {
        return $this->hasMany(ShortDramaLedger::class, 'tenant_id');
    }

    public function providers(): HasMany
    {
        return $this->hasMany(ShortDramaProvider::class, 'tenant_id');
    }
}
