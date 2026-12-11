<?php

namespace App\Modules\Cps\Models;

use Illuminate\Database\Eloquent\Model;

class CpsPromotion extends Model
{
    protected $fillable = ['promotion_id', 'name', 'biz', 'status', 'remark'];
}
