<?php

namespace App\Modules\Talent\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TalentApplicationAccount extends Model
{
    protected $fillable = [
        'application_id', 'platform_code', 'account_nickname', 'account_id', 'homepage_url',
        'follower_count', 'like_count', 'collect_count', 'fingerprint',
    ];

    protected $casts = [
        'follower_count' => 'integer',
        'like_count' => 'integer',
        'collect_count' => 'integer',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(TalentApplication::class, 'application_id');
    }
}
