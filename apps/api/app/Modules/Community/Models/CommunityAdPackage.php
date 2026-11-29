<?php

namespace App\Modules\Community\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CommunityAdPackage extends Model
{
    public const SCENES = [
        'post_pin' => '帖子置顶',
        'community_ad' => '社区广告投放',
    ];

    protected $fillable = ['public_id', 'scene', 'name', 'days', 'price_cents', 'enabled', 'sort_order'];

    protected static function booted(): void
    {
        static::creating(function (CommunityAdPackage $model): void {
            if (! filled($model->getAttribute('public_id'))) {
                $model->setAttribute('public_id', (string) Str::ulid());
            }
        });
    }

    protected function casts(): array
    {
        return ['days' => 'integer', 'price_cents' => 'integer', 'enabled' => 'boolean', 'sort_order' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
