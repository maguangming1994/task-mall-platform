<?php

namespace App\Modules\Task\Models;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class TaskUserBlacklist extends Model
{
    /**
     * active_dimension 是「同一用户同一维度只能有一条生效限制」的唯一键辅助列。
     * 生效记录写维度值，撤销/失效记录写 NULL（MySQL 与 SQLite 的唯一索引都允许多个 NULL）。
     */
    public const ACTIVE_DIMENSION_TASK = 'task';

    protected $fillable = ['public_id', 'user_id', 'status', 'reason', 'created_by_admin_id', 'revoked_by_admin_id', 'revoked_reason', 'starts_at', 'ends_at', 'revoked_at'];

    protected static function booted(): void
    {
        static::creating(fn (TaskUserBlacklist $model) => $model->public_id ??= (string) Str::ulid());
        static::saving(fn (TaskUserBlacklist $model) => $model->active_dimension = $model->status === 'active' && $model->revoked_at === null
            ? self::ACTIVE_DIMENSION_TASK
            : null);
    }

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_id');
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'revoked_by_admin_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active')
            ->where(fn (Builder $builder) => $builder->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $builder) => $builder->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }
}
