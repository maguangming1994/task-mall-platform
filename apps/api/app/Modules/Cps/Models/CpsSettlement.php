<?php

namespace App\Modules\Cps\Models;

use Illuminate\Database\Eloquent\Model;

class CpsSettlement extends Model
{
    protected $fillable = [
        'settlement_no', 'platform', 'order_count', 'amount_cents', 'status',
        'settled_at', 'synced_at', 'raw_payload',
    ];

    protected function casts(): array
    {
        return [
            'order_count' => 'integer',
            'amount_cents' => 'integer',
            'settled_at' => 'datetime',
            'synced_at' => 'datetime',
            'raw_payload' => 'array',
        ];
    }
}
