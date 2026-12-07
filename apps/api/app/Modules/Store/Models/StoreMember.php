<?php

namespace App\Modules\Store\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class StoreMember extends Model
{
    public const ROLE_OWNER = 'owner';

    public const ROLE_MANAGER = 'manager';

    public const ROLE_STAFF = 'staff';

    public const ROLE_CASHIER = 'cashier';

    public const ROLE_FINANCE = 'finance';

    protected $fillable = ['public_id', 'store_id', 'user_id', 'role', 'status', 'joined_at'];

    protected $attributes = ['role' => self::ROLE_STAFF, 'status' => 'active'];

    protected static function booted(): void
    {
        static::creating(function (self $member): void {
            $member->public_id ??= (string) Str::ulid();
            $member->joined_at ??= now();
        });
    }

    protected function casts(): array
    {
        return ['joined_at' => 'datetime'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** 细粒度权限：store 资料/商品/成员，order 履约与核销，product 商品查看，finance 结算与售后。 */
    public function can(string $ability): bool
    {
        return match ($this->role) {
            self::ROLE_OWNER, self::ROLE_MANAGER => true,
            self::ROLE_FINANCE => $ability === 'finance',
            self::ROLE_CASHIER => $ability === 'order',
            default => in_array($ability, ['order', 'product'], true),
        };
    }

    public function canManage(): bool
    {
        return $this->can('store');
    }
}
