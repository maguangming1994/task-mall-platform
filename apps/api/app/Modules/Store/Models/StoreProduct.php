<?php

namespace App\Modules\Store\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class StoreProduct extends Model
{
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ON_SALE = 'on_sale';

    public const STATUS_OFF_SHELF = 'off_shelf';

    protected $fillable = [
        'public_id', 'store_id', 'store_category_id', 'campus_id', 'cloud_product_public_id', 'name', 'subtitle',
        'unit', 'package_fee_amount', 'tags', 'attributes', 'toppings', 'product_type', 'external_code',
        'original_price_amount', 'member_price_amount', 'purchase_price_amount', 'markup_amount', 'is_hot',
        'description', 'cover_url', 'gallery_images', 'status', 'admin_off_shelf_reason',
        'published_at', 'off_shelf_at', 'lock_version', 'created_by_user_id',
        'distribution_l1_bps', 'distribution_l2_bps', 'sold_count', 'sort_weight',
    ];

    protected $attributes = ['status' => self::STATUS_DRAFT, 'lock_version' => 1];

    protected static function booted(): void
    {
        static::creating(fn (self $product) => $product->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'gallery_images' => 'array',
            'tags' => 'array',
            'attributes' => 'array',
            'toppings' => 'array',
            'package_fee_amount' => 'integer',
            'product_type' => 'integer',
            'original_price_amount' => 'integer',
            'member_price_amount' => 'integer',
            'purchase_price_amount' => 'integer',
            'markup_amount' => 'integer',
            'is_hot' => 'boolean',
            'lock_version' => 'integer',
            'distribution_l1_bps' => 'integer',
            'distribution_l2_bps' => 'integer',
            'sold_count' => 'integer',
            'sort_weight' => 'integer',
            'published_at' => 'datetime',
            'off_shelf_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /**
     * 会员价为全员促销价：为正且低于 SKU 基准价时替换成交价，否则按 SKU 基准价成交。
     */
    public function salePriceAmount(int $skuCashAmount): int
    {
        $member = (int) $this->member_price_amount;

        return $member > 0 && $member < $skuCashAmount ? $member : $skuCashAmount;
    }

    public function displayCover(): ?string
    {
        return $this->cover_url ?: ($this->gallery_images[0] ?? null);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(StoreCategory::class, 'store_category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function skus(): HasMany
    {
        return $this->hasMany(StoreProductSku::class)->orderBy('sort_order')->orderBy('id');
    }
}
