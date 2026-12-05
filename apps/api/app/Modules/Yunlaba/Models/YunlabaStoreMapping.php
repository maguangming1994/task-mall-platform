<?php

namespace App\Modules\Yunlaba\Models;

use App\Models\User;
use App\Modules\Campus\Models\Campus;
use App\Modules\Store\Models\Store;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class YunlabaStoreMapping extends Model
{
    public const KIND_STORE = 'store';

    public const KIND_CAMPUS = 'campus';

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_REVOKED = 'revoked';

    protected $fillable = [
        'public_id', 'kind', 'store_id', 'campus_id', 'source', 'uuid',
        'external_shop_id', 'status', 'authorized_by_user_id', 'authorized_at', 'payload',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $mapping) => $mapping->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'authorized_at' => 'datetime',
            'payload' => 'array',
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

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function authorizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by_user_id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(YunlabaDelivery::class, 'mapping_id');
    }
}
