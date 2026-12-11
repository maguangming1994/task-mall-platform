<?php

namespace App\Modules\Cps\Models;

use Illuminate\Database\Eloquent\Model;

class CpsCallbackLog extends Model
{
    protected $fillable = [
        'event_id', 'event_hash', 'business', 'event_type', 'status',
        'retry_count', 'payload', 'message', 'received_at', 'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'retry_count' => 'integer',
            'payload' => 'array',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }
}
