<?php

namespace App\Modules\Course\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CourseLesson extends Model
{
    public const TYPE_VIDEO = 'video';

    public const TYPE_ARTICLE = 'article';

    public const TYPE_QUIZ = 'quiz';

    protected $fillable = [
        'chapter_id', 'type', 'title', 'media_url', 'duration_seconds', 'content',
        'sort_order', 'is_trial',
    ];

    protected $casts = [
        'duration_seconds' => 'integer',
        'sort_order' => 'integer',
        'is_trial' => 'boolean',
    ];

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(CourseChapter::class);
    }

    public function quiz(): HasOne
    {
        return $this->hasOne(CourseQuiz::class, 'lesson_id');
    }
}
