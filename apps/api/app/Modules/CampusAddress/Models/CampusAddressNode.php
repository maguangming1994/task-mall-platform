<?php

namespace App\Modules\CampusAddress\Models;

use App\Modules\Account\Models\UserAddress;
use App\Modules\Campus\Models\Campus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CampusAddressNode extends Model
{
    protected $fillable = [
        'public_id', 'campus_id', 'parent_id', 'level', 'name', 'delivery_fee_cents',
        'runner_fee_cents', 'status', 'sort_order',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $node) => $node->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'level' => 'integer', 'delivery_fee_cents' => 'integer',
            'runner_fee_cents' => 'integer', 'sort_order' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(UserAddress::class, 'campus_address_node_id');
    }
}
