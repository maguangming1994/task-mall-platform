<?php

namespace App\Modules\Product\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * 云商品库：平台统一维护的商品资料模板，门店导入后生成独立的门店商品快照。
 */
class CloudProduct extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = [
        'public_id', 'name', 'subtitle', 'description', 'category', 'cover_url',
        'gallery_images', 'status', 'sort_weight', 'lock_version',
        'created_by_admin_id', 'published_at', 'archived_at',
    ];

    protected $attributes = ['status' => self::STATUS_DRAFT, 'sort_weight' => 0, 'lock_version' => 1];

    protected static function booted(): void
    {
        static::creating(fn (self $product) => $product->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'gallery_images' => 'array',
            'sort_weight' => 'integer',
            'lock_version' => 'integer',
            'published_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function skus(): HasMany
    {
        return $this->hasMany(CloudProductSku::class)->orderBy('sort_order')->orderBy('id');
    }
}
