<?php

namespace App\Modules\Task\Models;

use Illuminate\Database\Eloquent\Model;

class TaskTag extends Model
{
    protected $fillable = ['name', 'sort', 'enabled'];

    protected $casts = ['sort' => 'integer', 'enabled' => 'boolean'];
}
