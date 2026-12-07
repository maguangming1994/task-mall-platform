<?php

namespace App\Modules\Circle\Services;

use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleModerationLog;
use App\Modules\Community\Models\CommunityPost;

class CircleModerationLogger
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function log(
        Circle $circle,
        ?CommunityPost $post,
        string $actorType,
        ?int $actorId,
        string $actorName,
        string $action,
        array $metadata = [],
    ): void {
        CircleModerationLog::query()->create([
            'circle_id' => $circle->id,
            'post_id' => $post?->id,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'actor_name' => $actorName,
            'action' => $action,
            'metadata' => array_merge($metadata, [
                'circle_name' => $circle->name,
                'post_title' => $post?->title,
                'post_public_id' => $post?->public_id,
            ]),
            'created_at' => now(),
        ]);
    }
}
