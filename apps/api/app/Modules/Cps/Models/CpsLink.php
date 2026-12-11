<?php

namespace App\Modules\Cps\Models;

use Illuminate\Database\Eloquent\Model;

class CpsLink extends Model
{
    protected $fillable = [
        'promotion_id', 'biz', 'link_type', 'title', 'item_id',
        'origin_url', 'promotion_url', 'created_by_admin_id', 'raw_payload',
    ];

    protected function casts(): array
    {
        return ['raw_payload' => 'array'];
    }
}
