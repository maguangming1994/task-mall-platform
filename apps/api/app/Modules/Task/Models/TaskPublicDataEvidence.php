<?php

namespace App\Modules\Task\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class TaskPublicDataEvidence extends Model
{
    // evidence 在 Laravel 复数化里是不可数名词，默认表名会少一个 s，与迁移建的表不一致。
    protected $table = 'task_public_data_evidences';

    protected $fillable = [
        'public_id', 'task_submission_id', 'original_url', 'normalized_url', 'note_id', 'screenshot_file_id',
        'threshold_snapshot', 'link_status', 'link_metrics', 'link_raw_metrics', 'link_error',
        'collector_agent_id', 'link_lease_token', 'link_leased_until', 'link_attempts',
        'link_started_at', 'link_finished_at', 'ocr_status', 'ocr_metrics', 'ocr_raw_metrics', 'ocr_error',
        'ocr_text', 'ocr_started_at', 'ocr_finished_at', 'source_state', 'comparisons', 'warning_count', 'compared_at',
    ];

    protected static function booted(): void
    {
        static::creating(fn (TaskPublicDataEvidence $model) => $model->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'threshold_snapshot' => 'array', 'link_metrics' => 'array', 'link_raw_metrics' => 'array',
            'ocr_metrics' => 'array', 'ocr_raw_metrics' => 'array', 'comparisons' => 'array',
            'warning_count' => 'integer', 'link_started_at' => 'datetime', 'link_finished_at' => 'datetime',
            'link_leased_until' => 'datetime', 'link_attempts' => 'integer',
            'ocr_started_at' => 'datetime', 'ocr_finished_at' => 'datetime', 'compared_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(TaskSubmission::class, 'task_submission_id');
    }
}
