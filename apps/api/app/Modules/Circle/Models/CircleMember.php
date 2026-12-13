<?php

namespace App\Modules\Circle\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CircleMember extends Model
{
    public const ROLE_OWNER = 'owner';

    /** 圈主任命的管理员：仅在本圈内拥有管理权限 */
    public const ROLE_ADMIN = 'admin';

    public const ROLE_MEMBER = 'member';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_QUIT = 'quit';

    public const JOINED_VIA_BROWSE = 'browse';

    public const JOINED_VIA_CODE = 'code';

    public const JOINED_VIA_INVITE = 'invite';

    /** 可管理圈子的角色 */
    public const MANAGER_ROLES = [self::ROLE_OWNER, self::ROLE_ADMIN];

    protected $fillable = [
        'circle_id',
        'user_id',
        'role',
        'joined_via',
        'status',
        'joined_at',
        'last_active_at',
        'announcement_read_at',
        'muted_until',
        'mute_reason',
    ];

    protected $casts = [
        'joined_at' => 'datetime',
        'last_active_at' => 'datetime',
        'announcement_read_at' => 'datetime',
        'muted_until' => 'datetime',
    ];

    public function isOwner(): bool
    {
        return $this->role === self::ROLE_OWNER;
    }

    public function isManager(): bool
    {
        return in_array($this->role, self::MANAGER_ROLES, true);
    }

    /** 禁言是否仍在生效期（到期后自动恢复，无需额外解禁操作） */
    public function isMuted(): bool
    {
        return $this->muted_until !== null && $this->muted_until->isFuture();
    }

    /** 禁言提示数据：未禁言返回 null，供接口直接返回给前端 */
    public function mutePayload(): ?array
    {
        if (! $this->isMuted()) {
            return null;
        }

        return [
            'muted_until' => $this->muted_until->toDateTimeString(),
            'mute_reason' => $this->mute_reason,
        ];
    }

    public function circle(): BelongsTo
    {
        return $this->belongsTo(Circle::class, 'circle_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
