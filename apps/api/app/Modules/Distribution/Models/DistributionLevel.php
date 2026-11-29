<?php

namespace App\Modules\Distribution\Models;

use Illuminate\Database\Eloquent\Model;

class DistributionLevel extends Model
{
    public const STATUS_ACTIVE = 'active';

    protected $fillable = [
        'code', 'name', 'coefficient', 'min_commission_amount', 'min_order_count', 'sort_order', 'status',
    ];

    protected function casts(): array
    {
        return [
            'coefficient' => 'decimal:3',
            'min_commission_amount' => 'integer',
            'min_order_count' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }
}
