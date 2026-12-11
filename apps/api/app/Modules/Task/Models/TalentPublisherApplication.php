<?php

namespace App\Modules\Task\Models;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class TalentPublisherApplication extends Model
{
    /** 个人任务主：以个人身份发布达人任务，按自然人资料核验。 */
    public const TYPE_INDIVIDUAL = 'individual';

    /** MCN 机构：以机构身份发布达人任务，需提交机构名称与统一社会信用代码。 */
    public const TYPE_MCN = 'mcn';

    public const TYPES = [self::TYPE_INDIVIDUAL, self::TYPE_MCN];

    protected $fillable = [
        'public_id', 'user_id', 'status', 'applicant_type', 'organization_name', 'organization_code',
        'contact_name', 'contact_phone', 'application_reason', 'review_note', 'reviewed_by_admin_id',
        'reviewed_at', 'idempotency_key_hash',
    ];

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
