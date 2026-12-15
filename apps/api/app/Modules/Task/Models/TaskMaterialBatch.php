<?php

namespace App\Modules\Task\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class TaskMaterialBatch extends Model
{
    public const RELEASE_POLICIES = ['usage_based', 'always_release', 'always_void'];

    protected $fillable = ['public_id', 'name', 'slot_definitions', 'set_count', 'status', 'snapshot_hash', 'shuffle_seed', 'release_policy', 'task_id', 'task_version_id', 'created_by_admin_id', 'locked_at'];

    protected static function booted(): void
    {
        static::creating(fn (TaskMaterialBatch $model) => $model->public_id ??= (string) Str::ulid());
        static::updating(function (TaskMaterialBatch $batch): void {
            if ($batch->getOriginal('locked_at') !== null && $batch->isDirty(['name', 'slot_definitions', 'set_count', 'snapshot_hash', 'shuffle_seed', 'release_policy'])) {
                throw new \LogicException('Published task material batch snapshot is immutable.');
            }
        });
        static::deleting(function (TaskMaterialBatch $batch): void {
            if ($batch->locked_at !== null) {
                throw new \LogicException('Published task material batches cannot be deleted.');
            }
        });
    }

    protected function casts(): array
    {
        return ['slot_definitions' => 'array', 'set_count' => 'integer', 'locked_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function sets(): HasMany
    {
        return $this->hasMany(TaskMaterialSet::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(TaskVersion::class, 'task_version_id');
    }
}
