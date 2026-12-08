<?php

namespace App\Modules\Store\Models;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Campus\Models\Campus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Str;

class CateringCompany extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'public_id', 'name', 'campus_id', 'contact_name', 'contact_phone',
        'license_no', 'license_expire_at', 'status', 'created_by_admin_id',
    ];

    protected $attributes = ['status' => self::STATUS_ACTIVE];

    protected static function booted(): void
    {
        static::creating(fn (self $company) => $company->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'license_expire_at' => 'date',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_id');
    }

    public function stores(): HasMany
    {
        return $this->hasMany(Store::class);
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
