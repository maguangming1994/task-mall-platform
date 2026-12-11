<?php

namespace App\Modules\Exam\Models;

use App\Modules\Course\Models\Course;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ExamRequirement extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_DISABLED = 'disabled';

    public const MATERIAL_MODE_COURSE = 'course';

    public const MATERIAL_MODE_CUSTOM = 'custom';

    public const MATERIAL_MODE_MIXED = 'mixed';

    protected $fillable = [
        'public_id', 'category', 'campus_id', 'title', 'description', 'paper_id', 'course_id',
        'material_mode', 'require_materials', 'validity_days', 'status', 'sort_order',
        'created_by_admin_id',
    ];

    protected $casts = [
        'require_materials' => 'boolean',
        'validity_days' => 'integer',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(fn (ExamRequirement $requirement) => $requirement->public_id ??= (string) Str::ulid());
        // 数据库唯一约束落在 (category, campus_key) 上：MySQL 的唯一索引认为多个 NULL 互不相同，
        // 区域级规则（campus_id 为空）必须落成 0 才能被唯一约束拦住。
        static::saving(fn (ExamRequirement $requirement) => $requirement->campus_key = (int) ($requirement->campus_id ?? 0));
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function paper(): BelongsTo
    {
        return $this->belongsTo(ExamPaper::class, 'paper_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(ExamMaterial::class, 'requirement_id')->orderBy('sort_order');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ExamAttempt::class, 'requirement_id');
    }

    public function qualifications(): HasMany
    {
        return $this->hasMany(ExamQualification::class, 'requirement_id');
    }

    /** 仅统计当前仍然有效的资格：已过期或已撤销的不算通过。 */
    public function validQualifications(): HasMany
    {
        return $this->qualifications()
            ->where('status', ExamQualification::STATUS_VALID)
            ->where(function ($query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });
    }
}
