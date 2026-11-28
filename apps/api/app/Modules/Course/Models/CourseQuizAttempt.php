<?php

namespace App\Modules\Course\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseQuizAttempt extends Model
{
    protected $fillable = [
        'quiz_id', 'enrollment_id', 'user_id', 'score', 'status', 'answers', 'submitted_at',
    ];

    protected $casts = [
        'score' => 'integer',
        'answers' => 'array',
        'submitted_at' => 'datetime',
    ];

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(CourseQuiz::class, 'quiz_id');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(CourseEnrollment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
