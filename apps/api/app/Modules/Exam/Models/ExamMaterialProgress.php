<?php

namespace App\Modules\Exam\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamMaterialProgress extends Model
{
    protected $fillable = [
        'material_id', 'user_id', 'position_seconds', 'duration_seconds',
        'scroll_percent', 'dwell_seconds', 'completed_at',
    ];

    protected $casts = [
        'position_seconds' => 'integer',
        'duration_seconds' => 'integer',
        'scroll_percent' => 'integer',
        'dwell_seconds' => 'integer',
        'completed_at' => 'datetime',
    ];

    public function material(): BelongsTo
    {
        return $this->belongsTo(ExamMaterial::class, 'material_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
