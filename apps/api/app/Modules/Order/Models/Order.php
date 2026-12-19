<?php

namespace App\Modules\Order\Models;

use App\Models\User;
use App\Modules\Campus\Models\Concerns\BelongsToCampus;
use App\Modules\Fulfillment\Models\Fulfillment;
use App\Modules\Order\Services\OrderPaidCartCleaner;
use App\Modules\Refund\Models\Exchange;
use App\Modules\Refund\Models\Refund;
use App\Modules\Store\Models\StorePrinterPrintJob;
use App\Modules\Yunlaba\Models\YunlabaDelivery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Order extends Model
{
    use BelongsToCampus;

    protected $fillable = ['public_id', 'campus_id', 'order_no', 'order_batch_id', 'user_id', 'fulfillment_type', 'status', 'cash_payment_method', 'address_snapshot', 'remark', 'store_fulfillment_mode', 'pickup_code', 'pickup_verified_at', 'is_preorder', 'preorder_ready_at', 'card_key_stockout_at', 'user_coupon_id', 'coupon_snapshot', 'shipping_rule_snapshot', 'items_cash_amount', 'items_points', 'package_fee_amount', 'packing_fee_amount', 'cash_discount_amount', 'fee_discount_amount', 'points_discount', 'shipping_amount', 'payable_cash_amount', 'payable_points', 'paid_wallet_amount', 'paid_external_amount', 'paid_points', 'refunded_wallet_amount', 'refunded_external_amount', 'refunded_points', 'expires_at', 'paid_at', 'fulfill_by', 'shipped_at', 'auto_complete_at', 'completed_at'];

    protected static function booted(): void
    {
        static::creating(fn (Order $model) => $model->public_id ??= (string) Str::ulid());
        // 支付成功（paid_at 由空变为有值）后，按订单商品扣减购物车中本次购买的数量。
        static::updated(function (Order $order): void {
            if ($order->wasChanged('paid_at') && $order->paid_at !== null) {
                app(OrderPaidCartCleaner::class)->clearForOrder($order);
            }
        });
    }

    protected function casts(): array
    {
        return ['address_snapshot' => 'array', 'coupon_snapshot' => 'array', 'shipping_rule_snapshot' => 'array', 'items_cash_amount' => 'integer', 'items_points' => 'integer', 'package_fee_amount' => 'integer', 'packing_fee_amount' => 'integer', 'cash_discount_amount' => 'integer', 'fee_discount_amount' => 'integer', 'points_discount' => 'integer', 'shipping_amount' => 'integer', 'payable_cash_amount' => 'integer', 'payable_points' => 'integer', 'paid_wallet_amount' => 'integer', 'paid_external_amount' => 'integer', 'paid_points' => 'integer', 'refunded_wallet_amount' => 'integer', 'refunded_external_amount' => 'integer', 'refunded_points' => 'integer', 'expires_at' => 'datetime', 'paid_at' => 'datetime', 'pickup_verified_at' => 'datetime', 'card_key_stockout_at' => 'datetime', 'preorder_ready_at' => 'datetime', 'fulfill_by' => 'datetime', 'shipped_at' => 'datetime', 'auto_complete_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(OrderBatch::class, 'order_batch_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fulfillments(): HasMany
    {
        return $this->hasMany(Fulfillment::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function exchanges(): HasMany
    {
        return $this->hasMany(Exchange::class);
    }

    public function latestStorePrintJob(): HasOne
    {
        return $this->hasOne(StorePrinterPrintJob::class)->latestOfMany();
    }

    public function yunlabaDeliveries(): HasMany
    {
        return $this->hasMany(YunlabaDelivery::class);
    }
}
