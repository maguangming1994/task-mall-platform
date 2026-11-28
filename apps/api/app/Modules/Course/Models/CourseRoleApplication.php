<?php

namespace App\Modules\Course\Models;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CourseRoleApplication extends Model
{
    public const ROLE_TUTOR = 'tutor';

    public const ROLE_CLASS_TEACHER = 'class_teacher';

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'public_id', 'user_id', 'role', 'campus_id', 'real_name', 'identity_type',
        'materials', 'intro', 'status', 'reviewer_id', 'review_remark', 'expires_at',
    ];

    protected $casts = [
        'materials' => 'array',
        'expires_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->public_id ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'reviewer_id');
    }
}
