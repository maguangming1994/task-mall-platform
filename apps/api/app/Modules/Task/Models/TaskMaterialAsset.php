<?php

namespace App\Modules\Task\Models;

use App\Modules\Media\Models\MediaAsset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class TaskMaterialAsset extends Model
{
    protected $fillable = ['public_id', 'task_material_set_id', 'slot_key', 'media_asset_id', 'sha256', 'phash', 'sort_order'];

    protected static function booted(): void
    {
        static::creating(fn (TaskMaterialAsset $model) => $model->public_id ??= (string) Str::ulid());
        static::updating(function (TaskMaterialAsset $asset): void {
            if ($asset->set()->whereHas('batch', fn ($query) => $query->whereNotNull('locked_at'))->exists()) {
                throw new \LogicException('Published task material assets are immutable.');
            }
        });
        static::deleting(function (TaskMaterialAsset $asset): void {
            if ($asset->set()->whereHas('batch', fn ($query) => $query->whereNotNull('locked_at'))->exists()) {
                throw new \LogicException('Published task material assets cannot be deleted.');
            }
        });
    }

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function set(): BelongsTo
    {
        return $this->belongsTo(TaskMaterialSet::class, 'task_material_set_id');
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
    }
}
