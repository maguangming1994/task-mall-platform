<?php

namespace App\Modules\Yunlaba\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class YunlabaCallbackLog extends Model
{
    protected $fillable = [
        'delivery_id', 'event_hash', 'signature_valid', 'payload', 'result', 'message',
    ];

    protected function casts(): array
    {
        return [
            'signature_valid' => 'boolean',
            'payload' => 'array',
        ];
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(YunlabaDelivery::class);
    }
}
