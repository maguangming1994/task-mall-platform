<?php

namespace App\Modules\ShortDrama\Models;

use App\Modules\Admin\Models\AdminUser;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShortDramaReview extends ShortDramaModel
{
    protected $fillable = [
        'public_id', 'project_id', 'tenant_id', 'target_type', 'status',
        'risk_level', 'note', 'reviewer_admin_id', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ShortDramaProject::class, 'project_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(ShortDramaTenant::class, 'tenant_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'reviewer_admin_id');
    }
}
