<?php

namespace App\Modules\Course\Models;

use App\Models\User;
use App\Modules\Campus\Models\Concerns\BelongsToCampus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CoursePackageEnrollment extends Model
{
    use BelongsToCampus;

    public const STATUS_PENDING_PAYMENT = 'pending_payment';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_CANCELLED = 'cancelled';

    public const SOURCE_FREE = 'free';

    public const SOURCE_POINTS = 'points';

    public const SOURCE_CASH = 'cash';

    public const SOURCE_PERMISSION = 'permission';

    protected $fillable = [
        'public_id', 'campus_id', 'package_id', 'user_id', 'source', 'status',
        'price_cents', 'paid_amount_cents', 'payment_method',
        'idempotency_key_hash', 'paid_at', 'cancelled_at',
    ];

    protected $casts = [
        'price_cents' => 'integer',
        'paid_amount_cents' => 'integer',
        'paid_at' => 'datetime',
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

    public function package(): BelongsTo
    {
        return $this->belongsTo(CoursePackage::class, 'package_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function courseEnrollments(): HasMany
    {
        return $this->hasMany(CourseEnrollment::class, 'package_enrollment_id');
    }
}
