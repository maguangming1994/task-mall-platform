<?php

namespace App\Modules\CardKey\Models;

use App\Modules\Store\Models\Store;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CardKeyStock extends Model
{
    public const OWNER_PLATFORM = 'platform';

    public const OWNER_STORE = 'store';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_DISABLED = 'disabled';

    protected $fillable = [
        'public_id', 'owner_type', 'store_id', 'product_sku_id', 'store_product_sku_id',
        'scope_key', 'name', 'status', 'total_count', 'available_count', 'sold_count',
        'voided_count', 'last_imported_at',
    ];

    protected $attributes = ['status' => self::STATUS_ACTIVE, 'total_count' => 0, 'available_count' => 0, 'sold_count' => 0, 'voided_count' => 0];

    protected static function booted(): void
    {
        static::creating(fn (self $stock) => $stock->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'total_count' => 'integer',
            'available_count' => 'integer',
            'sold_count' => 'integer',
            'voided_count' => 'integer',
            'last_imported_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function batches(): HasMany
    {
        return $this->hasMany(CardKeyBatch::class)->latest('id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CardKeyItem::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function isPlatform(): bool
    {
        return $this->owner_type === self::OWNER_PLATFORM;
    }
}
