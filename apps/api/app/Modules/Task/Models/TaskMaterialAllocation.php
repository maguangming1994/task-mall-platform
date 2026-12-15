<?php

namespace App\Modules\Task\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskMaterialAllocation extends Model
{
    protected $fillable = ['task_material_set_id', 'task_claim_id', 'user_id', 'status', 'allocated_at', 'released_at', 'release_trigger'];

    protected function casts(): array
    {
        return ['allocated_at' => 'datetime', 'released_at' => 'datetime'];
    }

    public function set(): BelongsTo
    {
        return $this->belongsTo(TaskMaterialSet::class, 'task_material_set_id');
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(TaskClaim::class, 'task_claim_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
