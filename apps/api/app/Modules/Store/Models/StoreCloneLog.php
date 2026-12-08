<?php

namespace App\Modules\Store\Models;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Campus\Models\Campus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreCloneLog extends Model
{
    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILED = 'failed';

    public $timestamps = false;

    protected $fillable = [
        'chain_brand_id', 'source_store_id', 'target_store_id', 'target_campus_id',
        'status', 'error', 'created_by_admin_id', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $log) => $log->created_at ??= now());
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(ChainBrand::class, 'chain_brand_id');
    }

    public function sourceStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'source_store_id');
    }

    public function targetStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'target_store_id');
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'target_campus_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_id');
    }
}
