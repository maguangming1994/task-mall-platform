<?php

namespace App\Modules\Campus\Models;

use App\Modules\Admin\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegionAssignment extends Model
{
    protected $table = 'admin_user_region';

    protected $fillable = ['admin_user_id', 'level', 'province', 'city', 'district'];

    public function adminUser(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class);
    }

    public function label(): string
    {
        return implode(' / ', array_values(array_filter([
            $this->province,
            $this->level === 'province' ? null : $this->city,
            $this->level === 'district' ? $this->district : null,
        ], fn (?string $value) => $value !== null && $value !== '')));
    }
}
