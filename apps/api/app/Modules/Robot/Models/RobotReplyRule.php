<?php

namespace App\Modules\Robot\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class RobotReplyRule extends Model
{
    use SoftDeletes;

    public const MATCH_TYPES = ['contains', 'exact'];

    protected $fillable = [
        'public_id',
        'name',
        'enabled',
        'account_wxid',
        'match_type',
        'keyword',
        'reply_content',
        'priority',
        'is_fallback',
    ];

    protected static function booted(): void
    {
        static::creating(fn (RobotReplyRule $model) => $model->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'is_fallback' => 'boolean',
            'priority' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
