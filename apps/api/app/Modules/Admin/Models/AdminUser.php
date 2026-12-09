<?php

namespace App\Modules\Admin\Models;

use App\Models\User;
use App\Modules\Campus\Models\Campus;
use App\Modules\Campus\Models\RegionAssignment;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;

class AdminUser extends Authenticatable
{
    protected $fillable = [
        'public_id',
        'user_id',
        'account',
        'display_name',
        'email',
        'password',
        'status',
        'is_service_account',
        'requires_mfa',
        'must_change_password',
        'last_login_at',
        'last_verified_at',
    ];

    protected $hidden = ['password'];

    protected static function booted(): void
    {
        static::creating(function (AdminUser $adminUser): void {
            $adminUser->public_id ??= (string) Str::ulid();
        });
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_service_account' => 'boolean',
            'requires_mfa' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
            'last_verified_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'admin_user_role');
    }

    /** 店长PC账号关联的平台用户（平台管理员为空）。 */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isStoreManager(): bool
    {
        return $this->roles()->where('code', 'store_manager')->exists();
    }

    public function campuses(): BelongsToMany
    {
        return $this->belongsToMany(Campus::class, 'admin_user_campus')
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    public function regionAssignments(): HasMany
    {
        return $this->hasMany(RegionAssignment::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(AdminSession::class);
    }

    /** 后台“常用收藏”页面，按收藏时间正序排列。 */
    public function pageFavorites(): HasMany
    {
        return $this->hasMany(AdminPageFavorite::class, 'admin_id')->orderBy('created_at');
    }

    public function mfaFactor(): HasOne
    {
        return $this->hasOne(AdminMfaFactor::class);
    }

    /**
     * 角色作用范围的合并结果：全局优先，其次区域，最后本校。
     */
    public function roleScope(): string
    {
        $scopes = $this->roles()->pluck('scope');
        if ($scopes->contains(Role::SCOPE_GLOBAL)) {
            return Role::SCOPE_GLOBAL;
        }
        if ($scopes->contains(Role::SCOPE_REGION)) {
            return Role::SCOPE_REGION;
        }
        if ($scopes->contains(Role::SCOPE_CAMPUS)) {
            return Role::SCOPE_CAMPUS;
        }

        return Role::SCOPE_GLOBAL;
    }

    public function hasGlobalRoleScope(): bool
    {
        return $this->roleScope() === Role::SCOPE_GLOBAL;
    }

    public function isScopedAdmin(): bool
    {
        return ! $this->hasGlobalRoleScope();
    }

    public function hasPermission(string $permission): bool
    {
        return $this->roles()
            ->whereHas('permissions', fn ($query) => $query->where('code', $permission))
            ->exists();
    }

    /**
     * @return array<int, string>
     */
    public function permissionCodes(): array
    {
        return $this->roles()
            ->with('permissions:id,code')
            ->get()
            ->flatMap(fn (Role $role) => $role->permissions->pluck('code'))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }
}
