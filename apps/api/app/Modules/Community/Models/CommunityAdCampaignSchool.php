<?php

namespace App\Modules\Community\Models;

use App\Modules\Campus\Models\Campus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunityAdCampaignSchool extends Model
{
    public const STATUSES = ['queued', 'running', 'finished', 'cancelled'];

    protected $fillable = [
        'community_ad_campaign_id', 'campus_id', 'campus_name', 'city', 'days',
        'price_cents', 'status', 'starts_at', 'ends_at',
    ];

    protected function casts(): array
    {
        return ['days' => 'integer', 'price_cents' => 'integer', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(CommunityAdCampaign::class, 'community_ad_campaign_id');
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }
}
