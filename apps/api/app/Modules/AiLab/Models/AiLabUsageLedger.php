<?php

namespace App\Modules\AiLab\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AiLabUsageLedger extends Model
{
    protected $table = 'ai_lab_usage_ledger';

    public const UPDATED_AT = null;

    protected $fillable = [
        'public_id',
        'scope_type',
        'scope_id',
        'capability',
        'task_id',
        'type',
        'units',
        'cost_micros',
        'idempotency_key',
        'operator_admin_id',
        'reason',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'scope_id' => 'integer',
            'task_id' => 'integer',
            'units' => 'integer',
            'cost_micros' => 'integer',
            'operator_admin_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->public_id ??= (string) Str::ulid());
    }
}
