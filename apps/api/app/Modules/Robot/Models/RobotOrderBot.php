<?php

namespace App\Modules\Robot\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class RobotOrderBot extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'public_id',
        'name',
        'description',
        'enabled',
        'campus_id',
        'source_type',
        'robot_targets',
        'template_config',
        'external_connection',
        'external_query',
        'external_table',
        'external_scope',
        'internal_scope',
        'sync_mode',
        'sync_interval_seconds',
        'last_order_id',
        'dispatched_total',
        'last_synced_at',
        'last_error',
        'created_by_admin_id',
        'updated_by_admin_id',
    ];

    protected $hidden = ['external_connection'];

    protected static function booted(): void
    {
        static::creating(fn (RobotOrderBot $model) => $model->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'robot_targets' => 'array',
            'template_config' => 'array',
            // 外部库账号密码整体加密存储，读取时自动解密
            'external_connection' => 'encrypted:array',
            'external_scope' => 'array',
            'internal_scope' => 'array',
            'last_order_id' => 'integer',
            'sync_interval_seconds' => 'integer',
            'dispatched_total' => 'integer',
            'last_synced_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public const SOURCE_INTERNAL = 'internal';

    public const SOURCE_EXTERNAL = 'external';

    public const SYNC_INCREMENTAL = 'incremental';

    public const SYNC_FULL = 'full';
}
