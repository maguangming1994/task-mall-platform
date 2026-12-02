<?php

namespace App\Modules\Robot\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class RobotWechatBotConfig extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'public_id',
        'name',
        'device_id',
        'device_name',
        'wxid',
        'account_name',
        'account_type',
        'settings',
        'is_default',
        'created_by_admin_id',
        'updated_by_admin_id',
    ];

    protected static function booted(): void
    {
        static::creating(fn (RobotWechatBotConfig $model) => $model->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'is_default' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
