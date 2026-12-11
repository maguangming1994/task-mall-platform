<?php

namespace App\Modules\Exam\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ExamMaterial extends Model
{
    public const TYPE_COURSE_LESSON = 'course_lesson';

    public const TYPE_ARTICLE = 'article';

    protected $fillable = [
        'public_id', 'requirement_id', 'type', 'course_lesson_id', 'title', 'content',
        'media_url', 'cover_url', 'duration_seconds', 'sort_order',
    ];

    protected $casts = [
        'course_lesson_id' => 'integer',
        'duration_seconds' => 'integer',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(fn (ExamMaterial $material) => $material->public_id ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function requirement(): BelongsTo
    {
        return $this->belongsTo(ExamRequirement::class, 'requirement_id');
    }

    public function progresses(): HasMany
    {
        return $this->hasMany(ExamMaterialProgress::class, 'material_id');
    }
}
