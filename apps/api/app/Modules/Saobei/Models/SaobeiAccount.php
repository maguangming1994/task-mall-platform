<?php

namespace App\Modules\Saobei\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class SaobeiAccount extends Model
{
    public const OWNER_PLATFORM = 'platform';

    public const OWNER_STORE = 'store';

    public const OWNER_USER = 'user';

    protected $fillable = [
        'public_id', 'owner_type', 'owner_id', 'cbk_account_no', 'account_name',
        'channel', 'status', 'bound_by_admin_id', 'verified_at', 'remark',
    ];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            if ($model->getAttribute('public_id') === null) {
                $model->setAttribute('public_id', (string) Str::ulid());
            }
        });
    }

    public static function activeFor(string $ownerType, ?int $ownerId): ?self
    {
        return self::query()
            ->where('owner_type', $ownerType)
            ->where('owner_id', $ownerId)
            ->where('status', 'active')
            ->first();
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
