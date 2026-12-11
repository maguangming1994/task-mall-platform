<?php

namespace App\Modules\Course\Models;

use App\Modules\Campus\Models\Concerns\BelongsToCampus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class CoursePackage extends Model
{
    use BelongsToCampus;
    use SoftDeletes;

    public const SALE_FREE = 'free';

    public const SALE_POINTS = 'points';

    public const SALE_CASH = 'cash';

    public const ACCESS_FREE = 'free';

    public const ACCESS_PAID = 'paid';

    public const ACCESS_PERMISSION = 'permission';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_SUSPENDED = 'suspended';

    public const VISIBLE_CAMPUS = 'campus';

    public const VISIBLE_ALL = 'all';

    protected $fillable = [
        'public_id', 'campus_id', 'category_id', 'title', 'subtitle', 'cover', 'intro',
        'access_type', 'access_rules', 'sale_type', 'price_cents', 'original_price_cents',
        'points_price', 'visible_scope', 'status', 'course_count', 'student_count', 'published_at',
    ];

    protected $casts = [
        'access_rules' => 'array',
        'price_cents' => 'integer',
        'original_price_cents' => 'integer',
        'points_price' => 'integer',
        'course_count' => 'integer',
        'student_count' => 'integer',
        'published_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            $model->public_id ??= (string) Str::ulid();

            // 与课程保持一致：未显式指定课程类型时按售卖方式推导。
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

    public function items(): HasMany
    {
        return $this->hasMany(CoursePackageItem::class, 'package_id')->orderBy('sort_order')->orderBy('id');
    }

    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'course_package_items', 'package_id', 'course_id')
            ->withPivot('sort_order')
            ->orderBy('course_package_items.sort_order')
            ->orderBy('course_package_items.id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(CoursePackageEnrollment::class, 'package_id');
    }
}
