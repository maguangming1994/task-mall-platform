<?php

namespace App\Modules\Payment\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentSceneChannel extends Model
{
    protected $fillable = [
        'scene', 'channel', 'enabled', 'is_default', 'sort_order',
        'label', 'subtitle', 'unavailable_reason',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'is_default' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
