<?php

namespace App\Modules\Exam\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ExamQuestion extends Model
{
    public const TYPE_SINGLE = 'single';

    public const TYPE_JUDGE = 'judge';

    public const TYPE_FILL = 'fill';

    protected $fillable = [
        'public_id', 'type', 'stem', 'options', 'answer', 'analysis', 'category',
        'status', 'content_hash', 'created_by_admin_id', 'import_batch_id',
    ];

    protected $casts = [
        'options' => 'array',
        'answer' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(fn (ExamQuestion $question) => $question->public_id ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(ExamImportBatch::class, 'import_batch_id');
    }

    public function paperQuestions(): HasMany
    {
        return $this->hasMany(ExamPaperQuestion::class, 'question_id');
    }

    public function scopeActive(Builder $builder): Builder
    {
        return $builder->where('status', 'active');
    }
}
