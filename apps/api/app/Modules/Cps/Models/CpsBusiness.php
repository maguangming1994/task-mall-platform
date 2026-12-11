<?php

namespace App\Modules\Cps\Models;

use Illuminate\Database\Eloquent\Model;

class CpsBusiness extends Model
{
    protected $fillable = ['platform_code', 'name', 'type', 'group', 'status', 'raw_payload', 'synced_at'];

    protected function casts(): array
    {
        return [
            'raw_payload' => 'array',
            'synced_at' => 'datetime',
        ];
    }
}
