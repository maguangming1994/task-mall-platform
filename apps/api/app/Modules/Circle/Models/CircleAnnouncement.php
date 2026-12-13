<?php

namespace App\Modules\Circle\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 圈公告历史：每次圈主发布或修改公告都会保留一条记录。
 */
class CircleAnnouncement extends Model
{
    protected $fillable = [
        'circle_id',
        'content',
        'published_by',
    ];

    public function circle(): BelongsTo
    {
        return $this->belongsTo(Circle::class, 'circle_id');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
