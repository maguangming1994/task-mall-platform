<?php

namespace App\Modules\Task\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PublisherDepositTransaction extends Model
{
    protected $fillable = ['public_id', 'user_id', 'task_id', 'transaction_type', 'change_held_cents', 'held_after_cents', 'event_key_hash', 'reason'];

    protected static function booted(): void
    {
        static::creating(fn (PublisherDepositTransaction $model) => $model->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return ['change_held_cents' => 'integer', 'held_after_cents' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
