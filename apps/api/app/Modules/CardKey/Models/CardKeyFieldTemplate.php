<?php

namespace App\Modules\CardKey\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CardKeyFieldTemplate extends Model
{
    protected $fillable = [
        'public_id', 'owner_type', 'store_id', 'product_sku_id', 'store_product_sku_id',
        'field_key', 'field_label', 'is_sensitive', 'include_in_copy_all', 'sort_order',
    ];

    protected $attributes = ['owner_type' => CardKeyStock::OWNER_PLATFORM, 'is_sensitive' => false, 'include_in_copy_all' => true, 'sort_order' => 0];

    protected static function booted(): void
    {
        static::creating(fn (self $field) => $field->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return ['is_sensitive' => 'boolean', 'include_in_copy_all' => 'boolean', 'sort_order' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
