<?php

namespace App\Modules\Exam\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ExamAttempt extends Model
{
    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_PASSED = 'passed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'public_id', 'paper_id', 'requirement_id', 'user_id', 'status', 'score',
        'earned_points', 'total_points', 'pass_score', 'answers', 'paper_snapshot', 'detail', 'started_at',
        'expires_at', 'submitted_at', 'ip',
    ];

    protected $casts = [
        'score' => 'integer',
        'earned_points' => 'integer',
        'total_points' => 'integer',
        'pass_score' => 'integer',
        'answers' => 'array',
        'paper_snapshot' => 'array',
        'detail' => 'array',
        'started_at' => 'datetime',
        'expires_at' => 'datetime',
        'submitted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(fn (ExamAttempt $attempt) => $attempt->public_id ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function paper(): BelongsTo
    {
        return $this->belongsTo(ExamPaper::class, 'paper_id');
    }

    public function requirement(): BelongsTo
    {
        return $this->belongsTo(ExamRequirement::class, 'requirement_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
