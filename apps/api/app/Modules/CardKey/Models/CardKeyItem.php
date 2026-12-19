<?php

namespace App\Modules\CardKey\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CardKeyItem extends Model
{
    public const STATUS_AVAILABLE = 'available';

    public const STATUS_SOLD = 'sold';

    public const STATUS_VOIDED = 'voided';

    protected $fillable = [
        'public_id', 'card_key_stock_id', 'card_key_batch_id', 'fingerprint_hash', 'payload',
        'masked_preview', 'status', 'order_id', 'order_item_id', 'sold_at', 'voided_at', 'void_reason',
    ];

    protected $attributes = ['status' => self::STATUS_AVAILABLE];

    protected static function booted(): void
    {
        static::creating(fn (self $item) => $item->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return ['sold_at' => 'datetime', 'voided_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function stock(): BelongsTo
    {
        return $this->belongsTo(CardKeyStock::class, 'card_key_stock_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(CardKeyBatch::class, 'card_key_batch_id');
    }
}
