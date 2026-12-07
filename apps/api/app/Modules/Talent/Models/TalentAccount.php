<?php

namespace App\Modules\Talent\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class TalentAccount extends Model
{
    protected $fillable = [
        'public_id', 'talent_profile_id', 'platform_code', 'account_nickname', 'account_id',
        'homepage_url', 'follower_count', 'like_count', 'collect_count', 'is_primary',
        'status', 'data_snapshot_at', 'account_fingerprint',
    ];

    protected $casts = [
        'follower_count' => 'integer',
        'like_count' => 'integer',
        'collect_count' => 'integer',
        'is_primary' => 'boolean',
        'data_snapshot_at' => 'datetime',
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
}
