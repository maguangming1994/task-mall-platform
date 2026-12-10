<?php

namespace App\Modules\AiLab\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AiLabCreditAccount extends Model
{
    protected $fillable = [
        'public_id',
        'scope_type',
        'scope_id',
        'balance',
        'reserved_units',
        'total_purchased',
        'total_allocated_in',
        'total_allocated_out',
        'total_consumed',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'scope_id' => 'integer',
            'balance' => 'integer',
            'reserved_units' => 'integer',
            'total_purchased' => 'integer',
            'total_allocated_in' => 'integer',
            'total_allocated_out' => 'integer',
            'total_consumed' => 'integer',
            'version' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->public_id ??= (string) Str::ulid());
    }

    public function availableUnits(): int
    {
        return max(0, $this->balance - $this->reserved_units);
    }
}
