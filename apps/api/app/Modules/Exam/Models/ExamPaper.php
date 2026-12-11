<?php

namespace App\Modules\Exam\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ExamPaper extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = [
        'public_id', 'title', 'description', 'pass_score', 'max_attempts',
        'duration_minutes', 'total_score', 'status', 'created_by_admin_id',
    ];

    protected $casts = [
        'pass_score' => 'integer',
        'max_attempts' => 'integer',
        'duration_minutes' => 'integer',
        'total_score' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(fn (ExamPaper $paper) => $paper->public_id ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function questions(): HasMany
    {
        return $this->hasMany(ExamPaperQuestion::class, 'paper_id')->orderBy('sort_order');
    }

    public function requirements(): HasMany
    {
        return $this->hasMany(ExamRequirement::class, 'paper_id');
    }
}
