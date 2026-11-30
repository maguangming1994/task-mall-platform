<?php

namespace App\Modules\Saobei\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentSplitItem extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_FROZEN = 'frozen';

    public const STATUS_SETTLED = 'settled';

    public const STATUS_FALLBACK = 'fallback';

    public const STATUS_REVERSED = 'reversed';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'plan_id', 'role', 'owner_type', 'owner_id', 'account_id', 'business_item_id',
        'ratio_bps', 'amount_cents', 'status', 'provider_trace_no', 'fallback_reason',
        'wallet_fallback', 'settled_at',
    ];

    protected function casts(): array
    {
        return [
            'wallet_fallback' => 'boolean',
            'settled_at' => 'datetime',
            'ratio_bps' => 'integer',
            'amount_cents' => 'integer',
        ];
    }
}
