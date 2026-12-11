<?php

namespace App\Modules\Talent\Models;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class TalentApplication extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_WITHDRAWN = 'withdrawn';

    protected $fillable = [
        'public_id', 'user_id', 'campus_id', 'status', 'primary_platform_code', 'nickname',
        'gender', 'talent_types', 'wechat_encrypted', 'wechat_hash', 'phone_encrypted', 'phone_hash',
        'phone_verified_at', 'intro', 'materials', 'reviewer_id', 'review_remark', 'reviewed_at',
    ];

    protected $hidden = ['wechat_encrypted', 'phone_encrypted'];

    protected $casts = [
        'talent_types' => 'array',
        'materials' => 'array',
        'wechat_encrypted' => 'encrypted',
        'phone_encrypted' => 'encrypted',
        'reviewed_at' => 'datetime',
        'phone_verified_at' => 'datetime',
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

    public function accounts(): HasMany
    {
        return $this->hasMany(TalentApplicationAccount::class, 'application_id')->orderBy('id');
    }
}
