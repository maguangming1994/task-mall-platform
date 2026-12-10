<?php

namespace App\Modules\Community\Models;

use App\Models\User;
use App\Modules\Campus\Models\Campus;
use App\Modules\Campus\Models\Concerns\BelongsToCampus;
use App\Modules\Circle\Models\Circle;
use App\Modules\Store\Models\StoreProduct;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class CommunityPost extends Model
{
    use BelongsToCampus, SoftDeletes;

    public const CATEGORIES = [
        'experience' => '经验分享',
        'guide' => '实用攻略',
        'question' => '互助问答',
        'showcase' => '成果展示',
    ];

    public const VISIBILITIES = ['public', 'followers', 'anonymous'];

    protected $fillable = ['public_id', 'campus_id', 'topic_id', 'circle_id', 'circle_pinned_at', 'circle_pinned_until', 'circle_featured_at', 'circle_featured_until', 'circle_pin_order', 'user_id', 'store_product_id', 'product_name', 'product_cover_url', 'product_price_amount', 'product_store_id', 'product_store_name', 'title', 'content', 'category_code', 'location_name', 'visibility', 'location_latitude', 'location_longitude', 'status', 'current_version_no', 'published_version_no', 'comment_count', 'like_count', 'favorite_count', 'reward_granted', 'idempotency_key_hash', 'reviewed_by_admin_id', 'review_reason_code', 'review_note', 'published_at'];

    protected static function booted(): void
    {
        static::creating(fn (CommunityPost $model) => $model->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return ['current_version_no' => 'integer', 'published_version_no' => 'integer', 'comment_count' => 'integer', 'like_count' => 'integer', 'favorite_count' => 'integer', 'location_latitude' => 'float', 'location_longitude' => 'float', 'reward_granted' => 'boolean', 'published_at' => 'datetime', 'circle_pinned_at' => 'datetime', 'circle_pinned_until' => 'datetime', 'circle_featured_at' => 'datetime', 'circle_featured_until' => 'datetime', 'circle_pin_order' => 'integer', 'product_price_amount' => 'integer', 'product_store_id' => 'integer'];
    }

    public function scopeVisibleTo($query, ?User $viewer, bool $followEnabled = true)
    {
        return $query->where(function ($query) use ($viewer, $followEnabled): void {
            $query->whereIn('visibility', ['public', 'anonymous']);
            if ($viewer === null) {
                return;
            }
            $query->orWhere('user_id', $viewer->id);
            if ($followEnabled) {
                $query->orWhere(function ($query) use ($viewer): void {
                    $query->where('visibility', 'followers')
                        ->whereExists(function ($follows) use ($viewer): void {
                            $follows->selectRaw('1')->from('user_follows')
                                ->whereColumn('user_follows.following_id', 'community_posts.user_id')
                                ->where('user_follows.follower_id', $viewer->id);
                        });
                });
            }
        });
    }

    public function isVisibleTo(?User $viewer, bool $followEnabled = true): bool
    {
        if (in_array($this->visibility, ['public', 'anonymous'], true)) {
            return true;
        }
        if ($this->visibility !== 'followers' || $viewer === null) {
            return false;
        }
        if ($this->user_id === $viewer->id) {
            return true;
        }

        return $followEnabled && UserFollow::query()
            ->where('follower_id', $viewer->id)
            ->where('following_id', $this->user_id)
            ->exists();
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function versions(): HasMany
    {
        return $this->hasMany(CommunityPostVersion::class);
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function circle(): BelongsTo
    {
        return $this->belongsTo(Circle::class);
    }

    public function circles(): BelongsToMany
    {
        return $this->belongsToMany(Circle::class, 'community_post_circles', 'community_post_id', 'circle_id')->withTimestamps();
    }

    /** 帖子挂载的店铺商品（快照字段独立保存，避免商品下架/删除后丢失展示信息）。 */
    public function product(): BelongsTo
    {
        return $this->belongsTo(StoreProduct::class, 'store_product_id');
    }
}
