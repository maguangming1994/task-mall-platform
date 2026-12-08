<?php

namespace App\Modules\Admin\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Role extends Model
{
    public const SCOPE_GLOBAL = 'global';

    public const SCOPE_CAMPUS = 'campus';

    public const SCOPE_REGION = 'region';

    protected $fillable = ['code', 'name', 'description', 'system_role', 'scope'];

    protected function casts(): array
    {
        return ['system_role' => 'boolean'];
    }

    public function adminUsers(): BelongsToMany
    {
        return $this->belongsToMany(AdminUser::class, 'admin_user_role');
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'permission_role');
    }
}
