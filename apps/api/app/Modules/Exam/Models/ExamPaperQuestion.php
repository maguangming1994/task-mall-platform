<?php

namespace App\Modules\Exam\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamPaperQuestion extends Model
{
    protected $fillable = ['paper_id', 'question_id', 'score', 'sort_order'];

    protected $casts = [
        'paper_id' => 'integer',
        'question_id' => 'integer',
        'score' => 'integer',
        'sort_order' => 'integer',
    ];

    public function paper(): BelongsTo
    {
        return $this->belongsTo(ExamPaper::class, 'paper_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(ExamQuestion::class, 'question_id');
    }
}
