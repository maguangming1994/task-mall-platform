<?php

namespace App\Modules\AiLab\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AiLabReferenceSource extends Model
{
    public const STATUS_READY = 'ready';

    public const STATUS_REQUIRES_UPLOAD = 'requires_upload';

    public const STATUS_UNAUTHORIZED = 'unauthorized';

    protected $fillable = [
        'public_id',
        'scope_type',
        'scope_id',
        'owner_user_id',
        'store_id',
        'platform',
        'source_url',
        'platform_video_id',
        'title',
        'author_name',
        'cover_url',
        'duration_seconds',
        'metadata_json',
        'media_status',
        'storage_disk',
        'storage_path',
        'mime_type',
        'size_bytes',
        'rights_confirmed_at',
        'fetch_status',
        'error_code',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'metadata_json' => 'array',
            'duration_seconds' => 'integer',
            'size_bytes' => 'integer',
            'rights_confirmed_at' => 'datetime',
            'scope_id' => 'integer',
            'owner_user_id' => 'integer',
            'store_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->public_id ??= (string) Str::ulid());
    }

    public function readyForAnalysis(): bool
    {
        return $this->media_status === self::STATUS_READY
            && $this->rights_confirmed_at !== null
            && $this->storage_path !== null;
    }
}
