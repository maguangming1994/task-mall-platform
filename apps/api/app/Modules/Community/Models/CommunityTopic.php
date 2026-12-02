<?php

namespace App\Modules\Community\Models;

use App\Modules\Campus\Models\Campus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CommunityTopic extends Model
{
    public const STATUSES = ['draft', 'active', 'ended'];

    protected $fillable = [
        'public_id', 'campus_id', 'title', 'cover_url', 'avatars', 'tag_text', 'subtitle', 'category_code',
        'participant_base', 'status', 'sort_order', 'starts_at', 'ends_at', 'created_by_admin_id',
    ];

    protected static function booted(): void
    {
        static::creating(fn (CommunityTopic $model) => $model->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'campus_id' => 'integer',
            'avatars' => 'array',
            'participant_base' => 'integer',
            'sort_order' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()));
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(CommunityPost::class, 'topic_id');
    }
}
