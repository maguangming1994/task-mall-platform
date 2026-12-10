<?php

namespace App\Modules\AiLab\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AiLabCreditPackage extends Model
{
    protected $fillable = [
        'public_id',
        'code',
        'name',
        'description',
        'price_cents',
        'credits',
        'bonus_credits',
        'validity_days',
        'status',
        'sort_weight',
        'created_by_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'credits' => 'integer',
            'bonus_credits' => 'integer',
            'validity_days' => 'integer',
            'sort_weight' => 'integer',
            'created_by_admin_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->public_id ??= (string) Str::ulid());
    }

    public function totalCredits(): int
    {
        return $this->credits + $this->bonus_credits;
    }
}
