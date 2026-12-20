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
        'certification_expires_at' => 'datetime',
        'authorization_invalidated_at' => 'datetime',
        'reauthorization_requested_at' => 'datetime',
        'cooperation_terminated_at' => 'datetime',
    ];

    public function claimStatus(): string
    {
        if ($this->status !== self::STATUS_ACTIVE) {
            return $this->status;
        }

        return match (true) {
            $this->cooperation_terminated_at !== null => 'terminated',
            $this->certification_expires_at?->lte(now()) === true => 'expired',
            $this->authorization_invalidated_at !== null => 'authorization_invalid',
            default => self::STATUS_ACTIVE,
        };
    }

    public function claimNotice(): ?string
    {
        return match ($this->claimStatus()) {
            'terminated' => '合作已终止，无法领取新的达人任务。历史订单和收益仍可查看。',
            'expired' => '达人认证已到期，请联系平台续期后再领取达人任务。',
            'authorization_invalid' => $this->reauthorization_requested_at
                ? '重新授权待平台核验，核验通过前暂不可接单。'
                : '平台授权已失效，请在原平台完成重新授权后提交核验。',
            self::STATUS_ACTIVE => $this->certification_expires_at?->lte(now()->addDays(7))
                ? '达人认证将于'.$this->certification_expires_at->format('Y-m-d H:i').'到期，请及时续期。'
                : null,
            default => null,
        };
    }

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
