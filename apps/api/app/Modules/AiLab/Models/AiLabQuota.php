<?php

namespace App\Modules\AiLab\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AiLabQuota extends Model
{
    protected $fillable = [
        'public_id',
        'scope_type',
        'scope_id',
        'capability',
        'period',
        'monthly_limit',
        'bonus_units',
        'used_units',
        'reserved_units',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'scope_id' => 'integer',
            'monthly_limit' => 'integer',
            'bonus_units' => 'integer',
            'used_units' => 'integer',
            'reserved_units' => 'integer',
            'version' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->public_id ??= (string) Str::ulid());
    }

    public function availableUnits(): int
    {
        return max(0, $this->monthly_limit + $this->bonus_units - $this->used_units - $this->reserved_units);
    }
}
