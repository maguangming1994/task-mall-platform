<?php

namespace App\Modules\ShortDrama\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShortDramaLedger extends ShortDramaModel
{
    protected $fillable = [
        'public_id', 'tenant_id', 'project_id', 'job_id', 'type', 'credits', 'status', 'note',
    ];

    protected function casts(): array
    {
        return ['credits' => 'integer'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(ShortDramaTenant::class, 'tenant_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ShortDramaProject::class, 'project_id');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(ShortDramaJob::class, 'job_id');
    }
}
