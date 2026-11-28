<?php

namespace App\Modules\Campus\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class DealerInventoryReservation extends Model
{
    protected $fillable = [
        'public_id', 'dealer_purchase_order_item_id', 'inventory_id', 'quantity', 'status',
        'consumed_at', 'released_at',
    ];

    protected $attributes = ['status' => 'reserved'];

    protected static function booted(): void
    {
        static::creating(fn (DealerInventoryReservation $reservation) => $reservation->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'consumed_at' => 'datetime', 'released_at' => 'datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(DealerPurchaseOrderItem::class, 'dealer_purchase_order_item_id');
    }
}
