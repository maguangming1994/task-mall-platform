<?php

namespace App\Modules\Campus\Models;

use App\Modules\Product\Models\ProductSku;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class DealerPurchaseOrderItem extends Model
{
    protected $fillable = [
        'public_id', 'dealer_purchase_order_id', 'product_sku_id', 'product_public_id', 'sku_public_id',
        'product_name', 'sku_name', 'specs_snapshot', 'dealer_level', 'discount_bps', 'retail_unit_amount',
        'purchase_unit_amount', 'quantity', 'retail_subtotal', 'purchase_subtotal',
    ];

    protected static function booted(): void
    {
        static::creating(fn (DealerPurchaseOrderItem $item) => $item->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'specs_snapshot' => 'array', 'discount_bps' => 'integer', 'retail_unit_amount' => 'integer',
            'purchase_unit_amount' => 'integer', 'quantity' => 'integer', 'retail_subtotal' => 'integer',
            'purchase_subtotal' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(DealerPurchaseOrder::class, 'dealer_purchase_order_id');
    }

    public function sku(): BelongsTo
    {
        return $this->belongsTo(ProductSku::class, 'product_sku_id');
    }

    public function reservation(): HasOne
    {
        return $this->hasOne(DealerInventoryReservation::class);
    }
}
