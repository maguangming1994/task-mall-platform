<?php

namespace App\Modules\Store\Models;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class StoreReview extends Model
{
    public const STATUS_VISIBLE = 'visible';

    public const STATUS_HIDDEN = 'hidden';

    protected $fillable = [
        'public_id', 'store_id', 'order_id', 'order_item_id', 'user_id', 'rating',
        'content', 'images', 'is_anonymous', 'status', 'reply_content', 'replied_at',
        'replied_by_admin_id', 'replied_by_user_id',
    ];

    protected $attributes = ['status' => self::STATUS_VISIBLE, 'is_anonymous' => false];

    protected static function booted(): void
    {
        static::creating(fn (self $review) => $review->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'images' => 'array',
            'is_anonymous' => 'boolean',
            'replied_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function repliedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'replied_by_admin_id');
    }
}
