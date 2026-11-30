<?php

namespace App\Modules\Saobei\Models;

use Illuminate\Database\Eloquent\Model;

class SaobeiSplitRatio extends Model
{
    protected $table = 'saobei_split_ratio_overrides';

    protected $fillable = ['role_code', 'bps', 'enabled'];

    protected function casts(): array
    {
        return [
            'bps' => 'integer',
            'enabled' => 'boolean',
        ];
    }

    public static function bpsFor(string $role, int $default): int
    {
        $row = self::query()->where('role_code', $role)->first();

        return $row !== null && $row->enabled ? (int) $row->bps : $default;
    }
}
