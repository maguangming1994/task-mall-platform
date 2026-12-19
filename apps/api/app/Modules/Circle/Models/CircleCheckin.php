<?php

namespace App\Modules\Circle\Models;

use App\Models\User;
use App\Modules\Community\Models\CommunityPost;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * 圈内学习打卡记录：一名成员在同一个圈子每天最多一条。
 */
class CircleCheckin extends Model
{
    protected $fillable = [
        'public_id',
        'circle_id',
        'user_id',
        'checkin_date',
        'content',
        'image_file_ids',
        'reward_points',
        'synced_post_id',
    ];

    protected $casts = [
        'checkin_date' => 'date',
        'image_file_ids' => 'array',
        'reward_points' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $checkin): void {
            $checkin->public_id ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function circle(): BelongsTo
    {
        return $this->belongsTo(Circle::class, 'circle_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function syncedPost(): BelongsTo
    {
        return $this->belongsTo(CommunityPost::class, 'synced_post_id');
    }
}
