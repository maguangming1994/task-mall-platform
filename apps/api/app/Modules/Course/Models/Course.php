<?php

namespace App\Modules\Course\Models;

use App\Models\User;
use App\Modules\Campus\Models\Concerns\BelongsToCampus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Course extends Model
{
    use BelongsToCampus;
    use SoftDeletes;

    public const TYPE_VIDEO = 'video';

    public const TYPE_COLUMN = 'column';

    public const SALE_FREE = 'free';

    public const SALE_POINTS = 'points';

    public const SALE_CASH = 'cash';

    public const ACCESS_FREE = 'free';

    public const ACCESS_PAID = 'paid';

    public const ACCESS_PERMISSION = 'permission';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_ARCHIVED = 'archived';

    public const VISIBLE_CAMPUS = 'campus';

    public const VISIBLE_ALL = 'all';

    protected $fillable = [
        'public_id', 'campus_id', 'tutor_id', 'category_id', 'type', 'title', 'subtitle',
        'cover', 'intro', 'sale_type', 'access_type', 'access_rules', 'price_cents',
        'original_price_cents', 'points_price', 'visible_scope', 'status', 'reject_reason',
        'rating', 'student_count', 'lesson_count', 'published_at',
    ];

    protected $casts = [
        'access_rules' => 'array',
        'price_cents' => 'integer',
        'original_price_cents' => 'integer',
        'points_price' => 'integer',
        'rating' => 'float',
        'student_count' => 'integer',
        'lesson_count' => 'integer',
        'published_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            $model->public_id ??= (string) Str::ulid();

            // 未显式指定课程类型时按售卖方式推导，避免收费课程被误判为免费课程。
            if ($model->access_type === null) {
                $model->access_type = in_array($model->sale_type, [self::SALE_POINTS, self::SALE_CASH], true)
                    ? self::ACCESS_PAID
                    : self::ACCESS_FREE;
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /**
     * 课程默认按所属校区隔离；visible_scope=all 的课程允许跨校区可见。
     */
    public function applyCampusScope(Builder $builder, ?int $campusId): void
    {
        if ($campusId === null) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where(function (Builder $query) use ($campusId): void {
            $query->where($query->qualifyColumn('campus_id'), $campusId)
                ->orWhere($query->qualifyColumn('visible_scope'), self::VISIBLE_ALL);
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CourseCategory::class, 'category_id');
    }

    public function tutor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tutor_id');
    }

    public function chapters(): HasMany
    {
        return $this->hasMany(CourseChapter::class)->orderBy('sort_order')->orderBy('id');
    }

    public function lessons(): HasManyThrough
    {
        return $this->hasManyThrough(CourseLesson::class, CourseChapter::class, 'course_id', 'chapter_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(CourseEnrollment::class);
    }
}
