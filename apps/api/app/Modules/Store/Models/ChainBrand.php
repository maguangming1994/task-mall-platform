<?php

namespace App\Modules\Store\Models;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Str;

class ChainBrand extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'public_id', 'name', 'logo_url', 'description', 'contact_name', 'contact_phone',
        'status', 'commission_rate_bps', 'template_store_id', 'owner_user_id', 'created_by_admin_id',
    ];

    protected $attributes = ['status' => self::STATUS_ACTIVE];

    protected static function booted(): void
    {
        static::creating(fn (self $brand) => $brand->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'commission_rate_bps' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function templateStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'template_store_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_id');
    }

    public function stores(): HasMany
    {
        return $this->hasMany(Store::class);
    }

    public function cloneLogs(): HasMany
    {
        return $this->hasMany(StoreCloneLog::class)->latest('id');
    }

    public function settlements(): HasManyThrough
    {
        return $this->hasManyThrough(StoreSettlement::class, Store::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
