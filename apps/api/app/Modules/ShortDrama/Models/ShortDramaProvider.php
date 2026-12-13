<?php

namespace App\Modules\ShortDrama\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShortDramaProvider extends ShortDramaModel
{
    protected $fillable = [
        'public_id', 'tenant_id', 'name', 'vendor', 'driver', 'capability',
        'model', 'status', 'priority', 'config',
    ];

    protected function casts(): array
    {
        return ['priority' => 'integer', 'config' => 'array'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(ShortDramaTenant::class, 'tenant_id');
    }
}
