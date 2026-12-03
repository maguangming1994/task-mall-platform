<?php

namespace App\Modules\Robot\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class RobotReplyLog extends Model
{
    protected $fillable = [
        'public_id',
        'msg_id',
        'dedupe_key',
        'device_id',
        'rule_id',
        'account_wxid',
        'talker',
        'sender',
        'incoming',
        'reply',
        'status',
        'error_message',
        'replied_at',
    ];

    protected static function booted(): void
    {
        static::creating(fn (RobotReplyLog $model) => $model->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return ['replied_at' => 'datetime'];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(RobotReplyRule::class, 'rule_id')->withTrashed();
    }
}
