<?php

namespace App\Modules\Task\Models;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class TalentPublisherApplication extends Model
{
    protected $fillable = ['public_id', 'user_id', 'status', 'application_reason', 'review_note', 'reviewed_by_admin_id', 'reviewed_at', 'idempotency_key_hash'];

    protected static function booted(): void
    {
        static::creating(fn (TalentPublisherApplication $model) => $model->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'reviewed_by_admin_id');
    }
}
