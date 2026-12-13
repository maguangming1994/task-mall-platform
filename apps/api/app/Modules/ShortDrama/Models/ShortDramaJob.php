<?php

namespace App\Modules\ShortDrama\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShortDramaJob extends ShortDramaModel
{
    protected $fillable = [
        'public_id', 'project_id', 'tenant_id', 'stage', 'status', 'progress',
        'attempt', 'max_attempts', 'provider', 'provider_model', 'provider_task_id',
        'payload', 'result', 'error_message', 'deadline_at', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'progress' => 'integer',
            'attempt' => 'integer',
            'max_attempts' => 'integer',
            'payload' => 'array',
            'result' => 'array',
            'deadline_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ShortDramaProject::class, 'project_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(ShortDramaTenant::class, 'tenant_id');
    }

    public function ledgers(): HasMany
    {
        return $this->hasMany(ShortDramaLedger::class, 'job_id');
    }
}
