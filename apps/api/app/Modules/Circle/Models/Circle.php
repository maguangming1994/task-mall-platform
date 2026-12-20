<?php

namespace App\Modules\Circle\Models;

use App\Models\User;
use App\Modules\Campus\Models\Campus;
use App\Modules\Community\Models\CommunityPost;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Circle extends Model
{
    /** 按校区展示：加入需要与校区匹配 */
    public const ACCESS_CAMPUS = 'campus';

    /** 口令准入：不按地理与校区限制，凭口令入圈 */
    public const ACCESS_REVIEW = 'review';

    public const ACCESS_CODE = 'code';

    protected $fillable = [
        'public_id',
        'campus_id',
        'access_mode',
        'join_code',
        'code_expires_at',
        'code_max_uses',
        'code_used_count',
        'owner_user_id',
        'name',
        'description',
        'announcement',
        'announcement_updated_at',
        'cover_url',
        'category',
        'member_count',
        'is_published',
        'sort_order',
    ];

    protected $casts = [
        'member_count' => 'integer',
        'is_published' => 'boolean',
        'sort_order' => 'integer',
        'code_expires_at' => 'datetime',
        'announcement_updated_at' => 'datetime',
        'code_max_uses' => 'integer',
        'code_used_count' => 'integer',
    ];

    protected $hidden = ['join_code'];

    protected static function booted(): void
    {
        static::creating(function (self $circle): void {
            $circle->public_id ??= (string) Str::ulid();
        });
    }

    public function updateEntrySettings(array $settings): void
    {
        DB::transaction(function () use ($settings) {
            $current = self::query()->lockForUpdate()->findOrFail($this->id);
            $next = $settings['access_mode'] ?? $current->access_mode;
            if ($current->access_mode === self::ACCESS_REVIEW && $next !== self::ACCESS_REVIEW) {
                DB::table('circle_join_requests')
                    ->where('circle_id', $current->id)->where('status', 'pending')
                    ->update(['status' => 'cancelled', 'updated_at' => now()]);
            }
            if ($next !== self::ACCESS_CODE && $current->isCodeEntry()) {
                $settings = array_merge($settings, [
                    'join_code' => null, 'code_expires_at' => null, 'code_max_uses' => null, 'code_used_count' => 0,
                ]);
            }
            $current->update($settings);
        });
        $this->refresh();
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** 口令圈不按校区限制可见性 */
    public function isCodeEntry(): bool
    {
        return $this->access_mode === self::ACCESS_CODE;
    }

    /** 口令是否仍可用：未过期且未超过使用上限 */
    public function isCodeUsable(): bool
    {
        if (! $this->isCodeEntry() || $this->join_code === null || $this->join_code === '') {
            return false;
        }
        if ($this->code_expires_at !== null && $this->code_expires_at->isPast()) {
            return false;
        }

        return $this->code_max_uses === null || $this->code_used_count < $this->code_max_uses;
    }

    /** 剩余可用次数；null 表示不限次 */
    public function remainingCodeUses(): ?int
    {
        if ($this->code_max_uses === null) {
            return null;
        }

        return max(0, $this->code_max_uses - $this->code_used_count);
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(CircleMember::class, 'circle_id');
    }

    public function activeMembers(): HasMany
    {
        return $this->members()->where('status', CircleMember::STATUS_ACTIVE);
    }

    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(CommunityPost::class, 'community_post_circles', 'circle_id', 'community_post_id')->withTimestamps();
    }
}
