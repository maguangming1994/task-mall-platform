<?php

namespace App\Modules\Saobei\Models;

use Illuminate\Database\Eloquent\Model;

class SaobeiSetting extends Model
{
    protected $fillable = [
        'driver', 'inst_no', 'merchant_no', 'terminal_id', 'terminal_key', 'brand_no',
        'split_channel', 'platform_account_no', 'notify_url', 'refund_notify_url',
        'split_enabled', 'enabled', 'timeout_seconds', 'degrade_days',
        'last_tested_at', 'last_test_status', 'last_test_message',
    ];

    protected function casts(): array
    {
        return [
            'terminal_key' => 'encrypted',
            'split_enabled' => 'boolean',
            'enabled' => 'boolean',
            'timeout_seconds' => 'integer',
            'degrade_days' => 'integer',
            'last_tested_at' => 'datetime',
        ];
    }

    public static function current(): self
    {
        return self::query()->firstOrCreate([], [
            'driver' => 'local',
            'enabled' => false,
            'split_enabled' => false,
        ]);
    }
}
