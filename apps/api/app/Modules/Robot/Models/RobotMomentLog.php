<?php

namespace App\Modules\Robot\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class RobotMomentLog extends Model
{
    protected $fillable = [
        'public_id',
        'moment_config_id',
        'content_type',
        'content_id',
        'device_id',
        'wxid',
        'status',
        'message_request_id',
        'sns_id',
        'error_message',
        'manual',
        'forwarded_at',
    ];

    protected static function booted(): void
    {
        static::creating(fn (RobotMomentLog $model) => $model->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'manual' => 'boolean',
            'forwarded_at' => 'datetime',
        ];
    }

    public function config(): BelongsTo
    {
        return $this->belongsTo(RobotMomentConfig::class, 'moment_config_id')->withTrashed();
    }
}
