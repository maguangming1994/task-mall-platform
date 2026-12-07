<?php

namespace App\Modules\Carpool\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CarpoolSignup extends Model
{
    public const STATUS_JOINED = 'joined';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'trip_id',
        'user_id',
        'status',
        'remark',
    ];

    public function trip(): BelongsTo
    {
        return $this->belongsTo(CarpoolTrip::class, 'trip_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
