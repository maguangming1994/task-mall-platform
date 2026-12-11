<?php

namespace App\Modules\Talent\Models;

use Illuminate\Database\Eloquent\Model;

class TalentLevel extends Model
{
    protected $fillable = ['code', 'name', 'min_growth_score', 'benefits', 'sort', 'enabled'];

    protected $casts = [
        'min_growth_score' => 'integer',
        'benefits' => 'array',
        'sort' => 'integer',
        'enabled' => 'boolean',
    ];
}
