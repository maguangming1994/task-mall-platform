<?php

namespace App\Modules\CardKey\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CardKeyBatch extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_REVOKED = 'revoked';

    public const SOURCE_EXCEL = 'excel';

    public const SOURCE_TEXT = 'text';

    protected $fillable = [
        'public_id', 'card_key_stock_id', 'batch_no', 'source_type', 'source_name', 'field_names',
        'total_count', 'available_count', 'sold_count', 'voided_count', 'status',
        'imported_by_type', 'imported_by_id', 'imported_by_name',
        'revoked_by_id', 'revoked_by_name', 'revoked_at', 'note',
    ];

    protected $attributes = ['status' => self::STATUS_ACTIVE, 'total_count' => 0, 'available_count' => 0, 'sold_count' => 0, 'voided_count' => 0];

    protected static function booted(): void
    {
        static::creating(fn (self $batch) => $batch->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'field_names' => 'array',
            'total_count' => 'integer',
            'available_count' => 'integer',
            'sold_count' => 'integer',
            'voided_count' => 'integer',
            'revoked_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function stock(): BelongsTo
    {
        return $this->belongsTo(CardKeyStock::class, 'card_key_stock_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CardKeyItem::class);
    }
}
