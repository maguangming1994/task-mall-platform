<?php

namespace App\Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MediaStorageMigrationLog extends Model
{
    protected $fillable = ['media_storage_migration_id', 'level', 'event', 'message', 'context'];

    protected function casts(): array
    {
        return ['context' => 'array'];
    }

    public function migration(): BelongsTo
    {
        return $this->belongsTo(MediaStorageMigration::class, 'media_storage_migration_id');
    }
}
