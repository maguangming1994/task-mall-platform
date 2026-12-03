<?php

namespace App\Modules\Ai\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** AI 调用流水：只追加，用于成本统计、配额判断与排障。 */
class AiCallLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'call_id',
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

    protected static function booted(): void
    {
        // 未显式传入 call_id 时补一个 ULID，保证同一逻辑调用的多次尝试可去重统计。
        static::creating(fn (AiCallLog $log) => $log->call_id ??= (string) Str::ulid());
    }
}
