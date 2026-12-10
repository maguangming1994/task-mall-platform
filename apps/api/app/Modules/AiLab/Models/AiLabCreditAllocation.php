<?php

namespace App\Modules\AiLab\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AiLabCreditAllocation extends Model
{
    protected $fillable = [
        'public_id',
        'from_admin_id',
        'to_store_id',
        'units',
        'status',
        'remark',
        'operator_admin_id',
        'idempotency_key_hash',
    ];

    protected function casts(): array
    {
        return [
            'from_admin_id' => 'integer',
            'to_store_id' => 'integer',
            'units' => 'integer',
            'operator_admin_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->public_id ??= (string) Str::ulid());
    }
}
