<?php

namespace App\Modules\Community\Models;

use App\Models\User;
use App\Modules\Payment\Models\Payment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CommunityAdCampaign extends Model
{
    public const SECTIONS = [
        'business_promotion' => '业务推广',
    ];

    public const STATUSES = ['pending_payment', 'pending_review', 'rejected', 'queued', 'running', 'finished', 'cancelled'];

    protected $fillable = [
        'public_id', 'user_id', 'section', 'content', 'images', 'amount_cents', 'status',
        'payment_method', 'payment_id', 'submitted_at', 'reviewed_by_admin_id', 'reviewed_at',
        'review_note', 'idempotency_key_hash',
    ];

    protected static function booted(): void
    {
        static::creating(function (CommunityAdCampaign $model): void {
            if (! filled($model->getAttribute('public_id'))) {
                $model->setAttribute('public_id', (string) Str::ulid());
            }
        });
    }

    protected function casts(): array
    {
        return [
            'images' => 'array',
            'amount_cents' => 'integer',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function schools(): HasMany
    {
        return $this->hasMany(CommunityAdCampaignSchool::class)->orderBy('id');
    }

    /** @return HasMany<CommunityAdCampaignSchool, $this> */
    public function campuses(): HasMany
    {
        return $this->hasMany(CommunityAdCampaignSchool::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return array<int, array{public_id:string,name:string,city:?string,days:int,status:string}> */
    public function schoolSummary(): array
    {
        return $this->schools()->get()->map(fn (CommunityAdCampaignSchool $school): array => [
            'id' => (string) $school->id,
            'campus_id' => $school->campus_id,
            'name' => $school->campus_name,
            'city' => $school->city,
            'days' => $school->days,
            'status' => $school->status,
        ])->all();
    }

    /** @return array<string, mixed> */
    public function toApiArray(): array
    {
        return [
            'id' => $this->public_id,
            'section' => $this->section,
            'section_label' => self::SECTIONS[$this->section] ?? $this->section,
            'content' => $this->content,
            'images' => $this->images ?? [],
            'amount_cents' => $this->amount_cents,
            'status' => $this->status,
            'payment_method' => $this->payment_method,
            'schools' => $this->schoolSummary(),
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /** 当前生效的广告（指定校区）。 */
    public static function activeForCampus(int $campusId): ?self
    {
        $row = CommunityAdCampaignSchool::query()
            ->where('campus_id', $campusId)
            ->where('status', 'running')
            ->where('ends_at', '>', now())
            ->orderByDesc('starts_at')
            ->first();
        if ($row === null) {
            return null;
        }

        return self::query()->whereKey($row->community_ad_campaign_id)->first();
    }
}
