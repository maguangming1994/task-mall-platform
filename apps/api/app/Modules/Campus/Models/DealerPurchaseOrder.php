<?php

namespace App\Modules\Campus\Models;

use App\Modules\Admin\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class DealerPurchaseOrder extends Model
{
    protected $fillable = [
        'public_id', 'order_no', 'dealer_admin_user_id', 'status', 'dealer_level', 'discount_bps',
        'retail_amount', 'purchase_amount', 'recipient_name', 'recipient_phone', 'shipping_address',
        'remark', 'payment_reference', 'idempotency_key_hash', 'lock_version', 'confirmed_by_admin_id',
        'paid_at', 'cancelled_at', 'carrier_code', 'carrier_name', 'tracking_no', 'shipped_at', 'shipped_by_admin_id',
    ];

    protected $attributes = ['status' => 'pending_payment', 'lock_version' => 1];

    protected $hidden = ['idempotency_key_hash'];

    protected static function booted(): void
    {
        static::creating(fn (DealerPurchaseOrder $order) => $order->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'discount_bps' => 'integer', 'retail_amount' => 'integer', 'purchase_amount' => 'integer',
            'lock_version' => 'integer', 'paid_at' => 'datetime', 'cancelled_at' => 'datetime',
            'shipped_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'dealer_admin_user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(DealerPurchaseOrderItem::class)->orderBy('id');
    }

    public function shippedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'shipped_by_admin_id');
    }

    public function latestPrintJob(): HasOne
    {
        return $this->hasOne(DealerPrinterPrintJob::class, 'order_id')->latestOfMany();
    }
}
