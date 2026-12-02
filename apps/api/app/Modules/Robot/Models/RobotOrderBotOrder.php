<?php

namespace App\Modules\Robot\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RobotOrderBotOrder extends Model
{
    protected $fillable = [
        'bot_id',
        'external_order_id',
        'order_no',
        'store_serial',
        'external_status',
        'pushed_at',
        'canceled_notified_at',
    ];

    protected function casts(): array
    {
        return [
            'external_order_id' => 'integer',
            'store_serial' => 'integer',
            'external_status' => 'integer',
            'pushed_at' => 'datetime',
            'canceled_notified_at' => 'datetime',
        ];
    }

    public function bot(): BelongsTo
    {
        return $this->belongsTo(RobotOrderBot::class, 'bot_id');
    }
}
