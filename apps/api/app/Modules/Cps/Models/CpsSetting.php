<?php

namespace App\Modules\Cps\Models;

use Illuminate\Database\Eloquent\Model;

class CpsSetting extends Model
{
    protected $fillable = [
        'provider', 'enabled', 'mode', 'app_key', 'app_secret', 'promotion_id',
        'base_url', 'alliance_base_url', 'timeout_seconds', 'last_tested_at', 'last_test_result',
    ];

    protected $hidden = ['app_secret'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'app_secret' => 'encrypted',
            'last_tested_at' => 'datetime',
        ];
    }
}
