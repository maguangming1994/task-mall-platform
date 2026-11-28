<?php

namespace App\Modules\Course\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseTutorProfile extends Model
{
    protected $fillable = [
        'user_id', 'campus_id', 'title', 'bio', 'tags', 'rating',
        'course_count', 'student_count', 'status',
    ];

    protected $casts = [
        'tags' => 'array',
        'rating' => 'float',
        'course_count' => 'integer',
        'student_count' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
