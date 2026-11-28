<?php

namespace App\Modules\Product\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CloudProductSku extends Model
{
    protected $fillable = [
        'public_id', 'cloud_product_id', 'name', 'specs', 'image_url',
        'fulfillment_type', 'weight_grams', 'suggested_cash_amount', 'status', 'sort_order',
    ];

    protected $attributes = ['status' => 'active', 'sort_order' => 0, 'fulfillment_type' => 'logistics', 'suggested_cash_amount' => 0];

    protected static function booted(): void
    {
        static::creating(fn (self $sku) => $sku->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'specs' => 'array',
            'weight_grams' => 'integer',
            'suggested_cash_amount' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(CloudProduct::class, 'cloud_product_id');
    }
}
