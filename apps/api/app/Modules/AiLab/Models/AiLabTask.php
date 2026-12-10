<?php

namespace App\Modules\AiLab\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class AiLabTask extends Model
{
    protected $fillable = [
        'public_id',
        'scope_type',
        'scope_id',
        'owner_user_id',
        'store_id',
        'store_product_id',
        'parent_task_id',
        'capability',
        'stage',
        'status',
        'progress',
        'title',
        'input_payload',
        'request_hash',
        'idempotency_key_hash',
        'template_id',
        'template_version',
        'prompt_snapshot',
        'provider',
        'provider_model',
        'provider_task_id',
        'provider_request_id',
        'result_payload',
        'review_status',
        'ai_generated',
        'quota_units',
        'billing_mode',
        'credit_units',
        'billing_snapshot',
        'estimated_cost_micros',
        'actual_cost_micros',
        'error_code',
        'error_message',
        'deadline_at',
        'submitted_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'input_payload' => 'array',
            'result_payload' => 'array',
            'progress' => 'integer',
            'ai_generated' => 'boolean',
            'quota_units' => 'integer',
            'billing_snapshot' => 'array',
            'credit_units' => 'integer',
            'estimated_cost_micros' => 'integer',
            'actual_cost_micros' => 'integer',
            'template_id' => 'integer',
            'template_version' => 'integer',
            'deadline_at' => 'datetime',
            'submitted_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->public_id ??= (string) Str::ulid());
    }

    public function assets(): HasMany
    {
        return $this->hasMany(AiLabAsset::class, 'task_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(AiLabTaskEvent::class, 'task_id');
    }

    public function review(): HasOne
    {
        return $this->hasOne(AiLabReview::class, 'task_id');
    }
}
