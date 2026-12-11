<?php

namespace App\Modules\Cps\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CpsProxyOrder extends Model
{
    protected $fillable = [
        'order_no', 'user_id', 'goods_id', 'goods_name', 'price_cents', 'service_fee_cents',
        'total_cents', 'status', 'receiver_name', 'receiver_phone', 'receiver_address', 'remark',
    ];

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'service_fee_cents' => 'integer',
            'total_cents' => 'integer',
        ];
    }

    public function goods(): BelongsTo
    {
        return $this->belongsTo(CpsProxyGoods::class, 'goods_id');
    }
}
