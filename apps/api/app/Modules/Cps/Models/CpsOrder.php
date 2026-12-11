<?php

namespace App\Modules\Cps\Models;

use Illuminate\Database\Eloquent\Model;

class CpsOrder extends Model
{
    protected $fillable = [
        'platform_order_no', 'biz', 'platform', 'title',
        'paid_amount_cents', 'commission_cents', 'settle_status', 'status',
        'ordered_at', 'settled_at', 'synced_at', 'raw_payload',
    ];

    protected function casts(): array
    {
        return [
            'paid_amount_cents' => 'integer',
            'commission_cents' => 'integer',
            'ordered_at' => 'datetime',
            'settled_at' => 'datetime',
            'synced_at' => 'datetime',
            'raw_payload' => 'array',
        ];
    }
}
