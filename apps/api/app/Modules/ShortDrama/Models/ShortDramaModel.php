<?php

namespace App\Modules\ShortDrama\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

abstract class ShortDramaModel extends Model
{
    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->public_id ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
