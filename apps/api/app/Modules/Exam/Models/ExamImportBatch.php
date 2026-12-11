<?php

namespace App\Modules\Exam\Models;

use App\Modules\Admin\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ExamImportBatch extends Model
{
    protected $fillable = [
        'public_id', 'original_filename', 'source_format', 'row_count', 'valid_count',
        'invalid_count', 'duplicate_count', 'errors', 'created_by_admin_id',
        'rolled_back_at', 'rolled_back_by_admin_id',
    ];

    protected $casts = [
        'row_count' => 'integer',
        'valid_count' => 'integer',
        'invalid_count' => 'integer',
        'duplicate_count' => 'integer',
        'errors' => 'array',
        'rolled_back_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(fn (ExamImportBatch $batch) => $batch->public_id ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** 本批次导入产生的试题（用于回滚）。 */
    public function questions(): HasMany
    {
        return $this->hasMany(ExamQuestion::class, 'import_batch_id');
    }

    public function rolledBackBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'rolled_back_by_admin_id');
    }
}
