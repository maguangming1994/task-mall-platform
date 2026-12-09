<?php

namespace App\Modules\AiLab\Models;

use Illuminate\Database\Eloquent\Model;

class AiLabTaskEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'task_id',
        'from_status',
        'to_status',
        'source',
        'message',
        'payload',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'task_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
