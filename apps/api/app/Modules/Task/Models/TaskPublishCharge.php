<?php

namespace App\Modules\Task\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class TaskPublishCharge extends Model
{
    protected $fillable = ['public_id', 'task_id', 'publisher_user_id', 'fee_cents', 'deposit_cents', 'status', 'held_at', 'released_at', 'event_key_hash'];

    protected static function booted(): void
    {
        static::creating(fn (TaskPublishCharge $model) => $model->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return ['fee_cents' => 'integer', 'deposit_cents' => 'integer', 'held_at' => 'datetime', 'released_at' => 'datetime'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'publisher_user_id');
    }
}
