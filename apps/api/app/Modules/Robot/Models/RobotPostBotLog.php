<?php

namespace App\Modules\Robot\Models;

use App\Modules\Community\Models\CommunityPost;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RobotPostBotLog extends Model
{
    protected $fillable = [
        'robot_post_bot_id', 'trigger', 'status', 'content_source', 'title',
        'community_post_id', 'error', 'context',
    ];

    protected function casts(): array
    {
        return [
            'community_post_id' => 'integer',
            'context' => 'array',
        ];
    }

    public function bot(): BelongsTo
    {
        return $this->belongsTo(RobotPostBot::class, 'robot_post_bot_id');
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(CommunityPost::class, 'community_post_id');
    }
}
