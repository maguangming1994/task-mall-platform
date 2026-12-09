<?php

namespace App\Modules\AiLab\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AiLabReview extends Model
{
    protected $fillable = [
        'public_id',
        'task_id',
        'asset_id',
        'status',
        'risk_level',
        'rule_hits',
        'reviewer_admin_id',
        'decision_reason',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'task_id' => 'integer',
            'asset_id' => 'integer',
            'rule_hits' => 'array',
            'reviewer_admin_id' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->public_id ??= (string) Str::ulid());
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(AiLabTask::class, 'task_id');
    }
}
