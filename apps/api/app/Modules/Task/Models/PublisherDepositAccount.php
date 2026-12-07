<?php

namespace App\Modules\Task\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PublisherDepositAccount extends Model
{
    protected $fillable = ['user_id', 'held_cents', 'total_held_cents', 'total_released_cents', 'total_refunded_cents', 'version'];

    protected function casts(): array
    {
        return [
            'held_cents' => 'integer',
            'total_held_cents' => 'integer',
            'total_released_cents' => 'integer',
            'total_refunded_cents' => 'integer',
            'version' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
