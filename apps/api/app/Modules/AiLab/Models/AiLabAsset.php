<?php

namespace App\Modules\AiLab\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AiLabAsset extends Model
{
    protected $fillable = [
        'public_id',
        'task_id',
        'kind',
        'storage_disk',
        'storage_path',
        'public_url',
        'mime_type',
        'size_bytes',
        'width',
        'height',
        'duration_ms',
        'checksum_sha256',
        'visibility',
        'review_status',
        'ai_generated',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'duration_ms' => 'integer',
            'ai_generated' => 'boolean',
            'expires_at' => 'datetime',
            'task_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->public_id ??= (string) Str::ulid());
    }
}
