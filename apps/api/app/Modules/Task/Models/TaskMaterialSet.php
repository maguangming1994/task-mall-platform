<?php

namespace App\Modules\Task\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class TaskMaterialSet extends Model
{
    /** 可分配 */
    public const STATUS_AVAILABLE = 'available';

    /** 已被某次领取占用 */
    public const STATUS_ALLOCATED = 'allocated';

    /** 已随通过审核的提交用完 */
    public const STATUS_USED = 'used';

    /** 已作废，图片不可再次发放 */
    public const STATUS_VOID = 'void';

    /** 槽位缺失的无效组，不参与分配 */
    public const STATUS_INVALID = 'invalid';

    protected $fillable = ['public_id', 'task_material_batch_id', 'set_no', 'status', 'dispatch_rank', 'allocated_task_claim_id', 'allocated_user_id', 'allocated_at', 'first_viewed_at', 'release_count', 'last_released_at'];

    protected static function booted(): void
    {
        static::creating(fn (TaskMaterialSet $model) => $model->public_id ??= (string) Str::ulid());
        static::updating(function (TaskMaterialSet $set): void {
            if ($set->batch()->whereNotNull('locked_at')->exists() && $set->isDirty(['set_no', 'dispatch_rank'])) {
                throw new \LogicException('Published task material set order is immutable.');
            }
        });
        static::deleting(function (TaskMaterialSet $set): void {
            if ($set->batch()->whereNotNull('locked_at')->exists()) {
                throw new \LogicException('Published task material sets cannot be deleted.');
            }
        });
    }

    protected function casts(): array
    {
        return ['set_no' => 'integer', 'dispatch_rank' => 'integer', 'release_count' => 'integer', 'allocated_at' => 'datetime', 'first_viewed_at' => 'datetime', 'last_released_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(TaskMaterialBatch::class, 'task_material_batch_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(TaskMaterialAsset::class)->orderBy('sort_order');
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(TaskClaim::class, 'allocated_task_claim_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'allocated_user_id');
    }
}
