<?php

namespace App\Modules\Circle\Models;

use App\Modules\Campus\Models\Campus;
use App\Modules\Community\Models\CommunityPost;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Circle extends Model
{
    protected $fillable = [
        'public_id',
        'campus_id',
        'name',
        'description',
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
    ];

    protected static function booted(): void
    {
        static::creating(function (self $circle): void {
            $circle->public_id ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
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
