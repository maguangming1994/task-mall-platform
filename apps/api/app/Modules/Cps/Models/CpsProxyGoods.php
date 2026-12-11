<?php

namespace App\Modules\Cps\Models;

use Illuminate\Database\Eloquent\Model;

class CpsProxyGoods extends Model
{
    protected $fillable = [
        'name', 'source_platform', 'source_item_id', 'image_url', 'description',
        'price_cents', 'service_fee_cents', 'status',
    ];

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'service_fee_cents' => 'integer',
        ];
    }
}
