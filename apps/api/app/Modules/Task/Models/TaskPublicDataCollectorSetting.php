<?php

namespace App\Modules\Task\Models;

use Illuminate\Database\Eloquent\Model;

class TaskPublicDataCollectorSetting extends Model
{
    protected $fillable = ['collector_mode', 'updated_by_admin_id'];
}
