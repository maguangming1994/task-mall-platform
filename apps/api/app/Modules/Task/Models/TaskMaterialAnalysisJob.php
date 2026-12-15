<?php

namespace App\Modules\Task\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** 素材包分析任务：一次导入的原始图片集合与 AI 分类进度。 */
class TaskMaterialAnalysisJob extends Model
{
    public const STATUS_READY = 'ready';

    public const STATUS_ANALYZED = 'analyzed';

    public const STATUS_APPLIED = 'applied';

    public const STATUS_FAILED = 'failed';

    protected $fillable = ['public_id', 'name', 'source_type', 'source_url', 'extract_code', 'status', 'total_images', 'analyzed_images', 'error_message', 'release_policy', 'task_material_batch_id', 'created_by_admin_id'];

    protected static function booted(): void
    {
        static::creating(fn (TaskMaterialAnalysisJob $model) => $model->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return ['total_images' => 'integer', 'analyzed_images' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function images(): HasMany
    {
        return $this->hasMany(TaskMaterialAnalysisImage::class)->orderBy('sort_order');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(TaskMaterialBatch::class, 'task_material_batch_id');
    }
}
