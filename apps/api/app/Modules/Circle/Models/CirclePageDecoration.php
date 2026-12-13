<?php

namespace App\Modules\Circle\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CirclePageDecoration extends Model
{
    protected $fillable = [
        'circle_id',
        'page_key',
        'page',
        'is_enabled',
        'updated_by_admin_id',
    ];

    protected $casts = [
        'page' => 'array',
        'is_enabled' => 'boolean',
    ];

    public function circle(): BelongsTo
    {
        return $this->belongsTo(Circle::class, 'circle_id');
    }
}
