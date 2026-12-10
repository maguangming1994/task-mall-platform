<?php

namespace App\Modules\AiLab\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AiLabCreditLedger extends Model
{
    public $timestamps = false;

    protected $table = 'ai_lab_credit_ledger';

    protected $fillable = [
        'public_id',
        'account_id',
        'scope_type',
        'scope_id',
        'type',
        'units',
        'balance_after',
        'task_id',
        'order_id',
        'allocation_id',
        'counterparty_scope_type',
        'counterparty_scope_id',
        'operator_admin_id',
        'idempotency_key',
        'reason',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'account_id' => 'integer',
            'scope_id' => 'integer',
            'units' => 'integer',
            'balance_after' => 'integer',
            'task_id' => 'integer',
            'order_id' => 'integer',
            'allocation_id' => 'integer',
            'counterparty_scope_id' => 'integer',
            'operator_admin_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            $model->public_id ??= (string) Str::ulid();
            $model->created_at ??= now();
        });
    }
}
