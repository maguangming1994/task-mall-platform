<?php

namespace App\Modules\AiLab\Models;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AiLabCreditOrder extends Model
{
    public const STATUS_PENDING = 'pending_payment';

    public const STATUS_PAID = 'paid';

    public const STATUS_CREDITED = 'credited';

    public const STATUS_CANCELED = 'canceled';

    public const STATUS_REFUNDED = 'refunded';

    protected $fillable = [
        'public_id',
        'buyer_scope_type',
        'buyer_scope_id',
        'buyer_admin_id',
        'package_id',
        'package_code',
        'package_name',
        'price_cents',
        'credits',
        'bonus_credits',
        'total_credits',
        'status',
        'payment_method',
        'payment_reference',
        'remark',
        'operator_admin_id',
        'idempotency_key_hash',
        'paid_at',
        'credited_at',
        'canceled_at',
    ];

    protected function casts(): array
    {
        return [
            'buyer_admin_id' => 'integer',
            'buyer_scope_id' => 'integer',
            'package_id' => 'integer',
            'price_cents' => 'integer',
            'credits' => 'integer',
            'bonus_credits' => 'integer',
            'total_credits' => 'integer',
            'operator_admin_id' => 'integer',
            'paid_at' => 'datetime',
            'credited_at' => 'datetime',
            'canceled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->public_id ??= (string) Str::ulid());
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'buyer_admin_id');
    }

    public function buyerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_scope_id');
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(AiLabCreditPackage::class, 'package_id');
    }
}
