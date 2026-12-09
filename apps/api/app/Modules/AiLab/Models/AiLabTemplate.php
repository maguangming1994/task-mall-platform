<?php

namespace App\Modules\AiLab\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AiLabTemplate extends Model
{
    protected $fillable = [
        'public_id',
        'capability',
        'code',
        'name',
        'description',
        'cover_url',
        'system_prompt',
        'prompt_template',
        'negative_prompt',
        'variables',
        'options',
        'status',
        'sort_weight',
        'version',
        'created_by_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'variables' => 'array',
            'options' => 'array',
            'sort_weight' => 'integer',
            'version' => 'integer',
            'created_by_admin_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->public_id ??= (string) Str::ulid());
    }
}
