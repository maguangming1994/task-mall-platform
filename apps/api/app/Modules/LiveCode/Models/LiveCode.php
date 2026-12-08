<?php

namespace App\Modules\LiveCode\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * 活码：管理员自定义标题与目标二维码，系统生成固定的小程序码指向展示页。
 */
class LiveCode extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_DISABLED = 'disabled';

    /** 小程序内承载活码展示的页面路径。 */
    public const MINI_PAGE = 'pages/live-code/index';

    protected $fillable = ['public_id', 'title', 'qr_image_url', 'status', 'scan_count', 'created_by'];

    protected static function booted(): void
    {
        static::creating(fn (self $code) => $code->public_id ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
