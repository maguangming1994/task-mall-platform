<?php

namespace App\Modules\Talent\Models;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class TalentSettlement extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_CREDITED = 'credited';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'public_id', 'settlement_no', 'business_record_id', 'talent_profile_id', 'user_id', 'campus_id',
        'amount_cents', 'basis_cents', 'rate_bps', 'pricing_mode', 'status', 'idempotency_key_hash',
        'wallet_event_key', 'bank_card_snapshot', 'identity_status', 'requested_by_admin_id',
        'reviewed_by_admin_id', 'reviewed_at', 'credited_at', 'remark',
    ];

    protected $casts = [
        'amount_cents' => 'integer',
        'basis_cents' => 'integer',
        'rate_bps' => 'integer',
        'bank_card_snapshot' => 'array',
        'reviewed_at' => 'datetime',
        'credited_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->public_id ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function businessRecord(): BelongsTo
    {
        return $this->belongsTo(TalentBusinessRecord::class, 'business_record_id');
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(TalentProfile::class, 'talent_profile_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'reviewed_by_admin_id');
    }
}
