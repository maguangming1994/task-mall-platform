<?php

namespace App\Modules\Talent\Models;

use Illuminate\Database\Eloquent\Model;

class TalentTaskCategory extends Model
{
    protected $fillable = ['code', 'name', 'color', 'description', 'sort', 'enabled'];

    protected $casts = ['sort' => 'integer', 'enabled' => 'boolean'];
}
