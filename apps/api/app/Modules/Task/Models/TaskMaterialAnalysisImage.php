<?php

namespace App\Modules\Task\Models;

use App\Modules\Media\Models\MediaAsset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** 待分类的单张素材图片。 */
class TaskMaterialAnalysisImage extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_CLASSIFIED = 'classified';

    public const STATUS_IGNORED = 'ignored';

    public const STATUS_DUPLICATE = 'duplicate';

    protected $fillable = ['public_id', 'task_material_analysis_job_id', 'media_asset_id', 'original_name', 'sha256', 'phash', 'label', 'confidence', 'reason', 'status', 'sort_order'];

    protected static function booted(): void
    {
        static::creating(fn (TaskMaterialAnalysisImage $model) => $model->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return ['confidence' => 'float', 'sort_order' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(TaskMaterialAnalysisJob::class, 'task_material_analysis_job_id');
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
    }
}
