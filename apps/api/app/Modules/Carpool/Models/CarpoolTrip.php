<?php

namespace App\Modules\Carpool\Models;

use App\Models\User;
use App\Modules\Campus\Models\Campus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CarpoolTrip extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_FULL = 'full';

    public const STATUS_CLOSED = 'closed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_COMPLETED = 'completed';

    protected $fillable = [
        'public_id',
        'campus_id',
        'creator_user_id',
        'origin',
        'destination',
        'depart_at',
        'seats_total',
        'seats_taken',
        'price_per_person',
        'vehicle_type',
        'contact_note',
        'description',
        'status',
    ];

    protected $casts = [
        'depart_at' => 'datetime',
        'seats_total' => 'integer',
        'seats_taken' => 'integer',
        'price_per_person' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $trip): void {
            $trip->public_id ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function signups(): HasMany
    {
        return $this->hasMany(CarpoolSignup::class, 'trip_id');
    }

    public function joinedSignups(): HasMany
    {
        return $this->signups()->where('status', CarpoolSignup::STATUS_JOINED);
    }
}
