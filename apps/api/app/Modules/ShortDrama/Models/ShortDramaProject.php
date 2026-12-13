<?php

namespace App\Modules\ShortDrama\Models;

use App\Modules\Admin\Models\AdminUser;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ShortDramaProject extends ShortDramaModel
{
    public const ACTIVE_STATUSES = ['queued', 'generating', 'pending_review'];

    public const TERMINAL_STATUSES = ['completed', 'failed', 'cancelled', 'rejected'];

    protected $fillable = [
        'public_id', 'tenant_id', 'title', 'story', 'source_path', 'source_name',
        'creation_type', 'target_platform', 'style', 'ratio', 'episodes',
        'episode_duration', 'voice_mode', 'video_model', 'subtitle_mode', 'status',
        'progress', 'estimated_credits', 'actual_credits', 'output_url', 'error_message',
        'review_note', 'spec', 'created_by_admin_id', 'submitted_at', 'finished_at', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'episodes' => 'integer',
            'episode_duration' => 'integer',
            'progress' => 'integer',
            'estimated_credits' => 'integer',
            'actual_credits' => 'integer',
            'spec' => 'array',
            'submitted_at' => 'datetime',
            'finished_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(ShortDramaTenant::class, 'tenant_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_id');
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(ShortDramaJob::class, 'project_id');
    }

    public function ledgers(): HasMany
    {
        return $this->hasMany(ShortDramaLedger::class, 'project_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ShortDramaReview::class, 'project_id');
    }

    public function latestReview(): HasOne
    {
        return $this->hasOne(ShortDramaReview::class, 'project_id')->latestOfMany();
    }
}
