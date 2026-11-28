<?php

namespace App\Modules\Distribution\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class DistributionAttribution extends Model
{
    protected $fillable = ['public_id', 'buyer_user_id', 'product_type', 'product_id', 'campus_id', 'sharer_user_id', 'token_hash', 'claimed_at', 'expires_at'];

    protected $hidden = ['token_hash'];

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return ['product_id' => 'integer', 'campus_id' => 'integer', 'claimed_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_user_id');
    }

    public function sharer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sharer_user_id');
    }
}
