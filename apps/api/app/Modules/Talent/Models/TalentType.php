<?php

namespace App\Modules\Talent\Models;

use Illuminate\Database\Eloquent\Model;

class TalentType extends Model
{
    protected $fillable = ['code', 'name', 'sort', 'enabled'];

    protected $casts = ['enabled' => 'boolean', 'sort' => 'integer'];
}
