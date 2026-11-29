<?php

namespace App\Modules\Distribution\Models;

use App\Models\User;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class DistributionCommission extends Model
{
    protected $fillable = ['public_id', 'order_id', 'order_item_id', 'attribution_id', 'beneficiary_user_id', 'level', 'rate_bps', 'base_rate_bps', 'coefficient_milli', 'beneficiary_level_code', 'basis_cash_amount', 'commission_amount', 'reversed_basis_amount', 'reversal_amount', 'recovered_amount', 'wallet_credited_amount', 'debt_offset_amount', 'unrecovered_amount', 'status', 'settled_at'];

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return ['level' => 'integer', 'rate_bps' => 'integer', 'base_rate_bps' => 'integer', 'coefficient_milli' => 'integer', 'basis_cash_amount' => 'integer', 'commission_amount' => 'integer', 'reversed_basis_amount' => 'integer', 'reversal_amount' => 'integer', 'recovered_amount' => 'integer', 'wallet_credited_amount' => 'integer', 'debt_offset_amount' => 'integer', 'unrecovered_amount' => 'integer', 'settled_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(User::class, 'beneficiary_user_id');
    }

    public function reversals(): HasMany
    {
        return $this->hasMany(DistributionCommissionReversal::class, 'commission_id');
    }
}
