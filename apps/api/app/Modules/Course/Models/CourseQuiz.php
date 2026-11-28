<?php

namespace App\Modules\Course\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CourseQuiz extends Model
{
    protected $fillable = ['lesson_id', 'pass_score', 'max_attempts', 'questions'];

    protected $casts = [
        'pass_score' => 'integer',
        'max_attempts' => 'integer',
        'questions' => 'array',
    ];

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(CourseLesson::class, 'lesson_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(CourseQuizAttempt::class, 'quiz_id');
    }
}
