<?php

namespace App\Modules\Robot\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class RobotPostTemplate extends Model
{
    protected $fillable = ['public_id', 'robot_post_bot_id', 'title', 'title_hash', 'content', 'enabled', 'sort', 'used_at'];

    protected static function booted(): void
    {
        static::creating(function (RobotPostTemplate $template): void {
            $template->public_id ??= (string) Str::ulid();
            $template->title_hash = self::hashTitle((string) $template->title);
        });

        static::updating(function (RobotPostTemplate $template): void {
            if ($template->isDirty('title')) {
                $template->title_hash = self::hashTitle((string) $template->title);
            }
        });
    }

    /** 标题去重键：trim + 小写 + 去空白后取 sha256，忽略大小写与空白差异。 */
    public static function hashTitle(string $title): string
    {
        $normalized = (string) preg_replace('/[\s\x{3000}]+/u', '', mb_strtolower(trim($title)));

        return hash('sha256', $normalized);
    }

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'sort' => 'integer', 'used_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function bot(): BelongsTo
    {
        return $this->belongsTo(RobotPostBot::class, 'robot_post_bot_id');
    }
}
