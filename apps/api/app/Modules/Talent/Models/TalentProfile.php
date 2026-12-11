<?php

namespace App\Modules\Talent\Models;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class TalentProfile extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'public_id', 'user_id', 'campus_id', 'source', 'display_name', 'gender',
        'primary_platform_code', 'wechat_encrypted', 'phone_encrypted', 'intro', 'avatar_url',
        'status', 'level_code', 'level_updated_at', 'growth_score', 'accepted_task_count', 'total_play_count', 'total_view_count',
        'follower_count', 'like_count', 'collect_count', 'approved_at', 'approved_by_admin_id',
    ];

    protected $hidden = ['wechat_encrypted', 'phone_encrypted'];

    protected $casts = [
        'wechat_encrypted' => 'encrypted',
        'phone_encrypted' => 'encrypted',
        'follower_count' => 'integer',
        'like_count' => 'integer',
        'collect_count' => 'integer',
        'growth_score' => 'integer',
        'accepted_task_count' => 'integer',
        'total_play_count' => 'integer',
        'total_view_count' => 'integer',
        'level_updated_at' => 'datetime',
        'approved_at' => 'datetime',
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

    public function approver(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'approved_by_admin_id');
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(TalentAccount::class, 'talent_profile_id')->orderBy('id');
    }

    public function types(): HasMany
    {
        return $this->hasMany(TalentProfileType::class, 'talent_profile_id');
    }

    public function businessRecords(): HasMany
    {
        return $this->hasMany(TalentBusinessRecord::class, 'talent_profile_id');
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(TalentSettlement::class, 'talent_profile_id');
    }

    public function growthLogs(): HasMany
    {
        return $this->hasMany(TalentGrowthLog::class, 'talent_profile_id')->latest('id');
    }
}
