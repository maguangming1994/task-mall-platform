<?php

namespace App\Modules\Community\Models;

use App\Modules\Payment\Models\Payment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CommunityPostPin extends Model
{
    public const STATUSES = ['pending_payment', 'pending_review', 'active', 'rejected', 'expired', 'cancelled'];

    protected $fillable = [
        'public_id', 'community_post_id', 'user_id', 'package_id', 'days', 'amount_cents',
        'status', 'payment_method', 'payment_id', 'starts_at', 'ends_at',
        'reviewed_by_admin_id', 'reviewed_at', 'review_note', 'idempotency_key_hash',
    ];

    protected static function booted(): void
    {
        static::creating(function (CommunityPostPin $model): void {
            if (! filled($model->getAttribute('public_id'))) {
                $model->setAttribute('public_id', (string) Str::ulid());
            }
        });
    }

    protected function casts(): array
    {
        return [
            'days' => 'integer',
            'amount_cents' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(CommunityPost::class, 'community_post_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return array<string, mixed> */
    public function toApiArray(): array
    {
        return [
            'id' => $this->public_id,
            'post_id' => CommunityPost::query()->whereKey($this->community_post_id)->value('public_id'),
            'days' => $this->days,
            'amount_cents' => $this->amount_cents,
            'status' => $this->status,
            'payment_method' => $this->payment_method,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
