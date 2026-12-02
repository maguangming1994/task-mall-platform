<?php

namespace App\Modules\Ai\Models;

use Illuminate\Database\Eloquent\Model;

/** AI 调用流水：只追加，用于成本统计、配额判断与排障。 */
class AiCallLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'scene',
        'provider',
        'model',
        'prompt_version',
        'status',
        'error_code',
        'error_message',
        'user_id',
        'admin_user_id',
        'subject_type',
        'subject_id',
        'prompt_tokens',
        'completion_tokens',
        'cost_micros',
        'latency_ms',
        'input_hash',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'prompt_tokens' => 'integer',
            'completion_tokens' => 'integer',
            'cost_micros' => 'integer',
            'latency_ms' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
