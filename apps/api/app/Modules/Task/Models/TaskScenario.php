<?php

namespace App\Modules\Task\Models;

use Illuminate\Database\Eloquent\Model;

class TaskScenario extends Model
{
    protected $fillable = ['code', 'name', 'description', 'talent_only', 'sort', 'enabled'];

    protected $casts = ['talent_only' => 'boolean', 'sort' => 'integer', 'enabled' => 'boolean'];
}
