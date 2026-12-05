<?php

namespace App\Modules\Yunlaba\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class YunlabaPushRecord extends Model
{
    public const ACTION_CREATE = 'create';

    public const ACTION_URGE = 'urge';

    public const ACTION_CANCEL = 'cancel';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_RETRYING = 'retrying';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'delivery_id', 'action', 'idempotency_key', 'payload', 'response', 'attempts',
        'status', 'next_retry_at', 'last_error', 'dispatched_at', 'succeeded_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'response' => 'array',
            'attempts' => 'integer',
            'next_retry_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'succeeded_at' => 'datetime',
        ];
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(YunlabaDelivery::class);
    }
}
