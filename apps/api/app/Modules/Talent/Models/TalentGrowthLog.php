<?php

namespace App\Modules\Talent\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TalentGrowthLog extends Model
{
    protected $fillable = [
        'talent_profile_id', 'task_claim_id', 'task_submission_id', 'source_type', 'source_id',
        'accepted_task_delta', 'play_count_delta', 'view_count_delta', 'score_delta',
        'growth_score_after', 'level_code_before', 'level_code_after', 'remark',
    ];

    protected $casts = [
        'accepted_task_delta' => 'integer',
        'play_count_delta' => 'integer',
        'view_count_delta' => 'integer',
        'score_delta' => 'integer',
        'growth_score_after' => 'integer',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(TalentProfile::class, 'talent_profile_id');
    }
}
