<?php

namespace App\Modules\Course\Models;

use App\Models\User;
use App\Modules\Campus\Models\Concerns\BelongsToCampus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CourseEnrollment extends Model
{
    use BelongsToCampus;

    public const STATUS_PENDING_PAYMENT = 'pending_payment';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_LEARNING = 'learning';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const SOURCE_FREE = 'free';

    public const SOURCE_POINTS = 'points';

    public const SOURCE_CASH = 'cash';

    public const SOURCE_PERMISSION = 'permission';

    public const SOURCE_PACKAGE = 'package';

    protected $fillable = [
        'public_id', 'campus_id', 'course_id', 'package_enrollment_id', 'user_id', 'source', 'status',
        'price_cents', 'paid_amount_cents', 'payment_method', 'progress',
        'idempotency_key_hash', 'paid_at', 'started_at', 'completed_at', 'cancelled_at',
    ];

    protected $casts = [
        'price_cents' => 'integer',
        'paid_amount_cents' => 'integer',
        'progress' => 'integer',
        'paid_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->public_id ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function packageEnrollment(): BelongsTo
    {
        return $this->belongsTo(CoursePackageEnrollment::class, 'package_enrollment_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function progress(): HasMany
    {
        return $this->hasMany(CourseLessonProgress::class, 'enrollment_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(CourseQuizAttempt::class, 'enrollment_id');
    }
}
