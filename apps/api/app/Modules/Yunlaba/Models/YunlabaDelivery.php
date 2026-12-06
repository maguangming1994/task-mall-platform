<?php

namespace App\Modules\Yunlaba\Models;

use App\Modules\ExpressPickup\Models\ExpressPickupOrder;
use App\Modules\Order\Models\Order;
use App\Modules\Store\Models\Store;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class YunlabaDelivery extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_AWAITING_CONFIRMATION = 'awaiting_confirmation';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_DELIVERING = 'delivering';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_ARRIVED = 'arrived';

    public const STATUS_PICKED_UP = 'picked_up';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_EXCEPTION = 'exception';

    public const STATUS_REFUNDED = 'refunded';

    public const STATUS_TIMEOUT = 'timeout';

    /** 回调解析器无法识别的状态（不入库、仅用于回调处理短路）。 */
    public const CALLBACK_STATUS_UNKNOWN = 'unknown';

    protected $fillable = [
        'public_id', 'mapping_id', 'express_pickup_order_id', 'order_id', 'store_id',
        'external_order_no', 'external_order_id', 'status', 'rider_name', 'rider_phone', 'rider_latitude',
        'rider_longitude', 'last_event_at', 'payload',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $delivery) => $delivery->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'last_event_at' => 'datetime',
            'payload' => 'array',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function mapping(): BelongsTo
    {
        return $this->belongsTo(YunlabaStoreMapping::class, 'mapping_id');
    }

    public function expressPickupOrder(): BelongsTo
    {
        return $this->belongsTo(ExpressPickupOrder::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function pushRecords(): HasMany
    {
        return $this->hasMany(YunlabaPushRecord::class, 'delivery_id');
    }

    public function callbackLogs(): HasMany
    {
        return $this->hasMany(YunlabaCallbackLog::class, 'delivery_id');
    }
}
