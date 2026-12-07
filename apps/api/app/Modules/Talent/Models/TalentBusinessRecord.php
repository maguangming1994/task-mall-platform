<?php

namespace App\Modules\Talent\Models;

use App\Modules\Admin\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class TalentBusinessRecord extends Model
{
    public const STAGE_CONTACTED = 'contacted';

    public const STAGE_REPORTED = 'reported';

    public const STAGE_COOPERATING = 'cooperating';

    public const STAGE_COMPLETED = 'completed';

    public const STAGE_CANCELLED = 'cancelled';

    public const PRICING_FIXED = 'fixed';

    public const PRICING_COMMISSION = 'commission';

    public const STAGES = [
        self::STAGE_CONTACTED,
        self::STAGE_REPORTED,
        self::STAGE_COOPERATING,
        self::STAGE_COMPLETED,
        self::STAGE_CANCELLED,
    ];

    protected $fillable = [
        'public_id', 'talent_profile_id', 'campus_id', 'title', 'stage', 'report_at',
        'report_platform_code', 'cooperation_start_at', 'cooperation_end_at',
        'cooperation_platform_codes', 'pricing_mode', 'price_cents', 'commission_rate_bps',
        'settlement_basis_cents', 'bd_admin_id', 'bd_wechat_encrypted', 'internal_remark',
    ];

    protected $hidden = ['bd_wechat_encrypted'];

    protected $casts = [
        'report_at' => 'datetime',
        'cooperation_start_at' => 'datetime',
        'cooperation_end_at' => 'datetime',
        'cooperation_platform_codes' => 'array',
        'bd_wechat_encrypted' => 'encrypted',
        'price_cents' => 'integer',
        'commission_rate_bps' => 'integer',
        'settlement_basis_cents' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->public_id ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(TalentProfile::class, 'talent_profile_id');
    }

    public function businessDeveloper(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'bd_admin_id');
    }
}
